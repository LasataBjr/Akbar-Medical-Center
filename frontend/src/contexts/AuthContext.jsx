
import {
    createContext,
    useCallback,
    useEffect,
    useState,
} from 'react';

import {
    loginRequest,
    logoutRequest,
    getAuthenticatedUser,
} from '../auth/services/authServices';

export const AuthContext = createContext(null);

export const AuthProvider = ({ children }) => {
    const [user, setUser] = useState(null);
    const [isLoading, setIsLoading] = useState(true);

    const isAuthenticated = Boolean(user);

    /**
     * Retrieve the currently authenticated staff member.
     */
    const refreshUser = useCallback(async () => {
        try {
            const authenticatedUser = await getAuthenticatedUser();

            setUser(authenticatedUser);

            return authenticatedUser;
        } catch (error) {
            setUser(null);

            return null;
        }
    }, []);

    /**
     * Restore the existing session when the application loads.
     */
    useEffect(() => {
        const initializeAuth = async () => {
            try {
                await refreshUser();
            } finally {
                setIsLoading(false);
            }
        };

        initializeAuth();
    }, [refreshUser]);

    /**
     * Authenticate a staff member.
     */
    const login = async (credentials) => {
        const authenticatedUser = await loginRequest(credentials);

        setUser(authenticatedUser);

        return authenticatedUser;
    };

    /**
     * Log out the current staff member.
     */
    const logout = async () => {
        try {
            await logoutRequest();
        } finally {
            setUser(null);
        }
    };

    const value = {
        user,
        isLoading,
        isAuthenticated,
        login,
        logout,
        refreshUser,
    };

    return (
        <AuthContext.Provider value={value}>
            {children}
        </AuthContext.Provider>
    );
};
