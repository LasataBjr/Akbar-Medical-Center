<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class CreateSuperAdmin extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'app:create-super-admin';

    /**
     * The console command description.
     */
    protected $description = 'Create the initial Super Admin account';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // Check whether the Super Admin role exists.
        $role = Role::where('name', 'Super Admin')
            ->where('guard_name', 'web')
            ->first();

        if (!$role) {
            $this->error('Super Admin role not found.');
            $this->line('Please run RolePermissionSeeder first.');

            return self::FAILURE;
        }

        // Collect account information.
        $name = trim($this->ask('Enter Super Admin name'));

        if ($name === '') {
            $this->error('Name cannot be empty.');
            return self::FAILURE;
        }

        $email = strtolower(trim($this->ask('Enter email address')));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Please enter a valid email address.');
            return self::FAILURE;
        }

        // Prevent duplicate email accounts.
        if (User::where('email', $email)->exists()) {
            $this->error('An account with this email already exists.');
            return self::FAILURE;
        }

        $phone = trim($this->ask('Enter phone number (optional)') ?? '');

        // Collect password securely.
        $password = $this->secret('Enter password');

        if (strlen($password) < 12) {
            $this->error('Password must contain at least 12 characters.');
            return self::FAILURE;
        }

        $confirmPassword = $this->secret('Confirm password');

        if ($password !== $confirmPassword) {
            $this->error('Passwords do not match.');
            return self::FAILURE;
        }

        try {
            DB::transaction(function () use (
                $name,
                $email,
                $phone,
                $password,
                $role
            ) {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone !== '' ? $phone : null,
                    'password' => $password,
                    'is_active' => true,
                ]);

                $user->assignRole($role);
            });

            $this->newLine();
            $this->info('Super Admin account created successfully!');
            $this->line('Email: ' . $email);
            $this->line('Role: Super Admin');
            $this->line('Account status: Active');

            return self::SUCCESS;

        } catch (\Throwable $exception) {
            report($exception);

            $this->error('Unable to create Super Admin account.');
            $this->line('Check the Laravel log for details.');

            return self::FAILURE;
        }
    }
}
