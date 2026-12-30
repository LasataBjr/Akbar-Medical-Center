
import { Navigate, Outlet } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { getDashboardPath } from './getDashboardPath';

const GuestRoute = () => {
    const { user, isAuthenticated, isLoading } = useAuth();

    if (isLoading) {
        return (
            <div className="min-h-screen flex items-center justify-center">
                <p className="text-gray-600">Checking your session...</p>
            </div>
        );
    }

    if (isAuthenticated) {
        return (
            <Navigate
                to={getDashboardPath(user)}
                replace
            />
        );
    }

    return <Outlet />;
};

export default GuestRoute;
