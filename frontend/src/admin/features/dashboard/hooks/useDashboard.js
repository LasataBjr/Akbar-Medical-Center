import { useEffect, useState } from 'react';
import { getDashboard } from '../services/dashboardService';

export const useDashboard = () => {
    const [dashboard, setDashboard] = useState(null);

    const [isLoading, setIsLoading] = useState(true);

    const [error, setError] = useState(null);

    useEffect(() => {
        const fetchDashboard = async () => {
            try {
                setIsLoading(true);
                setError(null);

                const data = await getDashboard();

                setDashboard(data);
            } catch (err) {
                setError(
                    err.response?.data?.message ||
                    'Unable to load dashboard data.'
                );
            } finally {
                setIsLoading(false);
            }
        };

        fetchDashboard();
    }, []);

    return {
        dashboard,
        isLoading,
        error,
    };
};