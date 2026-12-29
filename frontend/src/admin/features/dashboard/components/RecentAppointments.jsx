function RecentAppointments({ appointments = [] }) {
    return (
        <div className="rounded-xl border border-gray-200 bg-white p-5">

            <h2 className="mb-5 text-lg font-semibold text-gray-900">
                Recent Appointments
            </h2>

            {appointments.length === 0 ? (
                <p className="text-sm text-gray-500">
                    No recent appointments found.
                </p>
            ) : (
                <div className="overflow-x-auto">

                    <table className="w-full text-left text-sm">

                        <thead className="border-b border-gray-200 text-gray-500">
                            <tr>
                                <th className="px-3 py-3">Booking Reference</th>
                                <th className="px-3 py-3">Patient</th>
                                <th className="px-3 py-3">Service</th>
                                <th className="px-3 py-3">Date</th>
                                <th className="px-3 py-3">Status</th>
                            </tr>
                        </thead>

                        <tbody className="divide-y divide-gray-100">

                            {appointments.map((appointment) => (
                                <tr key={appointment.id}>

                                    <td className="px-3 py-4 font-medium">
                                        {appointment.booking_reference}
                                    </td>

                                    <td className="px-3 py-4">
                                        {appointment.patient_name}
                                    </td>

                                    <td className="px-3 py-4">
                                        {appointment.service_name}
                                    </td>

                                    <td className="px-3 py-4">
                                        {appointment.scheduled_at
                                            ? new Date(appointment.scheduled_at)
                                                .toLocaleString()
                                            : appointment.preferred_date || 'Not scheduled'}
                                    </td>

                                    <td className="px-3 py-4">
                                        <span className="rounded-full bg-yellow-100 px-3 py-1 text-xs font-medium text-yellow-800">
                                            {appointment.status}
                                        </span>
                                    </td>

                                </tr>
                            ))}

                        </tbody>

                    </table>

                </div>
            )}

        </div>
    );
}

export default RecentAppointments;