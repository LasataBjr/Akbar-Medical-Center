
import api from '../../lib/api';

// Initialize Laravel Sanctum CSRF protection.
export const getCsrfCookie = async () => {
    await api.get('/sanctum/csrf-cookie');
};

// Login staff member.
export const loginRequest = async (credentials) => {
    await getCsrfCookie();

    const response = await api.post(
        '/api/v1/auth/login',
        credentials
    );

    return response.data.user;
};

// Get currently authenticated staff member.
export const getAuthenticatedUser = async () => {
    const response = await api.get('/api/v1/auth/me');

    return response.data.user;
};

// Logout staff member.
export const logoutRequest = async () => {
    await api.post('/api/v1/auth/logout');
};
