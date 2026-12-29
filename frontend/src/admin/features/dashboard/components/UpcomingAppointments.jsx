function UpcomingAppointments({ appointments = [] }) {
    return (
        <div className="rounded-xl border border-gray-200 bg-white p-5">

            <h2 className="mb-5 text-lg font-semibold text-gray-900">
                Upcoming Appointments
            </h2>

            {appointments.length === 0 ? (
                <div className="rounded-lg bg-gray-50 p-6 text-center">

                    <p className="text-sm text-gray-500">
                        No upcoming appointments.
                    </p>

                </div>
            ) : (
                <div className="space-y-4">

                    {appointments.map((appointment) => (
                        <div
                            key={appointment.id}
                            className="flex flex-col gap-2 border-b border-gray-100 pb-4"
                        >

                            <div className="flex items-center justify-between gap-3">

                                <p className="font-medium text-gray-900">
                                    {appointment.patient_name}
                                </p>

                                <span className="rounded-full bg-blue-100 px-3 py-1 text-xs text-blue-700">
                                    {appointment.status}
                                </span>

                            </div>

                            <p className="text-sm text-gray-500">
                                {appointment.service_name}
                            </p>

                            <p className="text-xs text-gray-400">
                                {appointment.scheduled_at
                                    ? new Date(appointment.scheduled_at)
                                        .toLocaleString()
                                    : 'Not scheduled'}
                            </p>

                        </div>
                    ))}

                </div>
            )}

        </div>
    );
}

export default UpcomingAppointments;