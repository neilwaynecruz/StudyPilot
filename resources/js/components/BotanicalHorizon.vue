<script setup>
defineProps({
    variant: {
        type: String,
        default: 'hero', // hero | focus
    },
});
</script>

<template>
    <!-- Original lightweight StudyPilot botanical horizon motif (theme-reactive via CSS tokens) -->
    <svg
        v-if="variant === 'hero'"
        viewBox="0 0 720 220"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
        preserveAspectRatio="xMaxYMax slice"
        class="pointer-events-none select-none absolute inset-0 w-full h-full"
    >
        <!-- Soft rising sun glow -->
        <circle cx="520" cy="118" r="54" fill="var(--botanical-sun)" />
        <!-- Distant soft hill -->
        <path d="M0 176C125 130 235 128 360 158C485 188 595 140 720 124V220H0V176Z" fill="var(--botanical-hill-1)" opacity="0.58" />
        <!-- Foreground hill -->
        <path d="M0 198C155 162 280 184 420 164C545 146 640 166 720 152V220H0V198Z" fill="var(--botanical-hill-2)" opacity="0.52" />
        <!-- Minimalist botanical pines tucked below copy horizon for crisp text legibility -->
        <g opacity="0.46">
            <rect x="408" y="182" width="3.5" height="24" rx="1.75" fill="var(--botanical-tree-2)" />
            <path d="M409.75 138C419 154 422 170 420.5 186H399C397.5 170 400.5 154 409.75 138Z" fill="var(--botanical-tree-1)" />
            <rect x="374" y="188" width="3" height="18" rx="1.5" fill="var(--botanical-tree-1)" />
            <path d="M375.5 154C383 166 385 178 384 191H367C366 178 368 166 375.5 154Z" fill="var(--botanical-hill-2)" />
        </g>
        <g opacity="0.58">
            <path d="M648 104L664 154H632L648 104Z" fill="var(--botanical-tree-1)" />
            <path d="M648 130L668 186H628L648 130Z" fill="var(--botanical-tree-2)" />
            <path d="M684 126L698 170H670L684 126Z" fill="var(--botanical-tree-1)" />
        </g>
    </svg>

    <svg
        v-else
        viewBox="0 0 800 130"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
        preserveAspectRatio="xMidYMax slice"
        class="pointer-events-none select-none absolute inset-x-0 bottom-0 w-full h-28 sm:h-32"
    >
        <path d="M0 98C160 64 290 88 450 68C600 50 700 76 800 62V130H0V98Z" fill="var(--botanical-hill-1)" opacity="0.55" />
        <g fill="var(--botanical-tree-2)" opacity="0.78">
            <path d="M46 42L68 126H24L46 42Z" />
            <path d="M98 64L116 126H80L98 64Z" fill="var(--botanical-tree-1)" />
            <path d="M168 52L188 126H148L168 52Z" />
            <path d="M634 54L654 126H614L634 54Z" fill="var(--botanical-tree-1)" />
            <path d="M698 38L722 126H674L698 38Z" />
            <path d="M758 62L778 126H738L758 62Z" fill="var(--botanical-tree-1)" />
        </g>
        <path d="M0 116C180 96 360 118 560 104C680 96 745 108 800 102V130H0V116Z" fill="var(--botanical-tree-1)" opacity="0.42" />
    </svg>
</template>
