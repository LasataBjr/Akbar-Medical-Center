<?php

namespace App\Services;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PatientService
{
    /**
     * Create a new patient for a guest booking.
     *
     * Always creates a new record. A matching phone number
     * is not sufficient to identify an existing patient.
     */
    public function createForGuestBooking(array $data): Patient
    {
        $data['full_name'] = trim($data['full_name'] ?? '');

        $data['phone'] = $this->normalizePhone(
            $data['phone'] ?? ''
        );

        if (isset($data['email'])) {
            $data['email'] = filled($data['email'])
                ? trim($data['email'])
                : null;
        }

        if (isset($data['address'])) {
            $data['address'] = filled($data['address'])
                ? trim($data['address'])
                : null;
        }

        $validated = Validator::make($data, [
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => [
                'required',
                'string',
                'regex:/^\+?\d{7,19}$/',
                'max:20',
            ],
            'email' => ['nullable', 'email', 'max:255'],
            'gender' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => [
                'nullable',
                'date',
                'before_or_equal:today',
            ],
            'address' => ['nullable', 'string'],
        ])->validate();

        return Patient::create($validated);
    }

    /**
     * Find an existing patient for a staff-created appointment.
     *
     * Only active patient records can be selected.
     * Merged patient records cannot be used directly.
     */
    public function findForStaffBooking(int $patientId): Patient
    {
        return Patient::query()
            ->whereKey($patientId)
            ->whereNull('merged_into_patient_id')
            ->firstOrFail();
    }

    /**
     * Find possible duplicate patients for staff review.
     *
     * This method never merges patient records.
     */
    public function findPossibleMatches(array $data): Collection
    {
        $phone = $this->normalizePhone($data['phone'] ?? '');

        if (!preg_match('/^\+?\d{7,19}$/', $phone)) {
            throw ValidationException::withMessages([
                'phone' => ['A valid phone number is required.'],
            ]);
        }

        return Patient::query()
            ->where('phone', $phone)
            ->whereNull('merged_into_patient_id')
            ->orderByDesc('created_at')
            ->get([
                'id',
                'patient_code',
                'full_name',
                'phone',
                'date_of_birth',
                'created_at',
            ]);
    }

    /**
     * Remove common phone formatting characters.
     */
    public function normalizePhone(string $phone): string
    {
        $phone = strtr($phone, ['०'=>'0','१'=>'1','२'=>'2','३'=>'3','४'=>'4',
            '५'=>'5','६'=>'6','७'=>'7','८'=>'8','९'=>'9']);
        $phone = preg_replace('/[\s\-().]/', '', trim($phone)) ?? '';

        return preg_replace('/^\+?977(?=\d{10}$)/', '', $phone);
    }
}
