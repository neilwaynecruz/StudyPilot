import { defineStore } from 'pinia';
import api from '@/lib/api';

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: JSON.parse(localStorage.getItem('studypilot_user') || 'null'),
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
            this.user = user;
            this.token = token;
            localStorage.setItem('studypilot_user', JSON.stringify(user));
            localStorage.setItem('studypilot_token', token);
        },

        clearSession() {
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
            } catch {
                this.clearSession();
                return null;
            } finally {
                this.initialized = true;
            }
        },

        async login(payload) {
            const { data } = await api.post('/login', payload);
            this.setSession(data.user, data.token);
            return data.user;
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
