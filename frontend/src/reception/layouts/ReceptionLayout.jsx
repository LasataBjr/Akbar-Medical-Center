
import { Outlet, NavLink } from 'react-router-dom';
import { useAuth } from '../../hooks/useAuth';

const ReceptionLayout = () => {
    const { user, logout } = useAuth();

    const handleLogout = async () => {
        await logout();
    };

    return (
        <div className="min-h-screen flex flex-col bg-gray-100">

            <header className="bg-white border-b px-6 py-4 flex items-center justify-between">
                <div>
                    <h1 className="text-lg font-bold text-slate-800">
                        Akbar Medical Center
                    </h1>
                    <p className="text-sm text-gray-500">
                        Reception Dashboard
                    </p>
                </div>

                <div className="flex items-center gap-4">
                    <span className="text-sm text-gray-600">
                        {user?.name}
                    </span>

                    <button
                        onClick={handleLogout}
                        className="text-sm text-red-600 hover:text-red-700"
                    >
                        Logout
                    </button>
                </div>
            </header>

            <div className="flex flex-1">

                <aside className="w-64 bg-white border-r p-5">
                    <nav className="space-y-2">
                        <NavLink
                            to="/reception/dashboard"
                            className={({ isActive }) =>
                                `block rounded-lg px-4 py-3 text-sm ${
                                    isActive
                                        ? 'bg-blue-50 text-blue-700 font-medium'
                                        : 'text-gray-600 hover:bg-gray-50'
                                }`
                            }
                        >
                            Dashboard
                        </NavLink>
                    </nav>
                </aside>

                <main className="flex-1 min-w-0 p-6">
                    <Outlet />
                </main>

            </div>

            <footer className="bg-white border-t px-6 py-4 text-center text-sm text-gray-500">
                © Akbar Medical Center
            </footer>

        </div>
    );
};

export default ReceptionLayout;
