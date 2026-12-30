const UpcomingAppointments = ({ appointments = [] }) => {
    return (
        <div className="bg-white rounded-xl border border-gray-200 p-5">
            <h3 className="font-semibold text-slate-800">
                Upcoming Appointments
            </h3>

            {appointments.length === 0 ? (
                <p className="text-sm text-gray-500 mt-4">
                    No upcoming appointments.
                </p>
            ) : (
                <div className="mt-4 divide-y">
                    {appointments.map((appointment) => (
                        <div
                            key={appointment.id}
                            className="py-4 first:pt-0 last:pb-0"
                        >
                            <div className="flex justify-between gap-3">
                                <div>
                                    <p className="font-medium text-slate-800">
                                        {appointment.patient_name}
                                    </p>

                                    <p className="text-sm text-gray-500 mt-1">
                                        {appointment.service_name}
                                    </p>
                                </div>

                                <span className="text-xs capitalize text-gray-600">
                                    {appointment.status.replace('_', ' ')}
                                </span>
                            </div>

                            <p className="text-xs text-gray-500 mt-2">
                                {new Date(appointment.scheduled_at)
                                    .toLocaleString('en-NP', {
                                        dateStyle: 'medium',
                                        timeStyle: 'short',
                                        timeZone: 'Asia/Kathmandu',
                                    })}
                            </p>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
};

export default UpcomingAppointments;