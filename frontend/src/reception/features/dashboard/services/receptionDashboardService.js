import api from '../../../../lib/api';

export const getReceptionDashboard = async () => {
    const response = await api.get('/api/v1/reception/dashboard');

    return response.data.data;
};