import { useCallback, useEffect, useState } from 'react';
import { getReceptionDashboard } from '../services/receptionDashboardService';

const useReceptionDashboard = () => {
    const [dashboard, setDashboard] = useState(null);
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState('');

    const fetchDashboard = useCallback(async () => {
        try {
            setIsLoading(true);
            setError('');

            const data = await getReceptionDashboard();

            setDashboard(data);
        } catch (err) {
            setError(
                err.response?.data?.message ||
                'Unable to load reception dashboard.'
            );
        } finally {
            setIsLoading(false);
        }
    }, []);

    useEffect(() => {
        fetchDashboard();
    }, [fetchDashboard]);

    return {
        dashboard,
        isLoading,
        error,
        refreshDashboard: fetchDashboard,
    };
};

export default useReceptionDashboard;