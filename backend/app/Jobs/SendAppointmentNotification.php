<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendAppointmentNotification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public int $notificationLogId,
        public string $message
    ) {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $log = NotificationLog::find($this->notificationLogId);

        if (!$log || $log->status !== 'queued') {
            return;
        }

        $log->update([
            'attempted_at' => now(),
        ]);

        try {
            if ($log->channel === 'sms') {
                $this->sendSms($log);
            } elseif ($log->channel === 'email') {
                $this->sendEmail($log);
            } else {
                throw new \RuntimeException(
                    'Unsupported automatic notification channel.'
                );
            }

            $log->update([
                'status' => 'sent',
                'failure_reason' => null,
            ]);
        } catch (Throwable $exception) {
            $log->update([
                'status' => 'failed',
                'failure_reason' => mb_substr(
                    $exception->getMessage(),
                    0,
                    5000
                ),
            ]);
        }
    }

    private function sendSms(NotificationLog $log): void
    {
        $endpoint = config('notifications.sms.endpoint');
        $token = config('notifications.sms.token');

        if (!$endpoint || !$token) {
            throw new \RuntimeException(
                'SMS provider is not configured.'
            );
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(20)
            ->post($endpoint, [
                'to' => $log->recipient,
                'message' => $this->message,
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException(
                'SMS provider rejected the request. HTTP status: '
                . $response->status()
            );
        }

        $reference = $response->json('id')
            ?? $response->json('message_id');

        if ($reference) {
            $log->provider_reference = (string) $reference;
            $log->save();
        }
    }

    private function sendEmail(NotificationLog $log): void
    {
        Mail::raw($this->message, function ($mail) use ($log) {
            $mail->to($log->recipient)
                ->subject('Akbar Medical Center appointment update');
        });
    }
}
