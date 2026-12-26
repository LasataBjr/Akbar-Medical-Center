<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Clear cached permissions before updating them.
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        /*
        |--------------------------------------------------------------------------
        | 1. Define all application permissions
        |--------------------------------------------------------------------------
        */

        $permissions = [
            // Dashboard
            'view dashboard',

            // Appointments
            'view appointments',
            'create appointments',
            'update appointments',
            'manage appointment status',
            'reschedule appointments',

            // Patients
            'view patients',
            'create patients',
            'update patients',
            'view patient history',
            'manage patient consents',

            // Services
            'view services',
            'create services',
            'update services',
            'delete services',

            // Schedules and time slots
            'view schedules',
            'manage schedules',
            'manage time slots',

            // Staff
            'view staff',
            'create staff',
            'update staff',
            'deactivate staff',

            // Website content
            'manage content',
            'manage contact messages',

            // Notifications
            'view notification logs',
            'manage notification logs',
            'record communication outcomes',

            // Reports
            'view reports',
            'export reports',

            // Audit
            'view audit logs',

            // Technical settings
            'manage system settings',
            'manage project status',
        ];

        // Create permissions if they do not already exist.
        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | 2. Create the three default roles
        |--------------------------------------------------------------------------
        */

        $superAdmin = Role::firstOrCreate([
            'name' => 'Super Admin',
            'guard_name' => 'web',
        ]);

        $admin = Role::firstOrCreate([
            'name' => 'Admin',
            'guard_name' => 'web',
        ]);

        $receptionist = Role::firstOrCreate([
            'name' => 'Receptionist',
            'guard_name' => 'web',
        ]);

        /*
        |--------------------------------------------------------------------------
        | 3. Assign permissions to Super Admin
        |--------------------------------------------------------------------------
        */

        $superAdmin->syncPermissions(
            Permission::where('guard_name', 'web')->get()
        );

        /*
        |--------------------------------------------------------------------------
        | 4. Assign permissions to Admin
        |--------------------------------------------------------------------------
        */

        $adminPermissions = [
            'view dashboard',

            'view appointments',
            'create appointments',
            'update appointments',
            'manage appointment status',
            'reschedule appointments',

            'view patients',
            'create patients',
            'update patients',
            'view patient history',
            'manage patient consents',

            'view services',
            'create services',
            'update services',
            'delete services',

            'view schedules',
            'manage schedules',
            'manage time slots',

            'view staff',
            'create staff',
            'update staff',
            'deactivate staff',

            'manage content',
            'manage contact messages',

            'view notification logs',
            'manage notification logs',
            'record communication outcomes',

            'view reports',
            'export reports',

            'view audit logs',
        ];

        $admin->syncPermissions($adminPermissions);

        /*
        |--------------------------------------------------------------------------
        | 5. Assign permissions to Receptionist
        |--------------------------------------------------------------------------
        */

        $receptionistPermissions = [
            'view dashboard',

            'view appointments',
            'create appointments',
            'update appointments',
            'manage appointment status',
            'reschedule appointments',

            'view patients',
            'create patients',
            'update patients',
            'view patient history',
            'manage patient consents',

            'view services',
            'view schedules',

            'view notification logs',
            'record communication outcomes',
        ];

        $receptionist->syncPermissions($receptionistPermissions);

        // Clear cached permissions after updating roles.
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
