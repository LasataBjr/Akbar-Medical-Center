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
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        // 1. Define all application permissions.

        $permissions = [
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

            // Service categories
            'view service categories',
            'create service categories',
            'update service categories',
            'deactivate service categories',

            // Services
            'view services',
            'create services',
            'update services',
            'delete services',

            // Schedules
            'view schedules',
            'manage schedules',
            'manage time slots',

            // Public staff profiles
            'view staff',
            'create staff',
            'update staff',
            'deactivate staff',

            // Staff login accounts
            'view staff accounts',
            'create staff accounts',
            'update staff accounts',
            'deactivate staff accounts',

            // Website
            'manage content',
            'manage contact messages',

            // Notifications
            'view notification logs',
            'manage notification logs',
            'record communication outcomes',

            // Reports and exports
            'view reports',
            'export reports',
            'export appointments',
            'export patients',

            // Operational audit
            'view audit logs',

            // Developer
            'view developer dashboard',
            'manage admin accounts',
            'manage system settings',
            'manage project status',
            'view system health',
            'view technical audit logs',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        // 2. Create default roles.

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

        // 3. Super Admin: technical project management only.

        $superAdminPermissions = [
            'view dashboard',
            'view developer dashboard',
            'manage admin accounts',
            'manage system settings',
            'manage project status',
            'view system health',
            'view technical audit logs',
        ];

        $superAdmin->syncPermissions($superAdminPermissions);

        // 4. Admin: Hospital Management.

        $adminPermissions = [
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

            // Service categories
            'view service categories',
            'create service categories',
            'update service categories',
            'deactivate service categories',

            // Services
            'view services',
            'create services',
            'update services',
            'delete services',

            // Schedules
            'view schedules',
            'manage schedules',
            'manage time slots',

            // Public staff profiles
            'view staff',
            'create staff',
            'update staff',
            'deactivate staff',

            // Receptionist accounts
            'view staff accounts',
            'create staff accounts',
            'update staff accounts',
            'deactivate staff accounts',

            // Website
            'manage content',
            'manage contact messages',

            // Notifications
            'view notification logs',
            'manage notification logs',
            'record communication outcomes',

            // Reports and exports
            'view reports',
            'export reports',
            'export appointments',
            'export patients',

            // Audit
            'view audit logs',
        ];

        $admin->syncPermissions($adminPermissions);

        // 5. Receptionist: daily reception operations.

        $receptionistPermissions = [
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

            // Services and schedules
            'view services',
            'view schedules',

            // Notifications
            'view notification logs',
            'record communication outcomes',
        ];

        $receptionist->syncPermissions($receptionistPermissions);

        // 6. Clear permission cache.

        $registrar->forgetCachedPermissions();
    }
}
