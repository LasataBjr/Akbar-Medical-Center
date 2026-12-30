
import {
    Routes,
    Route,
    Navigate,
} from 'react-router-dom';

import AdminLayout from '../admin/layouts/AdminLayout';
import AdminDashboardPage from '../admin/pages/DashboardPage';

import ReceptionLayout from '../reception/layouts/ReceptionLayout';
import ReceptionDashboardPage from '../reception/pages/DashboardPage';

import DeveloperDashboardPage from '../developer/pages/DashboardPage';

import LoginPage from '../auth/pages/LoginPage';

import ProtectedRoute from '../routes/ProtectedRoute';
import GuestRoute from '../routes/GuestRoute';

const UnauthorizedPage = () => (
    <div className="min-h-screen flex flex-col items-center justify-center gap-3">
        <h1 className="text-2xl font-bold">403 - Unauthorized</h1>
        <p className="text-gray-600">
            You do not have permission to access this page.
        </p>
    </div>
);

const DeveloperDashboardPlaceholder = () => (
    <div className="min-h-screen flex items-center justify-center">
        <h1 className="text-xl font-semibold">
            Developer dashboard will be implemented separately.
        </h1>
    </div>
);

const AppRouter = () => {
    return (
        <Routes>

            {/* Staff login */}
            <Route element={<GuestRoute />}>
                <Route
                    path="/admin/login"
                    element={<LoginPage />}
                />
            </Route>

            {/* Admin routes */}
            <Route element={
                <ProtectedRoute allowedRoles={['Admin']} />
            }>
                <Route path="/admin" element={<AdminLayout />}>
                    <Route
                        index
                        element={<Navigate to="dashboard" replace />}
                    />

                    <Route
                        path="dashboard"
                        element={<AdminDashboardPage />}
                    />
                </Route>
            </Route>

            {/* Reception routes */}
            <Route element={
                <ProtectedRoute allowedRoles={['Receptionist']} />
            }>
                <Route path="/reception" element={<ReceptionLayout />}>
                    <Route
                        index
                        element={<Navigate to="dashboard" replace />}
                    />

                    <Route
                        path="dashboard"
                        element={<ReceptionDashboardPage />}
                    />
                </Route>
            </Route>

            {/* Developer routes */}
            <Route element={
                <ProtectedRoute allowedRoles={['Super Admin']} />
            }>
                <Route
                    path="/developer/dashboard"
                    element={<DeveloperDashboardPage/>}
                />
            </Route>

            {/* Unauthorized */}
            <Route
                path="/unauthorized"
                element={<UnauthorizedPage />}
            />

            {/* Unknown routes */}
            <Route
                path="*"
                element={<Navigate to="/admin/login" replace />}
            />

        </Routes>
    );
};

export default AppRouter;
