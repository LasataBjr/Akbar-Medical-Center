
import {
    Routes,
    Route,
    Navigate,
} from 'react-router-dom';

import AdminLayout from '../admin/layouts/AdminLayout';
import DashboardPage from '../admin/pages/DashboardPage';
import LoginPage from '../auth/pages/LoginPage';

import ProtectedRoute from '../routes/ProtectedRoute';
import GuestRoute from '../routes/GuestRoute';

const AppRouter = () => {
    return (
        <Routes>

            {/* Staff login - only for guests */}
            <Route element={<GuestRoute />}>
                <Route
                    path="/admin/login"
                    element={<LoginPage />}
                />
            </Route>

            {/* Protected admin pages */}
            <Route element={<ProtectedRoute />}>
                <Route path="/admin" element={<AdminLayout />}>

                    <Route
                        index
                        element={<Navigate to="dashboard" replace />}
                    />

                    <Route
                        path="dashboard"
                        element={<DashboardPage />}
                    />

                </Route>
            </Route>

            {/* Unknown routes */}
            <Route
                path="*"
                element={<Navigate to="/admin/dashboard" replace />}
            />

        </Routes>
    );
};

export default AppRouter;
