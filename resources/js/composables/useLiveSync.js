import { watch, onMounted, onBeforeUnmount } from 'vue';
import api from '@/lib/api';
import { getLastLocalMutationAt, subscribeLocalMutation, subscribeSyncChannel } from '@/lib/syncBus';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';

const ACTIVE_POLL_MS = 12_000;
const IDLE_POLL_MS = 30_000;
const IDLE_AFTER_MS = 180_000;
const FOCUS_MIN_GAP_MS = 2_000;
const SELF_MUTATION_WINDOW_MS = 2_000;
const BASELINE_ABSORB_MS = 900;

/**
 * Mount once inside AppLayout.vue to keep account state, notifications, caches,
 * and active views synchronized across tabs and devices only when data actually changes.
 */
export function useLiveSync() {
    const auth = useAuthStore();
    const app = useAppStore();

    let timer = null;
    let absorbTimer = null;
    let inFlight = false;
    let lastCheckedAt = 0;
    let lastActivityAt = Date.now();
    let destroyed = false;

    function markActivity() {
        lastActivityAt = Date.now();
    }

    function clearTimer() {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    function clearAbsorbTimer() {
        if (absorbTimer !== null) {
            clearTimeout(absorbTimer);
            absorbTimer = null;
        }
    }

    function scheduleNext(delayMs) {
        clearTimer();
        if (destroyed || document.hidden || !navigator.onLine || !auth.isAuthenticated) {
            return;
        }
        const idle = Date.now() - lastActivityAt > IDLE_AFTER_MS;
        const ms = delayMs ?? (idle ? IDLE_POLL_MS : ACTIVE_POLL_MS);
        timer = setTimeout(() => {
            checkNow(false);
        }, ms);
    }

    async function checkNow(fromRemoteTrigger = false, absorbBaselineOnly = false) {
        if (destroyed || inFlight || !auth.isAuthenticated || !navigator.onLine) {
            return;
        }
        if (document.hidden && !fromRemoteTrigger) {
            return;
        }

        inFlight = true;
        lastCheckedAt = Date.now();

        try {
            const { data } = await api.get('/sync/state');
            if (destroyed || !data?.versions) return;

            const isOwnRecentMutation = absorbBaselineOnly
                || (!fromRemoteTrigger && (Date.now() - getLastLocalMutationAt() < SELF_MUTATION_WINDOW_MS));
            const changed = app.applySyncVersions(
                data.versions,
                data.unread_notifications_count ?? app.unreadCount,
                true,
            );

            if (changed.length === 0) return;

            if (changed.includes('account') && !isOwnRecentMutation) {
                await auth.fetchUser().catch(() => {});
            }

            if (changed.includes('notifications') && !isOwnRecentMutation && app.notificationsLoaded) {
                app.fetchNotifications().catch(() => {});
            }

            if (!isOwnRecentMutation) {
                app.bumpSyncRevisions(changed);
            }
        } catch {
            // Silently ignore transient network blips; next scheduled tick or reconnect will retry
        } finally {
            inFlight = false;
            scheduleNext();
        }
    }

    function onLocalMutation() {
        if (destroyed || !auth.isAuthenticated) return;
        // Quietly absorb this tab's new version stamps so the next scheduled poll does not self-refetch
        clearAbsorbTimer();
        absorbTimer = setTimeout(() => {
            absorbTimer = null;
            if (!inFlight) {
                checkNow(false, true);
            }
        }, BASELINE_ABSORB_MS);
    }

    function onVisibilityChange() {
        if (document.hidden) {
            clearTimer();
            return;
        }
        markActivity();
        if (Date.now() - lastCheckedAt >= FOCUS_MIN_GAP_MS) {
            checkNow(true);
        } else {
            scheduleNext();
        }
    }

    function onWindowFocus() {
        markActivity();
        if (!document.hidden && Date.now() - lastCheckedAt >= FOCUS_MIN_GAP_MS) {
            checkNow(true);
        }
    }

    function onOnline() {
        markActivity();
        checkNow(true);
    }

    function onBroadcast(event) {
        if (event?.data?.type !== 'sync') return;
        if (!document.hidden) {
            checkNow(true);
        } else {
            // Mark cache stale immediately so switching back to this tab picks up fresh data
            app.invalidateCache();
            app.invalidateSubjects();
        }
    }

    let unsubscribeChannel = null;
    let unsubscribeLocal = null;

    onMounted(() => {
        unsubscribeChannel = subscribeSyncChannel(onBroadcast);
        unsubscribeLocal = subscribeLocalMutation(onLocalMutation);
        document.addEventListener('visibilitychange', onVisibilityChange);
        window.addEventListener('focus', onWindowFocus);
        window.addEventListener('online', onOnline);
        window.addEventListener('pointerdown', markActivity, { passive: true });
        window.addEventListener('keydown', markActivity, { passive: true });

        // Delay initial baseline slightly so first-route render gets full network priority
        scheduleNext(1_500);
    });

    onBeforeUnmount(() => {
        destroyed = true;
        clearTimer();
        clearAbsorbTimer();
        unsubscribeChannel?.();
        unsubscribeLocal?.();
        document.removeEventListener('visibilitychange', onVisibilityChange);
        window.removeEventListener('focus', onWindowFocus);
        window.removeEventListener('online', onOnline);
        window.removeEventListener('pointerdown', markActivity);
        window.removeEventListener('keydown', markActivity);
    });
}

/**
 * Subscribe a page to silent background refreshes whenever any listed domain changes
 * on another tab or another device. Never interrupts open modal dialogs; defers until close.
 *
 * @param {string[]} domains
 * @param {() => void | Promise<void>} refreshFn
 * @param {{ skipWhen?: () => boolean, allowWithDialog?: boolean }} [options]
 */
export function useSyncRefresh(domains, refreshFn, options = {}) {
    const app = useAppStore();
    let debounceTimer = null;
    let deferredDialog = null;
    let deferredHandler = null;

    function clearDeferred() {
        if (deferredDialog && deferredHandler) {
            deferredDialog.removeEventListener('close', deferredHandler);
        }
        deferredDialog = null;
        deferredHandler = null;
    }

    function runIfReady() {
        if (options.skipWhen?.()) return;
        const openDialog = !options.allowWithDialog && typeof document !== 'undefined'
            ? document.querySelector('dialog[open]')
            : null;
        if (openDialog) {
            clearDeferred();
            deferredDialog = openDialog;
            deferredHandler = () => {
                clearDeferred();
                setTimeout(() => {
                    if (!options.skipWhen?.()) refreshFn();
                }, 120);
            };
            openDialog.addEventListener('close', deferredHandler, { once: true });
            return;
        }
        refreshFn();
    }

    const stop = watch(
        () => domains.map((d) => app.syncRevisions[d] ?? 0),
        () => {
            if (debounceTimer !== null) clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                debounceTimer = null;
                runIfReady();
            }, 180);
        },
    );

    onBeforeUnmount(() => {
        stop();
        clearDeferred();
        if (debounceTimer !== null) {
            clearTimeout(debounceTimer);
            debounceTimer = null;
        }
    });
}
