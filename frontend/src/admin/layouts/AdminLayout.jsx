import { Outlet } from 'react-router-dom';

import AdminHeader from '../../components/common/admin/AdminHeader';
import AdminSidebar from '../../components/common/admin/AdminSidebar';
import AdminFooter from '../../components/common/admin/AdminFooter';

const AdminLayout = () => {
    return (
        <div className="min-h-screen flex bg-gray-100">

            {/* Sidebar */}
            <AdminSidebar />

            {/* Main Content Area */}
            <div className="flex-1 min-w-0 flex flex-col">

                {/* Header */}
                <AdminHeader />

                {/* Page Content */}
                <main className="flex-1 p-6">

                    <Outlet />

                </main>

                {/* Footer */}
                <AdminFooter />

            </div>

        </div>
    );
};

export default AdminLayout;