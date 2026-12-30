import { useNavigate } from 'react-router-dom';
import { useAuth } from '../../hooks/useAuth';

const DashboardPage = () => {
    const { user, logout } = useAuth();
    const navigate = useNavigate();

    const handleLogout = async () => {
        try {
            await logout();
        } finally {
            navigate('/admin/login', { replace: true });
        }
    };

    const modules = [
        {
            title: 'System Health',
            description: 'Monitor application and server health.',
            status: 'Planned',
        },
        {
            title: 'Project Settings',
            description: 'Manage technical project configuration.',
            status: 'Planned',
        },
        {
            title: 'Admin Accounts',
            description: 'Manage Hospital Management administrator accounts.',
            status: 'Planned',
        },
        {
            title: 'Project Status',
            description: 'Manage project availability and suspension status.',
            status: 'Planned',
        },
        {
            title: 'Technical Audit Logs',
            description: 'Review technical and administrative system activities.',
            status: 'Planned',
        },
    ];

    return (
        <div className="min-h-screen bg-slate-100">
            <header className="bg-white border-b border-slate-200">
                <div className="max-w-7xl mx-auto px-6 py-5 flex items-center justify-between">
                    <div>
                        <h1 className="text-xl font-bold text-slate-900">
                            Akbar Medical Center
                        </h1>
                        <p className="text-sm text-slate-500">
                            Developer Control Panel
                        </p>
                    </div>

                    <div className="flex items-center gap-4">
                        <div className="text-right">
                            <p className="text-sm font-semibold text-slate-800">
                                {user?.name}
                            </p>
                            <p className="text-xs text-slate-500">
                                Super Admin
                            </p>
                        </div>

                        <button
                            onClick={handleLogout}
                            className="px-4 py-2 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700"
                        >
                            Logout
                        </button>
                    </div>
                </div>
            </header>

            <main className="max-w-7xl mx-auto px-6 py-8">
                <div className="mb-8">
                    <h2 className="text-2xl font-bold text-slate-900">
                        Developer Dashboard
                    </h2>
                    <p className="mt-2 text-slate-600">
                        Manage the technical operation and configuration of
                        the Akbar Medical Center system.
                    </p>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    {modules.map((module) => (
                        <div
                            key={module.title}
                            className="bg-white border border-slate-200 rounded-xl p-6 shadow-sm"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <h3 className="font-semibold text-slate-900">
                                    {module.title}
                                </h3>

                                <span className="text-xs px-2 py-1 rounded-full bg-slate-100 text-slate-600">
                                    {module.status}
                                </span>
                            </div>

                            <p className="mt-3 text-sm text-slate-600">
                                {module.description}
                            </p>
                        </div>
                    ))}
                </div>
            </main>
        </div>
    );
};

export default DashboardPage;