<?php

namespace App\Console\Commands;

use App\Services\SlotGenerationService;
use Illuminate\Console\Command;

class GenerateAppointmentSlots extends Command
{
    protected $signature = 'slots:generate';

    protected $description = 'Generate and reconcile appointment time slots';

    public function handle(SlotGenerationService $slots): int
    {
        $report = $slots->generate();

        $this->info(
            "Created {$report['slots_created']}, disabled {$report['slots_disabled']}."
        );

        foreach ([
            'affected_appointments',
            'capacity_conflicts',
            'errors',
        ] as $key) {
            foreach ($report[$key] as $item) {
                $this->warn(
                    $key . ': ' . json_encode(
                        \Illuminate\Support\Arr::except(
                            $item,
                            ['patient_name', 'patient_phone']
                        )
                    )
                );
            }
        }

        return $report['errors']
            ? self::FAILURE
            : self::SUCCESS;
    }
}
