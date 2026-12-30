import useReceptionDashboard from '../features/dashboard/hooks/useReceptionDashboard';

import ReceptionStatCard from '../features/dashboard/components/ReceptionStatCard';
import TodaysAppointments from '../features/dashboard/components/TodaysAppointments';
import UpcomingAppointments from '../features/dashboard/components/UpcomingAppointments';

const DashboardPage = () => {
    const {
        dashboard,
        isLoading,
        error,
        refreshDashboard,
    } = useReceptionDashboard();

    if (isLoading) {
        return (
            <div className="p-6 text-gray-500">
                Loading reception dashboard...
            </div>
        );
    }

    if (error) {
        return (
            <div className="bg-red-50 text-red-700 p-5 rounded-lg">
                <p>{error}</p>

                <button
                    onClick={refreshDashboard}
                    className="mt-3 text-sm font-medium underline"
                >
                    Try again
                </button>
            </div>
        );
    }

    const stats = dashboard.appointments;

    return (
        <div className="space-y-6">

            <div className="flex items-center justify-between">
                <div>
                    <h2 className="text-2xl font-bold text-slate-800">
                        Reception Dashboard
                    </h2>

                    <p className="text-sm text-gray-500 mt-1">
                        Overview of daily reception activities.
                    </p>
                </div>

                <button
                    onClick={refreshDashboard}
                    className="px-4 py-2 rounded-lg bg-white border text-sm hover:bg-gray-50"
                >
                    Refresh
                </button>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">

                <ReceptionStatCard
                    title="Today's Appointments"
                    value={stats.today}
                />

                <ReceptionStatCard
                    title="Pending Appointments"
                    value={stats.pending}
                />

                <ReceptionStatCard
                    title="Confirmed Today"
                    value={stats.confirmed_today}
                />

                <ReceptionStatCard
                    title="Checked-in Today"
                    value={stats.checked_in_today}
                />

                <ReceptionStatCard
                    title="Pending Manual Requests"
                    value={stats.pending_manual_requests}
                />

            </div>

            <TodaysAppointments
                appointments={dashboard.todays_appointments}
            />

            <UpcomingAppointments
                appointments={dashboard.upcoming_appointments}
            />

        </div>
    );
};

export default DashboardPage;