import { useAuth } from '../../../hooks/useAuth';

const AdminHeader = () => {
    const { user, logout } = useAuth();

    const handleLogout = async () => {
        try {
            await logout();
        } catch (error) {
            console.error('Logout failed:', error);
        }
    };

    const userRole = user?.roles?.join(', ') || 'Staff';

    return (
        <header className="h-16 bg-white border-b border-gray-200 px-6 flex items-center justify-between">

            {/* Page Header */}
            <div>
                <h1 className="text-lg font-semibold text-gray-800">
                    Admin Dashboard
                </h1>
            </div>

            {/* User Information */}
            <div className="flex items-center gap-5">

                <div className="text-right">
                    <p className="text-sm font-semibold text-gray-800">
                        {user?.name || 'Staff Member'}
                    </p>

                    <p className="text-xs text-gray-500">
                        {userRole}
                    </p>
                </div>

                <button
                    type="button"
                    onClick={handleLogout}
                    className="px-4 py-2 text-sm font-medium text-red-600 border border-red-200 rounded-lg hover:bg-red-50 transition-colors"
                >
                    Logout
                </button>

            </div>

        </header>
    );
};

export default AdminHeader;