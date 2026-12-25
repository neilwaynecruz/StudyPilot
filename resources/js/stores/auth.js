import { defineStore } from 'pinia';
import api, { setApiToken } from '@/lib/api';
import { useAppStore } from './app';

function storedUser() {
    try {
        return JSON.parse(localStorage.getItem('studypilot_user') || 'null');
    } catch {
        return null;
    }
}

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: storedUser(),
        token: localStorage.getItem('studypilot_token') || null,
        initialized: false,
    }),

    getters: {
        isAuthenticated: (state) => Boolean(state.token && state.user),
        initials: (state) => {
            if (!state.user?.name) return 'ST';
            return state.user.name
                .split(' ')
                .filter(Boolean)
                .slice(0, 2)
                .map((p) => p[0].toUpperCase())
                .join('');
        },
    },

    actions: {
        setSession(user, token) {
            if (token !== this.token) useAppStore().$reset();
            setApiToken(token);
            this.user = user;
            this.token = token;
            localStorage.setItem('studypilot_user', JSON.stringify(user));
            localStorage.setItem('studypilot_token', token);
        },

        clearSession() {
            useAppStore().$reset();
            setApiToken(null);
            this.user = null;
            this.token = null;
            localStorage.removeItem('studypilot_user');
            localStorage.removeItem('studypilot_token');
        },

        async fetchUser() {
            if (!this.token) {
                this.initialized = true;
                return null;
            }
            try {
                const { data } = await api.get('/me');
                this.user = data.user;
                localStorage.setItem('studypilot_user', JSON.stringify(data.user));
                return data.user;
            } catch (error) {
                if (error.response?.status === 401) this.clearSession();
                return this.user;
            } finally {
                this.initialized = true;
            }
        },

        setUser(user) {
            this.user = user;
            try {
                localStorage.setItem('studypilot_user', JSON.stringify(user));
            } catch {
                // Ignore storage quota errors in restricted browsing modes
            }
        },

        async updateEngagement(preferences) {
            const { data } = await api.patch('/profile/engagement', preferences);
            this.setUser({ ...this.user, ...data.user });
        },

        async login(payload) {
            const { data } = await api.post('/login', payload);
            if (data.requires_two_factor) {
                return data;
            }
            this.setSession(data.user, data.token);
            return data;
        },

        async verifyTwoFactor(payload) {
            const { data } = await api.post('/two-factor/challenge', payload);
            this.setSession(data.user, data.token);
            return data;
        },

        async register(payload) {
            const { data } = await api.post('/register', payload);
            this.setSession(data.user, data.token);
            return data.user;
        },

        async logout() {
            try {
                await api.post('/logout');
            } catch {
                // ignore logout failure on stale token
            } finally {
                this.clearSession();
            }
        },

        async updateProfile(payload) {
            const { data } = await api.put('/profile', payload);
            this.user = data.user;
            localStorage.setItem('studypilot_user', JSON.stringify(data.user));
            return data;
        },
    },
});
