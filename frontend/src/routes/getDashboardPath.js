
export const getDashboardPath = (user) => {
    if (!user || !Array.isArray(user.roles)) {
        return '/admin/login';
    }

    if (user.roles.includes('Super Admin')) {
        return '/developer/dashboard';
    }

    if (user.roles.includes('Admin')) {
        return '/admin/dashboard';
    }

    if (user.roles.includes('Receptionist')) {
        return '/reception/dashboard';
    }

    return '/unauthorized';
};
