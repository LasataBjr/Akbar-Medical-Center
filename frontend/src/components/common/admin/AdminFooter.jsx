const AdminFooter = () => {
    return (
        <footer className="bg-white border-t border-gray-200 px-6 py-4">

            <p className="text-center text-sm text-gray-500">
                © {new Date().getFullYear()} Akbar Medical Center.
                All rights reserved.
            </p>

        </footer>
    );
};

export default AdminFooter;