import { defineStore } from 'pinia';
import api from '@/lib/api';

let toastSeq = 1;
let milestoneRequest;
let subjectsRequest;

export const useAppStore = defineStore('app', {
    state: () => ({
        subjects: [],
        subjectsLoaded: false,
        dashboardData: null,
        pageCache: {},
        notifications: [],
        notificationsLoaded: false,
        unreadCount: 0,
        syncVersions: null,
        syncRevisions: {
            account: 0,
            subjects: 0,
            tasks: 0,
            reviewers: 0,
            sessions: 0,
            planner: 0,
            learning: 0,
            notifications: 0,
            reflections: 0,
        },
        toasts: [],
        sidebarOpen: false,
        milestones: null,
        celebration: null,
    }),

    actions: {
        toast(message, type = 'success') {
            const id = toastSeq++;
            this.toasts.push({ id, message, type });
            setTimeout(() => {
                this.dismissToast(id);
            }, 3400);
        },

        dismissToast(id) {
            this.toasts = this.toasts.filter((t) => t.id !== id);
        },

        async fetchMilestones(afterTaskChange = false) {
            const token = localStorage.getItem('studypilot_token');
            if (milestoneRequest?.token === token) {
                if (!afterTaskChange) return milestoneRequest.promise;
                await milestoneRequest.promise.catch(() => {});
                if (localStorage.getItem('studypilot_token') !== token) return;
                return this.fetchMilestones();
            }

            const promise = api.post('/achievements/check').then(({ data }) => {
                if (localStorage.getItem('studypilot_token') !== token) return;
                this.milestones = data;
                if (data.newly_earned.length) {
                    this.celebration = data.newly_earned;
                } else if (this.celebration) {
                    const stillUnlocked = this.celebration.filter(award =>
                        data.achievements.some(item => item.slug === award.slug && item.unlocked)
                    );
                    this.celebration = stillUnlocked.length ? stillUnlocked : null;
                }
            }).finally(() => {
                if (milestoneRequest?.promise === promise) milestoneRequest = undefined;
            });
            milestoneRequest = { token, promise };
            return promise;
        },

        setSubjects(list) {
            this.subjects = list;
            this.subjectsLoaded = true;
        },

        invalidateSubjects() {
            this.subjectsLoaded = false;
        },

        getCached(key) {
            return this.pageCache[key] ?? null;
        },

        setCached(key, value) {
            this.pageCache[key] = value;
        },

        invalidateCache(prefix = '') {
            if (!prefix) {
                this.pageCache = {};
                return;
            }
            for (const k of Object.keys(this.pageCache)) {
                if (k.startsWith(prefix)) delete this.pageCache[k];
            }
        },

        invalidateForDomains(domains = []) {
            if (!Array.isArray(domains) || domains.length === 0) {
                return;
            }
            const prefixMap = {
                subjects: ['tasks_', 'reviewers_', 'study_sessions_', 'study_plan_', 'recovery_', 'timeline_', 'analytics_', 'learning_intel_', 'exam_prep', 'flashcards', 'weekly_review_'],
                tasks: ['tasks_', 'timeline_', 'study_plan_', 'recovery_', 'analytics_', 'learning_intel_', 'exam_prep', 'weekly_review_'],
                reviewers: ['reviewers_', 'flashcards_aux', 'exam_prep', 'learning_intel_', 'analytics_'],
                sessions: ['study_sessions_', 'timeline_', 'study_plan_', 'recovery_', 'analytics_', 'weekly_review_'],
                planner: ['study_plan_', 'recovery_', 'timeline_', 'analytics_', 'weekly_review_'],
                learning: ['flashcards', 'exam_prep', 'learning_intel_', 'study_plan_', 'recovery_', 'analytics_', 'weekly_review_'],
                reflections: ['weekly_review_', 'analytics_'],
            };

            if (domains.includes('subjects')) {
                this.invalidateSubjects();
            }

            const prefixes = new Set();
            for (const domain of domains) {
                for (const prefix of prefixMap[domain] || []) {
                    prefixes.add(prefix);
                }
            }
            for (const prefix of prefixes) {
                this.invalidateCache(prefix);
            }
        },

        applySyncVersions(nextVersions, unreadCount, suppressRevision = false) {
            if (typeof unreadCount === 'number') {
                this.unreadCount = unreadCount;
            }

            if (!this.syncVersions) {
                this.syncVersions = { ...nextVersions };
                return [];
            }

            const changed = [];
            for (const key of Object.keys(nextVersions)) {
                if (this.syncVersions[key] !== nextVersions[key]) {
                    changed.push(key);
                }
            }

            this.syncVersions = { ...nextVersions };
            if (changed.length === 0) return [];

            // Invalidate only affected client caches so unrelated views stay warm
            this.invalidateForDomains(changed);

            if (!suppressRevision) {
                this.bumpSyncRevisions(changed);
            }

            return changed;
        },

        bumpSyncRevisions(domains) {
            for (const key of domains) {
                if (key in this.syncRevisions) {
                    this.syncRevisions[key] += 1;
                }
            }
        },

        hydrateFromDashboard(payload) {
            this.dashboardData = payload;
            if (payload?.unread_notifications_count !== undefined) {
                this.unreadCount = payload.unread_notifications_count;
            }
            if (!this.notificationsLoaded && Array.isArray(payload?.recent_notifications)) {
                this.notifications = payload.recent_notifications;
            }
        },

        async fetchSubjects(force = false) {
            const token = localStorage.getItem('studypilot_token');
            if (!force && this.subjectsLoaded) {
                return this.subjects;
            }
            if (!force && subjectsRequest?.token === token) {
                return subjectsRequest.promise;
            }

            const promise = api.get('/subjects').then(({ data }) => {
                if (localStorage.getItem('studypilot_token') !== token) return this.subjects;
                this.subjects = data.data;
                this.subjectsLoaded = true;
                return this.subjects;
            }).finally(() => {
                if (subjectsRequest?.promise === promise) subjectsRequest = undefined;
            });
            subjectsRequest = { token, promise };
            return promise;
        },

        async fetchNotifications() {
            const { data } = await api.get('/notifications');
            this.notifications = data.data;
            this.notificationsLoaded = true;
            this.unreadCount = data.unread_count;
            return data;
        },

        async markNotificationRead(id) {
            await api.post(`/notifications/${id}/read`);
            const target = this.notifications.find((n) => n.id === id);
            if (target && !target.is_read) {
                target.is_read = true;
                this.unreadCount = Math.max(0, this.unreadCount - 1);
            }
        },

        async markAllNotificationsRead() {
            await api.post('/notifications/read-all');
            this.notifications.forEach((n) => {
                n.is_read = true;
            });
            this.unreadCount = 0;
        },

        async deleteNotification(id) {
            await api.delete(`/notifications/${id}`);
            const target = this.notifications.find((n) => n.id === id);
            if (target && !target.is_read) {
                this.unreadCount = Math.max(0, this.unreadCount - 1);
            }
            this.notifications = this.notifications.filter((n) => n.id !== id);
        },
    },
});
