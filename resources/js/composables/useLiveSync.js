import { watch, onMounted, onBeforeUnmount } from 'vue';
import api from '@/lib/api';
import { getLastLocalMutationAt, subscribeLocalMutation, subscribeSyncChannel } from '@/lib/syncBus';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';

const ACTIVE_POLL_MS = 5_000;
const IDLE_POLL_MS = 20_000;
const MAX_BACKOFF_MS = 30_000;
const IDLE_AFTER_MS = 180_000;
const FOCUS_MIN_GAP_MS = 1_000;
const SELF_MUTATION_WINDOW_MS = 1_800;
const BASELINE_ABSORB_MS = 650;

/**
 * Mount once inside AppLayout.vue to keep account state, notifications, caches,
 * and active views synchronized across tabs (<10ms via BroadcastChannel) and
 * across devices (5s active polling with 0-byte HTTP 304 ETag short-circuits).
 */
export function useLiveSync() {
    const auth = useAuthStore();
    const app = useAppStore();

    let timer = null;
    let absorbTimer = null;
    let inFlight = false;
    let lastCheckedAt = 0;
    let lastActivityAt = Date.now();
    let lastEtag = '';
    let consecutiveErrors = 0;
    let destroyed = false;
    const absorbedDomains = new Set();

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
        const baseMs = idle ? IDLE_POLL_MS : ACTIVE_POLL_MS;
        const backoffMs = consecutiveErrors > 0
            ? Math.min(MAX_BACKOFF_MS, baseMs * (2 ** Math.min(consecutiveErrors, 3)))
            : baseMs;
        const ms = delayMs ?? backoffMs;

        timer = setTimeout(() => {
            checkNow(false);
        }, ms);
    }

    function dispatchDomainUpdates(domains) {
        if (!domains.length) return;
        if (domains.includes('account')) {
            void auth.fetchUser().catch(() => {});
        }
        if (domains.includes('notifications') && app.notificationsLoaded) {
            void app.fetchNotifications().catch(() => {});
        }
        app.bumpSyncRevisions(domains);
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
        let nextDelayOverride;

        try {
            const headers = lastEtag ? { 'If-None-Match': lastEtag } : {};
            const res = await api.get('/sync/state', {
                headers,
                validateStatus: (status) => (status >= 200 && status < 300) || status === 304,
            });
            consecutiveErrors = 0;

            const responseEtag = res.headers?.etag || '';
            if (destroyed || res.status === 304 || (lastEtag && responseEtag && responseEtag === lastEtag) || !res.data?.versions) {
                absorbedDomains.clear();
                return;
            }

            if (responseEtag) {
                lastEtag = responseEtag;
            }

            const changed = app.applySyncVersions(
                res.data.versions,
                res.data.unread_notifications_count ?? app.unreadCount,
                true,
            );

            if (changed.length === 0) {
                absorbedDomains.clear();
                return;
            }

            const withinSelfWindow = !fromRemoteTrigger && (Date.now() - getLastLocalMutationAt() < SELF_MUTATION_WINDOW_MS);
            const suppressAll = (absorbBaselineOnly && absorbedDomains.size === 0) || (withinSelfWindow && absorbedDomains.size === 0);
            const toDispatch = suppressAll
                ? []
                : changed.filter((domain) => !absorbedDomains.has(domain));
            absorbedDomains.clear();

            if (toDispatch.length === 0) return;

            dispatchDomainUpdates(toDispatch);
        } catch (error) {
            consecutiveErrors = Math.min(consecutiveErrors + 1, 4);
            if (error?.response?.status === 429) {
                const retryAfter = Number(error.response.headers?.['retry-after']);
                if (Number.isFinite(retryAfter) && retryAfter > 0) {
                    nextDelayOverride = Math.min(60_000, Math.ceil(retryAfter) * 1_000);
                }
            }
        } finally {
            inFlight = false;
            scheduleNext(nextDelayOverride);
        }
    }

    function scheduleBaselineAbsorb(domains = []) {
        for (const domain of domains) absorbedDomains.add(domain);
        clearAbsorbTimer();
        absorbTimer = setTimeout(() => {
            absorbTimer = null;
            if (!inFlight) {
                checkNow(false, true);
            }
        }, BASELINE_ABSORB_MS);
    }

    function onLocalMutation(payload) {
        if (destroyed || !auth.isAuthenticated) return;
        const domains = payload?.domains || [];
        // Immediately drop only affected client page caches so route navigation is always fresh
        if (domains.length) {
            app.invalidateForDomains(domains);
        }
        // Quietly absorb this tab's new version stamps & ETag without swallowing other remote domains
        scheduleBaselineAbsorb(domains);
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
        consecutiveErrors = 0;
        markActivity();
        checkNow(true);
    }

    function onBroadcast(event) {
        if (event?.data?.type !== 'sync') return;
        const domains = Array.isArray(event.data.domains) ? event.data.domains : [];

        if (domains.length > 0) {
            app.invalidateForDomains(domains);
            if (!document.hidden) {
                // Instant (<10ms) cross-tab update without waiting for a /sync/state round-trip first
                dispatchDomainUpdates(domains);
                scheduleBaselineAbsorb(domains);
            }
            return;
        }

        if (!document.hidden) {
            checkNow(true);
        } else {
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
        scheduleNext(1_200);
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
 * on another tab or another device. Deduplicates in-flight refreshes, coalesces rapid
 * bursts into one trailing pass, and defers while a modal <dialog> is open.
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
    let running = false;
    let queued = false;
    let unmounted = false;

    function clearDeferred() {
        if (deferredDialog && deferredHandler) {
            deferredDialog.removeEventListener('close', deferredHandler);
        }
        deferredDialog = null;
        deferredHandler = null;
    }

    async function executeRefresh() {
        if (unmounted || options.skipWhen?.()) return;
        if (running) {
            queued = true;
            return;
        }

        running = true;
        try {
            await refreshFn();
        } catch {
            // Individual page loaders handle their own error state
        } finally {
            running = false;
            if (queued && !unmounted) {
                queued = false;
                runIfReady();
            }
        }
    }

    function runIfReady() {
        if (unmounted || options.skipWhen?.()) return;
        const openDialog = !options.allowWithDialog && typeof document !== 'undefined'
            ? document.querySelector('dialog[open]')
            : null;
        if (openDialog) {
            clearDeferred();
            deferredDialog = openDialog;
            deferredHandler = () => {
                clearDeferred();
                setTimeout(() => {
                    if (!unmounted && !options.skipWhen?.()) void executeRefresh();
                }, 100);
            };
            openDialog.addEventListener('close', deferredHandler, { once: true });
            return;
        }
        void executeRefresh();
    }

    const stop = watch(
        () => domains.map((d) => app.syncRevisions[d] ?? 0),
        () => {
            if (debounceTimer !== null) clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                debounceTimer = null;
                runIfReady();
            }, 80);
        },
    );

    onBeforeUnmount(() => {
        unmounted = true;
        queued = false;
        stop();
        clearDeferred();
        if (debounceTimer !== null) {
            clearTimeout(debounceTimer);
            debounceTimer = null;
        }
    });
}
