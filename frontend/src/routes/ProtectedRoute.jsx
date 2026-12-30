
import { Navigate, Outlet } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { getDashboardPath } from './getDashboardPath';

const ProtectedRoute = ({ allowedRoles }) => {
    const { user, isAuthenticated, isLoading } = useAuth();

    if (isLoading) {
        return (
            <div className="min-h-screen flex items-center justify-center">
                <p className="text-gray-600">Checking your session...</p>
            </div>
        );
    }

    if (!isAuthenticated) {
        return <Navigate to="/admin/login" replace />;
    }

    // Check whether the authenticated user has an allowed role.
    const hasAllowedRole = allowedRoles?.some((role) =>
        user?.roles?.includes(role)
    );

    if (allowedRoles && !hasAllowedRole) {
        return (
            <Navigate
                to={getDashboardPath(user)}
                replace
            />
        );
    }

    return <Outlet />;
};

export default ProtectedRoute;
