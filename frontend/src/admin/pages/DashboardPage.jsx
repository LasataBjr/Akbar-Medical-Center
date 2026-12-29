import StatCard from '../features/dashboard/components/StatCard';
import RecentAppointments from '../features/dashboard/components/RecentAppointments';
import UpcomingAppointments from '../features/dashboard/components/UpcomingAppointments';

import { useDashboard } from '../features/dashboard/hooks/useDashboard';

function DashboardPage() {
    const { dashboard, isLoading, error } = useDashboard();

    if (isLoading) {
        return (
            <div className="p-6">
                <p className="text-gray-500">
                    Loading dashboard...
                </p>
            </div>
        );
    }

    if (error) {
        return (
            <div className="rounded-lg bg-red-50 p-5 text-red-700">
                {error}
            </div>
        );
    }

    return (
        <div className="space-y-8">

            <div>
                <h1 className="text-2xl font-bold text-gray-900">
                    Dashboard
                </h1>

                <p className="mt-1 text-sm text-gray-500">
                    Overview of Akbar Medical Center.
                </p>
            </div>

            {/* Statistics */}

            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">

                <StatCard
                    title="Today's Appointments"
                    value={dashboard.appointments.today}
                />

                <StatCard
                    title="Pending Appointments"
                    value={dashboard.appointments.pending}
                />

                <StatCard
                    title="Total Patients"
                    value={dashboard.patients.total}
                />

                <StatCard
                    title="Active Services"
                    value={dashboard.services.active}
                />

            </div>

            {/* Appointment Sections */}

            <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">

                <RecentAppointments
                    appointments={dashboard.recent_appointments}
                />

                <UpcomingAppointments
                    appointments={dashboard.upcoming_appointments}
                />

            </div>

        </div>
    );
}

export default DashboardPage;