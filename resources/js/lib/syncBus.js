const CHANNEL_NAME = 'studypilot_sync';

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
 * Notify other open tabs on the same device immediately after a mutation or email verification,
 * and notify the local sync controller to absorb the new baseline stamp without redundant refetches.
 */
export function notifySyncChange(reason = 'mutation') {
    lastLocalMutationAt = Date.now();
    for (const fn of localListeners) {
        try {
            fn(reason);
        } catch {
            // ignore listener failure
        }
    }
    const ch = getChannel();
    if (ch) {
        try {
            ch.postMessage({ type: 'sync', reason, ts: lastLocalMutationAt });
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
