const TodaysAppointments = ({ appointments = [] }) => {
    if (appointments.length === 0) {
        return (
            <div className="bg-white rounded-xl border p-6">
                <h3 className="font-semibold text-slate-800">
                    Today's Appointments
                </h3>

                <p className="text-sm text-gray-500 mt-4">
                    No appointments scheduled for today.
                </p>
            </div>
        );
    }

    return (
        <div className="bg-white rounded-xl border border-gray-200 rounded-xl overflow-hidden">
            <div className="p-5 border-b">
                <h3 className="font-semibold text-slate-800">
                    Today's Appointments
                </h3>
            </div>

            <div className="overflow-x-auto">
                <table className="w-full text-sm text-left">
                    <thead className="bg-gray-50 text-gray-500">
                        <tr>
                            <th className="px-5 py-3">Reference</th>
                            <th className="px-5 py-3">Patient</th>
                            <th className="px-5 py-3">Service</th>
                            <th className="px-5 py-3">Time</th>
                            <th className="px-5 py-3">Status</th>
                        </tr>
                    </thead>

                    <tbody className="divide-y">
                        {appointments.map((appointment) => (
                            <tr key={appointment.id}>
                                <td className="px-5 py-4 font-medium">
                                    {appointment.booking_reference}
                                </td>

                                <td className="px-5 py-4">
                                    {appointment.patient_name}
                                </td>

                                <td className="px-5 py-4">
                                    {appointment.service_name}
                                </td>

                                <td className="px-5 py-4">
                                    {appointment.scheduled_at
                                        ? new Date(appointment.scheduled_at)
                                            .toLocaleTimeString('en-NP', {
                                                hour: '2-digit',
                                                minute: '2-digit',
                                                timeZone: 'Asia/Kathmandu',
                                            })
                                        : 'Not assigned'}
                                </td>

                                <td className="px-5 py-4">
                                    <span className="capitalize">
                                        {appointment.status.replace('_', ' ')}
                                    </span>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
};

export default TodaysAppointments;