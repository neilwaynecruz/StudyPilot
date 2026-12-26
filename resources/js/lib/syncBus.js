const CHANNEL_NAME = 'studypilot_sync';

const URL_DOMAIN_RULES = [
    [/\/(email\/verify|profile|password|two-factor|engagement|avatar|account)/i, ['account']],
    [/\/subjects/i, ['subjects']],
    [/\/(tasks|subtasks)/i, ['tasks']],
    [/\/reviewers/i, ['reviewers']],
    [/\/(study-sessions|focus)/i, ['sessions']],
    [/\/(planner|study-plan|study-blocks|availability|study-preferences|recovery)/i, ['planner']],
    [/\/(flashcard|reviews|exam|topics|learning|recommendations|assessments)/i, ['learning']],
    [/\/notifications/i, ['notifications']],
    [/\/(weekly-review|achievements|reflections)/i, ['reflections']],
];

let channel = null;
let lastLocalMutationAt = 0;
const localListeners = new Set();

function getChannel() {
    if (channel) return channel;
    if (typeof window !== 'undefined' && 'BroadcastChannel' in window) {
        try {
            channel = new BroadcastChannel(CHANNEL_NAME);
        } catch {
            channel = null;
        }
    }
    return channel;
}

export function getLastLocalMutationAt() {
    return lastLocalMutationAt;
}

/**
 * Map a StudyPilot API path to the exact sync domain(s) it mutates so
 * same-device tabs and client caches update instantaneously without full reloads.
 *
 * @param {string} url
 * @returns {string[]}
 */
export function inferSyncDomains(url = '') {
    const matched = new Set();
    for (const [pattern, domains] of URL_DOMAIN_RULES) {
        if (pattern.test(url)) {
            for (const domain of domains) matched.add(domain);
        }
    }
    return [...matched];
}

/**
 * Notify other open tabs on the same device immediately after a mutation or email verification,
 * and notify the local sync controller to invalidate affected caches and absorb the new server baseline.
 *
 * @param {string} reason
 * @param {string[]} [domains]
 */
export function notifySyncChange(reason = 'mutation', domains = []) {
    lastLocalMutationAt = Date.now();
    const cleanDomains = Array.isArray(domains) ? [...new Set(domains.filter(Boolean))] : [];

    for (const fn of localListeners) {
        try {
            fn({ reason, domains: cleanDomains, ts: lastLocalMutationAt });
        } catch {
            // ignore listener failure
        }
    }
    const ch = getChannel();
    if (ch) {
        try {
            ch.postMessage({ type: 'sync', reason, domains: cleanDomains, ts: lastLocalMutationAt });
        } catch {
            // ignore closed channel
        }
    }
}

export function subscribeLocalMutation(handler) {
    localListeners.add(handler);
    return () => {
        localListeners.delete(handler);
    };
}

export function subscribeSyncChannel(handler) {
    const ch = getChannel();
    if (!ch) return () => {};
    ch.addEventListener('message', handler);
    return () => {
        ch.removeEventListener('message', handler);
    };
}
