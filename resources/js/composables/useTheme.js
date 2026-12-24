import { ref, computed } from 'vue';

const STORAGE_KEY = 'studypilot_theme';
const preference = ref(readStored());
const reducedMotion = ref(document.documentElement.classList.contains('reduce-motion'));

function setReducedMotion(enabled) {
    reducedMotion.value = enabled;
    document.documentElement.classList.toggle('reduce-motion', enabled);
    try {
        localStorage.setItem('studypilot_reduce_motion', enabled ? '1' : '0');
    } catch {
        // Storage may be unavailable in private browsing.
    }
}
const systemDark = ref(getSystemDark());
let initialized = false;

function readStored() {
    try {
        const val = localStorage.getItem(STORAGE_KEY);
        if (val === 'light' || val === 'dark' || val === 'system') return val;
    } catch {
        // storage unavailable
    }
    return 'system';
}

function getSystemDark() {
    return typeof window !== 'undefined'
        && window.matchMedia
        && window.matchMedia('(prefers-color-scheme: dark)').matches;
}

function applyTheme(disableTransitions = false) {
    if (typeof document === 'undefined') return;
    const isDark = preference.value === 'dark' || (preference.value === 'system' && systemDark.value);
    const root = document.documentElement;
    if (disableTransitions) {
        root.classList.add('theme-switching');
    }
    root.classList.toggle('dark', isDark);
    root.style.colorScheme = isDark ? 'dark' : 'light';
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
        meta.setAttribute('content', isDark ? '#0F1614' : '#EAF2EC');
    }
    if (disableTransitions) {
        // Force style flush so all CSS variables snap atomically with zero mid-transition contrast glitch
        void root.offsetHeight;
        requestAnimationFrame(() => root.classList.remove('theme-switching'));
    }
}

export function initTheme() {
    if (initialized || typeof window === 'undefined') return;
    initialized = true;
    const mq = window.matchMedia('(prefers-color-scheme: dark)');
    const onChange = (e) => {
        systemDark.value = e.matches;
        if (preference.value === 'system') applyTheme();
    };
    if (mq.addEventListener) mq.addEventListener('change', onChange);
    applyTheme();
}

export function useTheme() {
    initTheme();

    const isDark = computed(() =>
        preference.value === 'dark' || (preference.value === 'system' && systemDark.value)
    );

    function setTheme(next) {
        if (next !== 'light' && next !== 'dark' && next !== 'system') return;
        preference.value = next;
        try {
            localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // ignore
        }
        applyTheme(true);
    }

    function cycleTheme() {
        const order = ['light', 'dark', 'system'];
        setTheme(order[(order.indexOf(preference.value) + 1) % order.length]);
    }

    return { preference, isDark, setTheme, cycleTheme, reducedMotion, setReducedMotion };
}
