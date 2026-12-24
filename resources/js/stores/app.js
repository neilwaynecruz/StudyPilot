import { defineStore } from 'pinia';
import api from '@/lib/api';

let toastSeq = 1;
let milestoneRequest;

export const useAppStore = defineStore('app', {
    state: () => ({
        subjects: [],
        notifications: [],
        unreadCount: 0,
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

        async fetchSubjects() {
            const { data } = await api.get('/subjects');
            this.subjects = data.data;
            return this.subjects;
        },

        async fetchNotifications() {
            const { data } = await api.get('/notifications');
            this.notifications = data.data;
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
