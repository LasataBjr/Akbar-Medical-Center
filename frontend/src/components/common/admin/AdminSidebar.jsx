import { NavLink } from 'react-router-dom';

const navigationLinks = [
    {
        name: 'Dashboard',
        path: '/admin/dashboard',
    },
    {
        name: 'Appointments',
        path: '/admin/appointments',
    },
    {
        name: 'Patients',
        path: '/admin/patients',
    },
    {
        name: 'Services',
        path: '/admin/services',
    },
    {
        name: 'Schedules',
        path: '/admin/schedules',
    },
    {
        name: 'Staff',
        path: '/admin/staff',
    },
    {
        name: 'Website Content',
        path: '/admin/content',
    },
    {
        name: 'Notifications',
        path: '/admin/notifications',
    },
    {
        name: 'Settings',
        path: '/admin/settings',
    },
];

const AdminSidebar = () => {
    return (
        <aside className="w-64 min-h-screen bg-slate-900 text-white flex flex-col">

            {/* Logo / Brand */}
            <div className="h-16 px-6 flex items-center border-b border-slate-700">
                <h2 className="text-lg font-bold">
                    Akbar Medical Center
                </h2>
            </div>

            {/* Navigation */}
            <nav className="flex-1 px-4 py-6 space-y-2">

                {navigationLinks.map((link) => (
                    <NavLink
                        key={link.path}
                        to={link.path}
                        className={({ isActive }) =>
                            `block px-4 py-3 rounded-lg text-sm font-medium transition-colors ${
                                isActive
                                    ? 'bg-blue-600 text-white'
                                    : 'text-slate-300 hover:bg-slate-800 hover:text-white'
                            }`
                        }
                    >
                        {link.name}
                    </NavLink>
                ))}

            </nav>

            {/* Sidebar Bottom */}
            <div className="px-6 py-4 border-t border-slate-700">
                <p className="text-xs text-slate-400">
                    Admin Panel
                </p>
            </div>

        </aside>
    );
};

export default AdminSidebar;