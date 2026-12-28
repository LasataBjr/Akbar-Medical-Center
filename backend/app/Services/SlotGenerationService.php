<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\TimeSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SlotGenerationService
{
    private const OCCUPYING_STATUSES = [
        'pending',
        'confirmed',
        'checked_in',
        'completed',
        'no_show',
    ];

    /**
     * Generate or reconcile slots for a date range.
     *
     * No dates supplied:
     * Generate the configured rolling window.
     *
     * Service ID supplied:
     * Generate slots for that service only.
     *
     * Explicit dates supplied:
     * Generate slots for the specified date range.
     */
    public function generate(
        ?int $serviceId = null,
        ?string $fromDate = null,
        ?string $untilDate = null
    ): array {
        $isRollingGeneration = $fromDate === null && $untilDate === null;

        $timezone = config('app.timezone', 'Asia/Kathmandu');

        $today = CarbonImmutable::now($timezone)->startOfDay();

        $days = $this->generationWindowDays();

        $from = $fromDate
            ? CarbonImmutable::parse($fromDate, $timezone)->startOfDay()
            : $today;

        $until = $untilDate
            ? CarbonImmutable::parse($untilDate, $timezone)->startOfDay()
            : $from->addDays($days - 1);

        if ($until->lt($from)) {
            throw new InvalidArgumentException(
                'The end date cannot be before the start date.'
            );
        }

        $report = [
            'from_date' => $from->toDateString(),
            'until_date' => $until->toDateString(),
            'services_processed' => 0,
            'slots_created' => 0,
            'slots_updated' => 0,
            'slots_disabled' => 0,
            'affected_appointments' => [],
            'capacity_conflicts' => [],
            'errors' => [],
        ];

        if (
            $serviceId !== null &&
            ! Service::query()->whereKey($serviceId)->exists()
        ) {
            throw new InvalidArgumentException(
                'The requested service does not exist.'
            );
        }

        $services = Service::query()
            ->with([
                'category:id,is_active',
                'schedules',
            ])
            ->when(
                $serviceId !== null,
                fn ($query) => $query->where('id', $serviceId)
            )
            ->orderBy('id')
            ->get();

        foreach ($services as $service) {
            $report['services_processed']++;

            for (
                $date = $from;
                $date->lte($until);
                $date = $date->addDay()
            ) {
                try {
                    $this->generateForServiceDate(
                        $service,
                        $date,
                        $report,
                        $timezone
                    );
                } catch (\Throwable $exception) {
                    $report['errors'][] = [
                        'service_id' => $service->id,
                        'date' => $date->toDateString(),
                        'message' => $exception->getMessage(),
                    ];
                }
            }

            // Only a full rolling generation should disable slots
            // outside the configured generation window.
            if ($isRollingGeneration) {
                try {
                    $this->disableSlotsOutsideWindow(
                        $service->id,
                        $until,
                        $report                        
                    );
                } catch (\Throwable $exception) {
                    $report['errors'][] = [
                        'service_id' => $service->id,
                        'date' => null,
                        'message' => $exception->getMessage(),
                    ];
                }
            }
        }

        return $report;
    }

    /**
     * Generate or reconcile slots for one service on one date.
     */
    private function generateForServiceDate(
        Service $service,
        CarbonImmutable $date,
        array &$report,
        string $timezone
    ): void {
        $serviceId = $service->id;
        $dateString = $date->toDateString();

        $exceptions = DB::table('schedule_exceptions')
            ->whereDate('exception_date', $dateString)
            ->where(function ($query) use ($serviceId) {
                $query->whereNull('service_id')
                    ->orWhere('service_id', $serviceId);
            })
            ->orderByRaw(
                'CASE WHEN service_id = ? THEN 0 ELSE 1 END',
                [$serviceId]
            )
            ->get();

        $schedules = $service->schedules
            ->filter(function (ServiceSchedule $schedule) use ($date) {
                return $schedule->is_active
                    && (int) $schedule->day_of_week === $date->dayOfWeek
                    && $schedule->effective_from->lte($date)
                    && (
                        $schedule->effective_until === null
                        || $schedule->effective_until->gte($date)
                    );
            })
            ->sortBy('id')
            ->values();

        $serviceCanGenerate = (bool) $service->is_active && (bool) ($service->category?->is_active ?? false);

        $expectedSlots = [];

        if ($serviceCanGenerate) {
            $hasOwnHours = $exceptions->contains(
                fn ($e) => $e->exception_type === 'modified_hours'
                    && (int) $e->service_id === $serviceId
            );

            $closedAllDay = $exceptions->contains(
                fn ($e) => $e->exception_type === 'closed_all_day'
                    && ($e->service_id !== null || ! $hasOwnHours)
            );

            if (! $closedAllDay) {
                $modifiedException = $exceptions->first(
                    fn ($exception) =>
                        $exception->exception_type === 'modified_hours'
                );

                // A modified-hours exception applies to the first
                // applicable schedule only.
                $schedulesToGenerate = $modifiedException
                    ? $schedules->take(1)
                    : $schedules;

                foreach ($schedulesToGenerate as $schedule) {
                    $startTime = $modifiedException
                        ? $modifiedException->replacement_start_time
                        : $schedule->start_time;

                    $endTime = $modifiedException
                        ? $modifiedException->replacement_end_time
                        : $schedule->end_time;

                    $this->addExpectedSlots(
                        $expectedSlots,
                        $schedule,
                        $date,
                        $startTime,
                        $endTime,
                        $exceptions,
                        $timezone
                    );
                }
            }
        }

        DB::transaction(function () use (
            $serviceId,
            $dateString,
            $expectedSlots,
            &$report,
            $timezone
        ) {
            $existingSlots = TimeSlot::query()
                ->where('service_id', $serviceId)
                ->whereDate('start_at', $dateString)
                ->orderBy('start_at')
                ->lockForUpdate()
                ->get();

            $existingByStart = $existingSlots->keyBy(
                fn (TimeSlot $slot) =>
                    $slot->start_at->format('Y-m-d H:i:s')
            );

            // Create missing slots or update existing ones.
            foreach ($expectedSlots as $startKey => $expected) {
                $slot = $existingByStart->get($startKey);

                if (! $slot) {
                    TimeSlot::query()->create([
                        'service_id' => $serviceId,
                        'service_schedule_id' => $expected['schedule_id'],
                        'start_at' => $expected['start_at'],
                        'end_at' => $expected['end_at'],
                        'capacity' => $expected['capacity'],
                        'is_available' => true,
                    ]);

                    $report['slots_created']++;

                    continue;
                }

                $occupied = $this->occupiedBookingCount($slot->id);

                $newCapacity = $expected['capacity'];

                if ($newCapacity < $occupied) {
                    $report['capacity_conflicts'][] = [
                        'service_id' => $serviceId,
                        'slot_id' => $slot->id,
                        'start_at' => $startKey,
                        'existing_capacity' => $slot->capacity,
                        'requested_capacity' => $newCapacity,
                        'occupied_bookings' => $occupied,
                    ];

                    // Keep capacity equal to occupied bookings.
                    // This prevents additional bookings while preserving
                    // the existing appointments.
                    $newCapacity = $occupied;
                }

                $slot->service_schedule_id = $expected['schedule_id'];
                $slot->capacity = $newCapacity;
                $slot->is_available = true;

                if ($occupied === 0) {
                    $slot->end_at = $expected['end_at'];
                } elseif (
                    $slot->end_at->format('Y-m-d H:i:s')
                    !== $expected['end_at']->format('Y-m-d H:i:s')
                ) {
                    $report['capacity_conflicts'][] = [
                        'service_id' => $serviceId,
                        'slot_id' => $slot->id,
                        'start_at' => $startKey,
                        'reason' => 'Booked slot end time changed; existing end time preserved.',
                    ];
                }

                $slot->save();

                $report['slots_updated']++;
            }

            // Disable slots that no longer belong to the active schedule.
            foreach ($existingSlots as $slot) {
                $startKey = $slot->start_at->format('Y-m-d H:i:s');

                // Do not disable expected slots or past slots.
                if (
                    isset($expectedSlots[$startKey])
                    || $slot->start_at->lte(now($timezone))
                ) {
                    continue;
                }

                if ($slot->is_available) {
                    $slot->is_available = false;
                    $slot->save();

                    $report['slots_disabled']++;
                }

                // Report affected appointments even if the slot
                // was already disabled during an earlier generation.
                $this->recordAffectedAppointments($slot, $report);
            }
        }, 3);
    }

    /**
     * Build expected slots for one applicable schedule.
     */
    private function addExpectedSlots(
        array &$expectedSlots,
        ServiceSchedule $schedule,
        CarbonImmutable $date,
        ?string $startTime,
        ?string $endTime,
        $exceptions,
        string $timezone
    ): void {
        if (! $startTime || ! $endTime) {
            return;
        }

        $start = CarbonImmutable::parse(
            $date->toDateString() . ' ' . $startTime,
            $timezone
        );

        $end = CarbonImmutable::parse(
            $date->toDateString() . ' ' . $endTime,
            $timezone
        );

        if (! $end->gt($start)) {
            throw new InvalidArgumentException(
                'Schedule end time must be later than start time.'
            );
        }

        $duration = (int) $schedule->slot_duration_minutes;
        $capacity = (int) $schedule->capacity_per_slot;

        if ($duration <= 0 || $capacity <= 0) {
            throw new InvalidArgumentException(
                'Slot duration and capacity must be greater than zero.'
            );
        }

        $now = CarbonImmutable::now($timezone);

        while ($start->addMinutes($duration)->lte($end)) {
            $slotStart = $start;
            $slotEnd = $start->addMinutes($duration);

            $start = $slotEnd;

            // Do not create new slots in the past.
            if ($slotStart->lte($now)) {
                continue;
            }

            // Skip slots that overlap a partial closure.
            if ($this->overlapsPartialClosure(
                $slotStart,
                $slotEnd,
                $exceptions,
                $timezone
            )) {
                continue;
            }

            $key = $slotStart->format('Y-m-d H:i:s');

            $expectedSlots[$key] = [
                'schedule_id' => $schedule->id,
                'start_at' => $slotStart,
                'end_at' => $slotEnd,
                'capacity' => $capacity,
            ];
        }
    }

    /**
     * Check whether a slot overlaps any partial closure.
     */
    private function overlapsPartialClosure(
        CarbonImmutable $slotStart,
        CarbonImmutable $slotEnd,
        $exceptions,
        string $timezone
    ): bool {
        foreach ($exceptions as $exception) {
            if ($exception->exception_type !== 'partial_closure') {
                continue;
            }

            if (
                ! $exception->closed_from
                || ! $exception->closed_until
            ) {
                continue;
            }

            $closedStart = CarbonImmutable::parse(
                $slotStart->toDateString() . ' ' . $exception->closed_from,
                $timezone
            );

            $closedEnd = CarbonImmutable::parse(
                $slotStart->toDateString() . ' ' . $exception->closed_until,
                $timezone
            );

            if (
                $slotStart->lt($closedEnd)
                && $slotEnd->gt($closedStart)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Count appointments that currently occupy a slot.
     */
    private function occupiedBookingCount(int $slotId): int
    {
        return Appointment::query()
            ->where('time_slot_id', $slotId)
            ->whereIn('status', self::OCCUPYING_STATUSES)
            ->count();
    }

    /**
     * Add affected bookings to the generation report.
     */
    private function recordAffectedAppointments(
        TimeSlot $slot,
        array &$report
    ): void {
        $appointments = Appointment::query()
            ->where('time_slot_id', $slot->id)
            ->whereIn('status', self::OCCUPYING_STATUSES)
            ->get([
                'id',
                'booking_reference',
                'status',
                'patient_name_snapshot',
                'patient_phone_snapshot',
                'scheduled_at',
            ]);

        foreach ($appointments as $appointment) {
            $report['affected_appointments'][] = [
                'appointment_id' => $appointment->id,
                'booking_reference' => $appointment->booking_reference,
                'status' => $appointment->status,
                'patient_name' => $appointment->patient_name_snapshot,
                'patient_phone' => $appointment->patient_phone_snapshot,
                'scheduled_at' => $appointment->scheduled_at?->toDateTimeString(),
                'slot_id' => $slot->id,
            ];
        }
    }

    /**
     * Read the hospital's configured generation window.
     */
    private function generationWindowDays(): int
    {
        $value = DB::table('project_settings')
            ->where('setting_key', 'slot_generation_days')
            ->value('setting_value');

        $days = $value !== null ? (int) $value : 30;

        if ($days < 1 || $days > 365) {
            return 30;
        }

        return $days;
    }

    /**
     * Disable future slots outside the current rolling window.
     *
     * Never delete slots or cancel their appointments.
     * Past slots are deliberately left untouched.
     */
    private function disableSlotsOutsideWindow(
        int $serviceId,
        CarbonImmutable $until,
        array &$report
    ): void {
        $windowEnd = $until->endOfDay();

        $outsideSlots = TimeSlot::query()
            ->where('service_id', $serviceId)
            ->where('start_at', '>', $windowEnd)
            ->orderBy('start_at')
            ->get();

        foreach ($outsideSlots as $outsideSlot) {
            DB::transaction(function () use (
                $outsideSlot,
                &$report
            ) {
                $slot = TimeSlot::query()
                    ->whereKey($outsideSlot->id)
                    ->lockForUpdate()
                    ->first();

                if (! $slot) {
                    return;
                }

                if ($slot->is_available) {
                    $slot->is_available = false;
                    $slot->save();

                    $report['slots_disabled']++;
                }

                // Report affected appointments even when the slot
                // was already disabled by a previous generation.
                $this->recordAffectedAppointments($slot, $report);
            }, 3);
        }
    }
}
