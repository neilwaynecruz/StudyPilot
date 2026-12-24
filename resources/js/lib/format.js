export function formatDate(dateStr) {
    if (!dateStr) return '—';
    const [y, m, d] = dateStr.split('T')[0].split('-').map(Number);
    const dt = new Date(y, m - 1, d);
    return dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

export function formatShortDate(dateStr) {
    if (!dateStr) return '—';
    const [y, m, d] = dateStr.split('T')[0].split('-').map(Number);
    const dt = new Date(y, m - 1, d);
    return dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}

export function formatRelativeDue(days) {
    if (days === null || days === undefined) return 'No due date';
    if (days < 0) return `${Math.abs(days)}d overdue`;
    if (days === 0) return 'Due today';
    if (days === 1) return 'Due tomorrow';
    return `In ${days}d`;
}

export function formatClockTime(value) {
    const clock = /(?:^|[T ])([01]\d|2[0-3]):([0-5]\d)/.exec(value ?? '');
    if (!clock) return '—';

    const hour = Number(clock[1]);
    return (hour % 12 || 12) + ':' + clock[2] + (hour < 12 ? ' AM' : ' PM');
}

export function formatClockRange(start, end) {
    if (!start || !end) return '—';
    return formatClockTime(start) + ' – ' + formatClockTime(end);
}

export function forecastLabel(value) {
    return {
        'No Available Capacity': 'No study time available',
        'Insufficient Estimates': 'Missing time estimates',
        'Limited Flexibility': 'Little time to spare',
        'Overloaded': 'More study time needed',
        'Manageable': 'Fits overall',
    }[value] ?? value;
}

export function formatMinutes(mins) {
    const total = Number(mins) || 0;
    if (total < 60) return `${total}m`;
    const h = Math.floor(total / 60);
    const m = total % 60;
    return m === 0 ? `${h}h` : `${h}h ${m}m`;
}

export function formatTimeAgo(isoStr) {
    if (!isoStr) return 'Never';
    const diff = Math.floor((Date.now() - new Date(isoStr).getTime()) / 1000);
    if (diff < 60) return 'Just now';
    if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
    if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
    const days = Math.floor(diff / 86400);
    return days === 1 ? 'Yesterday' : `${days}d ago`;
}

export function riskBadgeClass(label) {
    switch (label) {
        case 'Overdue':
        case 'Critical':
        case 'Critical Week':
        case 'At Risk':
            return 'tone-danger';
        case 'High Risk':
            return 'tone-orange';
        case 'Needs Attention':
        case 'Needs Focus':
        case 'Moderate Risk':
            return 'tone-warn';
        case 'Safe':
        case 'Healthy':
        case 'Low Risk':
        case 'Completed':
            return 'tone-safe';
        case 'Insufficient Data':
        default:
            return 'tone-neutral';
    }
}

export function priorityBadgeClass(priority) {
    switch (priority) {
        case 'High':
            return 'tone-orange';
        case 'Medium':
            return 'tone-warn';
        default:
            return 'tone-info';
    }
}

export function confidenceBadgeClass(level) {
    switch (level) {
        case 'not_understood':
            return 'tone-danger';
        case 'little':
            return 'tone-warn';
        case 'can_explain':
            return 'tone-info';
        case 'ready':
            return 'tone-safe';
        default:
            return 'tone-neutral';
    }
}

export function healthBarColor(label) {
    if (label === 'At Risk') return 'var(--tone-danger-fg)';
    if (label === 'Needs Focus') return 'var(--tone-warn-fg)';
    if (label === 'Insufficient Data') return 'var(--text-muted)';
    return 'var(--brand-accent)';
}

export function todayIso() {
    const timezone = typeof document !== 'undefined' ? document.documentElement.dataset.studyTimezone : undefined;
    if (timezone) {
        const parts = new Intl.DateTimeFormat('en-US', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date());
        const date = Object.fromEntries(parts.map(({ type, value }) => [type, value]));
        return [date.year, date.month, date.day].join('-');
    }
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

export function chartThemeColors(dark = null) {
    const isDark = dark !== null
        ? Boolean(dark)
        : (typeof document !== 'undefined' && document.documentElement.classList.contains('dark'));

    return isDark
        ? {
            bar: '#7CC49E',
            barHover: '#90D1AF',
            accent: '#7CC49E',
            accentSoft: 'rgba(124, 196, 158, 0.16)',
            grid: '#22312C',
            tick: '#82968C',
            text: '#B1C0B8',
            muted: '#293A34',
            tooltipBg: '#1F2D28',
            tooltipFg: '#EEF3EF',
            danger: '#E3948F',
            safe: '#7CC49E',
            info: '#A39AD4',
            warn: '#E8A66E',
            gold: '#E8C96D',
        }
        : {
            bar: '#276A55',
            barHover: '#1B4E3E',
            accent: '#226853',
            accentSoft: 'rgba(117, 185, 154, 0.22)',
            grid: '#E3ECE6',
            tick: '#657C73',
            text: '#435A51',
            muted: '#D5E2DA',
            tooltipBg: '#162922',
            tooltipFg: '#F5F0E5',
            danger: '#D98985',
            safe: '#276A55',
            info: '#8A82B8',
            warn: '#EAA16B',
            gold: '#EBCB6C',
        };
}

export const SUBJECT_COLORS = [
    '#176A58',
    '#2563EB',
    '#B9382C',
    '#6D4AA6',
    '#B85A1B',
    '#0E7490',
    '#9D3B6F',
    '#2F7A48',
];

export const TASK_TYPES = [
    'Assignment', 'Quiz', 'Exam', 'Project',
    'Report', 'Presentation', 'Reviewer', 'Research', 'Personal',
];

export const CONFIDENCE_OPTIONS = [
    { value: 'not_understood', label: 'I do not understand yet' },
    { value: 'little', label: 'I understand a little' },
    { value: 'can_explain', label: 'I can explain it' },
    { value: 'ready', label: 'I am ready for quiz or exam' },
];
