import axios from 'axios';
import { inferSyncDomains, notifySyncChange } from '@/lib/syncBus';

const tokenKey = 'studypilot_token';
let activeToken = localStorage.getItem(tokenKey);

export function setApiToken(token) {
    activeToken = token;
}

const api = axios.create({
    baseURL: '/api',
    timeout: 45000,
    headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
    },
});

api.interceptors.request.use((config) => {
    if (activeToken !== localStorage.getItem(tokenKey)) {
        throw new axios.CanceledError('Your signed-in account changed.');
    }
    if (activeToken) {
        config.headers.Authorization = 'Bearer ' + activeToken;
    }
    return config;
});

api.interceptors.response.use(
    (response) => {
        const bearer = response.config?.headers?.Authorization;
        if (bearer && (bearer !== 'Bearer ' + activeToken || activeToken !== localStorage.getItem(tokenKey))) {
            return Promise.reject(new axios.CanceledError('Your signed-in account changed.'));
        }
        const method = String(response.config?.method || 'get').toLowerCase();
        const url = String(response.config?.url || '');
        const isReadOnlyPost = url.includes('/logout')
            || url.includes('/achievements/check')
            || url.includes('/preview')
            || url.includes('/simulate');
        if (['post', 'put', 'patch', 'delete'].includes(method) && !isReadOnlyPost) {
            notifySyncChange(`${method}:${url}`, inferSyncDomains(url));
        }
        return response;
    },
    (error) => {
        if (error.response?.status === 401 && activeToken
            && error.config?.headers?.Authorization === 'Bearer ' + activeToken
            && activeToken === localStorage.getItem(tokenKey)) {
            setApiToken(null);
            localStorage.removeItem('studypilot_token');
            localStorage.removeItem('studypilot_user');
            const publicAuthPaths = ['/', '/login', '/register', '/verify-email', '/forgot-password', '/reset-password'];
            if (!publicAuthPaths.includes(window.location.pathname)) {
                window.location.href = '/login';
            }
        }
        return Promise.reject(error);
    }
);

export function extractErrorMessage(error, fallback = 'Something went wrong. Please try again.') {
    const status = error?.response?.status;
    if (!status || status >= 500) return fallback;
    if (status === 429) {
        const retryAfter = Number(error?.response?.headers?.['retry-after']);
        if (Number.isFinite(retryAfter) && retryAfter > 0) {
            return `Too many requests. Please wait ${Math.ceil(retryAfter)}s and try again.`;
        }
        return 'Too many requests. Please wait a moment and try again.';
    }
    const data = error?.response?.data;
    if (data?.errors && typeof data.errors === 'object') {
        const firstKey = Object.keys(data.errors)[0];
        if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey].length) {
            return data.errors[firstKey][0];
        }
    }
    return typeof data?.message === 'string' ? data.message : fallback;
}

export default api;
