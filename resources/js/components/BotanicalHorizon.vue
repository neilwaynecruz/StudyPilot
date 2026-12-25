<script setup>
import { computed } from 'vue';

const props = defineProps({
    variant: {
        type: String,
        default: 'hero', // hero | focus
    },
    scene: {
        type: String,
        default: 'still', // breeze | walk | still
    },
    running: {
        type: Boolean,
        default: false,
    },
    isBreak: {
        type: Boolean,
        default: false,
    },
    completed: {
        type: Boolean,
        default: false,
    },
    progress: {
        type: Number,
        default: 0, // 0..1 for countdowns, -1 for stopwatch
    },
});

const isAnimated = computed(() => props.variant === 'focus' && props.scene !== 'still');
const isMoving = computed(() => isAnimated.value && props.running && !props.completed);
const isStopwatch = computed(() => props.progress < 0);
const clampedProgress = computed(() => {
    if (props.completed) return 1;
    if (isStopwatch.value) return 0.5;
    return Math.min(1, Math.max(0, Number(props.progress) || 0));
});

function quadPoint(t, p0, p1, p2) {
    const u = 1 - t;
    return {
        x: u * u * p0.x + 2 * u * t * p1.x + t * t * p2.x,
        y: u * u * p0.y + 2 * u * t * p1.y + t * t * p2.y,
    };
}

// Gentle curve across the foreground meadow from left grove to the cozy study cottage
const walkerPoint = computed(() => {
    const t = clampedProgress.value;
    return quadPoint(t, { x: 118, y: 186 }, { x: 410, y: 156 }, { x: 678, y: 180 });
});

// Path length ~565px for illuminating the walked trail behind the companion
const trailDashOffset = computed(() => {
    if (isStopwatch.value) return 565;
    return Math.round(565 * (1 - clampedProgress.value));
});

const focusClasses = computed(() => ({
    'focus-scene': true,
    'is-animated': isAnimated.value,
    'is-moving': isMoving.value,
    'is-break': props.isBreak,
    'is-completed': props.completed,
    'is-stopwatch': isStopwatch.value,
}));
</script>

<template>
    <!-- Original lightweight StudyPilot botanical horizon motif for Dashboard hero -->
    <svg
        v-if="variant === 'hero'"
        viewBox="0 0 720 220"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
        preserveAspectRatio="xMaxYMax slice"
        class="pointer-events-none select-none absolute inset-0 w-full h-full"
    >
        <circle cx="520" cy="118" r="54" fill="var(--botanical-sun)" />
        <path d="M0 176C125 130 235 128 360 158C485 188 595 140 720 124V220H0V176Z" fill="var(--botanical-hill-1)" opacity="0.58" />
        <path d="M0 198C155 162 280 184 420 164C545 146 640 166 720 152V220H0V198Z" fill="var(--botanical-hill-2)" opacity="0.52" />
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

    <!-- Focus mode handcrafted botanical diorama (Breeze | Walk | Still) -->
    <div v-else :class="focusClasses" aria-hidden="true" class="pointer-events-none select-none absolute inset-0 overflow-hidden">
        <!-- UPPER SKY LAYER: atmospheric gradients, crescent moon / warm sun, stars, clouds, wind currents & leaves/fireflies -->
        <svg
            viewBox="0 0 800 260"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            preserveAspectRatio="xMidYMin meet"
            class="absolute inset-x-0 top-0 w-full h-auto"
        >
            <defs>
                <!-- Smooth atmospheric radial glows (zero hard edges!) -->
                <radialGradient id="sp-celestial-glow" cx="50%" cy="50%" r="50%">
                    <stop offset="0%" stop-color="var(--accent-gold)" stop-opacity="0.34" />
                    <stop offset="48%" stop-color="var(--accent-apricot)" stop-opacity="0.12" />
                    <stop offset="100%" stop-color="var(--accent-gold)" stop-opacity="0" />
                </radialGradient>
                <radialGradient id="sp-sun-core" cx="50%" cy="50%" r="50%">
                    <stop offset="0%" stop-color="#FFFDF5" stop-opacity="0.95" />
                    <stop offset="65%" stop-color="var(--accent-gold)" stop-opacity="0.62" />
                    <stop offset="100%" stop-color="var(--accent-apricot)" stop-opacity="0" />
                </radialGradient>
                <radialGradient id="sp-firefly-glow" cx="50%" cy="50%" r="50%">
                    <stop offset="0%" stop-color="var(--accent-gold)" stop-opacity="0.95" />
                    <stop offset="55%" stop-color="var(--accent-gold)" stop-opacity="0.35" />
                    <stop offset="100%" stop-color="var(--accent-gold)" stop-opacity="0" />
                </radialGradient>
            </defs>

            <!-- Quiet left-sky celestial nook (always clear of top controls & center timer!) -->
            <g transform="translate(88, 124)" class="celestial-body">
                <circle r="58" fill="url(#sp-celestial-glow)" class="celestial-halo" />
                <!-- Light mode: warm painterly morning sun -->
                <circle r="20" fill="url(#sp-sun-core)" style="opacity: var(--focus-sun-opacity)" />
                <!-- Dark mode: crisp handcrafted crescent moon -->
                <path
                    d="M6 -14 A15 15 0 1 0 18 8 A12 12 0 1 1 6 -14 Z"
                    fill="var(--accent-gold)"
                    style="opacity: var(--focus-moon-opacity)"
                />
            </g>

            <!-- Dark mode twinkling stars tucked cleanly into left & right sky flanks -->
            <g class="stars-layer" style="fill: var(--focus-star)">
                <circle class="star star-1" cx="42" cy="84" r="1.4" />
                <circle class="star star-2" cx="144" cy="96" r="1.2" />
                <circle class="star star-3" cx="182" cy="144" r="1.5" />
                <circle class="star star-4" cx="56" cy="176" r="1.1" />
                <circle class="star star-5" cx="634" cy="108" r="1.3" />
                <circle class="star star-6" cx="696" cy="92" r="1.6" />
                <circle class="star star-7" cx="748" cy="134" r="1.2" />
                <circle class="star star-8" cx="668" cy="166" r="1.1" />
                <circle class="star star-9" cx="764" cy="184" r="1.4" />
            </g>

            <!-- Soft drifting atmospheric clouds (subtle in Dark, airy in Light) -->
            <g v-if="scene !== 'still'" class="clouds-layer" style="fill: var(--focus-cloud)">
                <g class="cloud cloud-1">
                    <path d="M52 152 h54 a10 10 0 0 0 0-20 a14 14 0 0 0-26-5 a12 12 0 0 0-22 6 a9.5 9.5 0 0 0-6 19 Z" />
                </g>
                <g class="cloud cloud-2">
                    <path d="M618 134 h64 a11 11 0 0 0 0-22 a16 16 0 0 0-30-6 a13 13 0 0 0-25 7 a10.5 10.5 0 0 0-9 21 Z" />
                </g>
            </g>

            <!-- Visible graceful curling wind currents (richer in Breeze, softer in Walk) -->
            <g v-if="scene !== 'still'" class="wind-layer" :opacity="scene === 'breeze' ? 0.95 : 0.45">
                <path
                    class="wind-ribbon wind-1"
                    d="M-40 132 C72 112, 168 150, 290 126 C392 106, 476 138, 594 116 C648 106, 680 94, 672 82 C664 72, 646 78, 652 90"
                    stroke="var(--focus-wind)"
                    stroke-width="2"
                    stroke-linecap="round"
                />
                <path
                    class="wind-ribbon wind-2"
                    d="M90 190 C210 172, 330 206, 466 184 C584 166, 676 192, 796 172"
                    stroke="var(--focus-wind)"
                    stroke-width="1.75"
                    stroke-linecap="round"
                />
                <path
                    class="wind-ribbon wind-3"
                    d="M-20 232 C120 218, 250 242, 396 226 C530 212, 660 234, 820 216"
                    stroke="var(--focus-wind)"
                    stroke-width="1.5"
                    stroke-linecap="round"
                />
                <path
                    v-if="scene === 'breeze'"
                    class="wind-ribbon wind-4"
                    d="M440 108 C536 92, 622 120, 720 100 C754 93, 774 84, 768 74 C762 66, 748 72, 754 81"
                    stroke="var(--focus-wind)"
                    stroke-width="1.5"
                    stroke-linecap="round"
                />
            </g>

            <!-- Breeze scene: tumbling botanical leaves (Light) & warm pulsing fireflies (Dark) -->
            <g v-if="scene === 'breeze'" class="motes-layer">
                <!-- Sculpted leaves (primarily visible in Light, glowing gold in Dark) -->
                <g class="mote mote-1" transform="translate(64, 152)">
                    <circle r="7.5" fill="url(#sp-firefly-glow)" style="opacity: var(--focus-moon-opacity)" />
                    <path d="M-6 0 C-3 -4.5, 3 -4.5, 6 0 C3 4.5, -3 4.5, -6 0 Z" fill="var(--focus-leaf)" />
                </g>
                <g class="mote mote-2" transform="translate(184, 108)">
                    <circle r="7" fill="url(#sp-firefly-glow)" style="opacity: var(--focus-moon-opacity)" />
                    <path d="M-5 0 C-2.5 -3.8, 2.5 -3.8, 5 0 C2.5 3.8, -2.5 3.8, -5 0 Z" fill="var(--focus-leaf-alt)" />
                </g>
                <g class="mote mote-3" transform="translate(296, 198)">
                    <circle r="8" fill="url(#sp-firefly-glow)" style="opacity: var(--focus-moon-opacity)" />
                    <path d="M-5.5 0 C-2.8 -4, 2.8 -4, 5.5 0 C2.8 4, -2.8 4, -5.5 0 Z" fill="var(--focus-leaf)" />
                </g>
                <g class="mote mote-4" transform="translate(492, 134)">
                    <circle r="7" fill="url(#sp-firefly-glow)" style="opacity: var(--focus-moon-opacity)" />
                    <path d="M-5 0 C-2.5 -3.6, 2.5 -3.6, 5 0 C2.5 3.6, -2.5 3.6, -5 0 Z" fill="var(--focus-leaf-alt)" />
                </g>
                <g class="mote mote-5" transform="translate(612, 184)">
                    <circle r="8.5" fill="url(#sp-firefly-glow)" style="opacity: var(--focus-moon-opacity)" />
                    <path d="M-6 0 C-3 -4.2, 3 -4.2, 6 0 C3 4.2, -3 4.2, -6 0 Z" fill="var(--focus-leaf)" />
                </g>
                <g class="mote mote-6" transform="translate(132, 224)">
                    <circle r="7" fill="url(#sp-firefly-glow)" style="opacity: var(--focus-moon-opacity)" />
                    <path d="M-4.8 0 C-2.4 -3.4, 2.4 -3.4, 4.8 0 C2.4 3.4, -2.4 3.4, -4.8 0 Z" fill="var(--focus-leaf-alt)" />
                </g>
                <g class="mote mote-7" transform="translate(544, 212)">
                    <circle r="7.5" fill="url(#sp-firefly-glow)" style="opacity: var(--focus-moon-opacity)" />
                    <path d="M-5.2 0 C-2.6 -3.8, 2.6 -3.8, 5.2 0 C2.6 3.8, -2.6 3.8, -5.2 0 Z" fill="var(--focus-leaf)" />
                </g>
                <g class="mote mote-8" transform="translate(692, 146)">
                    <circle r="6.5" fill="url(#sp-firefly-glow)" style="opacity: var(--focus-moon-opacity)" />
                    <path d="M-4.6 0 C-2.3 -3.2, 2.3 -3.2, 4.6 0 C2.3 3.2, -2.3 3.2, -4.6 0 Z" fill="var(--focus-leaf-alt)" />
                </g>

                <!-- Two delicate distant gliding birds in Breeze mode -->
                <g class="birds-flock" stroke="var(--botanical-tree-1)" stroke-width="1.5" stroke-linecap="round">
                    <path class="bird-1" d="M210 92 Q216 86 222 92 Q228 86 234 92" />
                    <path class="bird-2" d="M238 104 Q243 99 248 104 Q253 99 258 104" />
                </g>
            </g>
        </svg>

        <!-- LOWER LANDSCAPE DIORAMA: layered mountains, valley mist, handcrafted multi-tiered trees, meadow & Walk trail -->
        <svg
            viewBox="0 0 800 220"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            preserveAspectRatio="xMidYMax meet"
            class="absolute inset-x-0 bottom-0 w-full h-auto"
        >
            <defs>
                <radialGradient id="sp-lantern-aura" cx="50%" cy="50%" r="50%">
                    <stop offset="0%" stop-color="var(--accent-gold)" stop-opacity="0.82" />
                    <stop offset="45%" stop-color="var(--accent-apricot)" stop-opacity="0.28" />
                    <stop offset="100%" stop-color="var(--accent-gold)" stop-opacity="0" />
                </radialGradient>
                <radialGradient id="sp-hand-light" cx="50%" cy="50%" r="50%">
                    <stop offset="0%" stop-color="var(--accent-gold)" stop-opacity="0.9" />
                    <stop offset="50%" stop-color="var(--accent-gold)" stop-opacity="0.24" />
                    <stop offset="100%" stop-color="var(--accent-gold)" stop-opacity="0" />
                </radialGradient>
                <linearGradient id="sp-mist-band" x1="0%" y1="0%" x2="100%" y2="0%">
                    <stop offset="0%" stop-color="var(--focus-mist)" stop-opacity="0" />
                    <stop offset="30%" stop-color="var(--focus-mist)" stop-opacity="1" />
                    <stop offset="70%" stop-color="var(--focus-mist)" stop-opacity="0.85" />
                    <stop offset="100%" stop-color="var(--focus-mist)" stop-opacity="0" />
                </linearGradient>
            </defs>

            <!-- Far misty mountain range -->
            <path
                d="M0 156 C105 112 205 128 310 144 C415 160 520 118 635 128 C710 135 760 116 800 108 V220 H0 Z"
                fill="var(--botanical-hill-1)"
                opacity="0.46"
            />

            <!-- Slow drifting valley mist ribbon -->
            <g v-if="scene !== 'still'" class="mist-layer">
                <ellipse class="mist-band" cx="400" cy="154" rx="340" ry="18" fill="url(#sp-mist-band)" />
            </g>

            <!-- Midground rolling hill -->
            <path
                d="M0 176 C165 144 315 168 475 150 C610 135 715 154 800 142 V220 H0 Z"
                fill="var(--botanical-hill-2)"
                opacity="0.54"
            />

            <!-- HANDCRAFTED LEFT BOTANICAL GROVE (multi-tiered evergreens + rounded cypress) -->
            <g class="grove-left">
                <!-- Tall layered pine 1 -->
                <g class="tree tree-1">
                    <rect x="40" y="168" width="4.4" height="32" rx="2" fill="var(--botanical-tree-2)" />
                    <path d="M42.2 126 C53 142 61 156 64 174 C52 170 32.4 170 20.4 174 C23.4 156 31.4 142 42.2 126 Z" fill="var(--botanical-tree-2)" />
                    <path d="M42.2 102 C51 118 57 132 60 148 C49 144 35.4 144 24.4 148 C27.4 132 33.4 118 42.2 102 Z" fill="var(--botanical-tree-1)" />
                    <path d="M42.2 80 C49 94 53 106 55 120 C47 117 37.4 117 29.4 120 C31.4 106 35.4 94 42.2 80 Z" fill="var(--botanical-tree-1)" />
                </g>

                <!-- Organic rounded eucalyptus tree 2 -->
                <g class="tree tree-2">
                    <rect x="86" y="164" width="3.8" height="34" rx="1.9" fill="var(--botanical-tree-2)" />
                    <path d="M88 118 C101 124 106 144 102 162 C96 170 80 170 74 162 C70 144 75 124 88 118 Z" fill="var(--botanical-tree-1)" />
                    <path d="M88 122 C96 128 99 142 97 156 C92 160 88 160 88 122 Z" fill="var(--botanical-hill-2)" opacity="0.35" />
                </g>

                <!-- Mid layered pine 3 -->
                <g class="tree tree-3">
                    <rect x="134" y="172" width="3.8" height="28" rx="1.9" fill="var(--botanical-tree-2)" />
                    <path d="M135.9 138 C144 152 150 164 153 178 C143 175 128.8 175 118.8 178 C121.8 164 127.8 152 135.9 138 Z" fill="var(--botanical-tree-2)" />
                    <path d="M135.9 116 C142.5 129 147.5 141 149.5 154 C141.5 151 130.3 151 122.3 154 C124.3 141 129.3 129 135.9 116 Z" fill="var(--botanical-tree-1)" />
                </g>

                <!-- Soft botanical bush -->
                <path d="M10 194 C14 176 34 172 48 182 C58 174 74 178 78 194 Z" fill="var(--botanical-tree-2)" opacity="0.72" />
            </g>

            <!-- HANDCRAFTED RIGHT BOTANICAL GROVE -->
            <g class="grove-right">
                <!-- Organic rounded cypress 4 -->
                <g class="tree tree-4">
                    <rect x="640" y="168" width="3.6" height="30" rx="1.8" fill="var(--botanical-tree-2)" />
                    <path d="M641.8 126 C653 132 657 148 654 166 C648 172 635 172 630 166 C626 148 631 132 641.8 126 Z" fill="var(--botanical-tree-1)" />
                </g>

                <!-- Tall layered pine 5 (behind cottage) -->
                <g class="tree tree-5">
                    <rect x="752" y="162" width="4.4" height="36" rx="2" fill="var(--botanical-tree-2)" />
                    <path d="M754.2 120 C765 136 773 150 776 168 C764 164 744.4 164 732.4 168 C735.4 150 743.4 136 754.2 120 Z" fill="var(--botanical-tree-2)" />
                    <path d="M754.2 96 C763 112 769 126 772 142 C761 138 747.4 138 736.4 142 C739.4 126 745.4 112 754.2 96 Z" fill="var(--botanical-tree-1)" />
                    <path d="M754.2 76 C761 90 765 102 767 116 C759 113 749.4 113 741.4 116 C743.4 102 747.4 90 754.2 76 Z" fill="var(--botanical-tree-1)" />
                </g>

                <!-- Companion pine 6 (only in Breeze/Still so Walk cottage has clean breathing room) -->
                <g v-if="scene !== 'walk'" class="tree tree-6">
                    <rect x="696" y="168" width="4" height="32" rx="2" fill="var(--botanical-tree-2)" />
                    <path d="M698 130 C708 145 715 158 718 174 C707 170 689 170 678 174 C681 158 688 145 698 130 Z" fill="var(--botanical-tree-2)" />
                    <path d="M698 106 C706 120 711 132 714 146 C704 143 692 143 682 146 C685 132 690 120 698 106 Z" fill="var(--botanical-tree-1)" />
                </g>
            </g>

            <!-- Foreground meadow -->
            <path
                d="M0 192 C185 168 380 192 580 176 C685 168 745 180 800 174 V220 H0 Z"
                fill="var(--botanical-tree-1)"
                opacity="0.46"
            />
            <path
                d="M0 206 C210 192 430 208 640 196 C720 192 768 198 800 194 V220 H0 Z"
                fill="var(--botanical-tree-2)"
                opacity="0.34"
            />

            <!-- Foreground swaying grass tufts & ferns -->
            <g stroke="var(--botanical-tree-2)" stroke-width="1.8" stroke-linecap="round" opacity="0.65">
                <g class="tuft tuft-1" transform="translate(182, 206)">
                    <path d="M0 0 Q-4 -10 -7 -16" />
                    <path d="M2 0 Q3 -11 2 -18" />
                    <path d="M4 0 Q9 -9 12 -14" />
                </g>
                <g class="tuft tuft-2" transform="translate(362, 208)">
                    <path d="M0 0 Q-3 -8 -6 -13" />
                    <path d="M2 0 Q4 -10 5 -15" />
                </g>
                <g class="tuft tuft-3" transform="translate(568, 202)">
                    <path d="M0 0 Q-4 -9 -8 -15" />
                    <path d="M2 0 Q2 -11 1 -17" />
                    <path d="M4 0 Q8 -8 11 -13" />
                </g>
            </g>

            <!-- WALK SCENE: illuminated meadow footpath, cozy study cottage & expressive walking companion -->
            <g v-if="scene === 'walk'" class="walk-layer">
                <!-- Base dashed meadow trail -->
                <path
                    d="M118 186 Q410 156 678 180"
                    stroke="var(--focus-trail)"
                    stroke-width="2.6"
                    stroke-dasharray="5 7"
                    stroke-linecap="round"
                />
                <!-- Illuminated progress trail behind the walker -->
                <path
                    d="M118 186 Q410 156 678 180"
                    stroke="var(--focus-trail-done)"
                    stroke-width="2.8"
                    stroke-dasharray="565"
                    :stroke-dashoffset="trailDashOffset"
                    stroke-linecap="round"
                    class="trail-progress"
                />

                <!-- Cozy destination study cottage + chimney smoke + glowing lantern -->
                <g transform="translate(706, 184)" class="study-cottage">
                    <!-- Warm welcoming aura -->
                    <circle cx="-4" cy="-22" r="44" fill="url(#sp-lantern-aura)" class="cottage-aura" />
                    <!-- Chimney + rising smoke puffs while focusing -->
                    <rect x="10" y="-44" width="6" height="16" rx="1.5" fill="var(--focus-cottage-roof)" />
                    <circle class="chimney-puff puff-1" cx="13" cy="-49" r="3.2" fill="var(--focus-cloud)" />
                    <circle class="chimney-puff puff-2" cx="16" cy="-58" r="4.2" fill="var(--focus-cloud)" />
                    <circle class="chimney-puff puff-3" cx="19" cy="-68" r="5" fill="var(--focus-cloud)" />
                    <!-- Cottage walls -->
                    <rect x="-20" y="-26" width="38" height="26" rx="2.5" fill="var(--focus-cottage)" />
                    <!-- Pitched roof -->
                    <path d="M-26 -24 L-1 -45 L24 -24 Z" fill="var(--focus-cottage-roof)" />
                    <!-- Arched wooden door -->
                    <path d="M-12 0 V-13 A5 5 0 0 1 -2 -13 V0 Z" fill="var(--focus-cottage-roof)" />
                    <!-- Warm lit study window -->
                    <rect x="3" y="-18" width="10" height="10" rx="2" fill="var(--accent-gold)" class="cottage-window" />
                    <line x1="8" y1="-18" x2="8" y2="-8" stroke="var(--focus-cottage-roof)" stroke-width="1" />
                    <line x1="3" y1="-13" x2="13" y2="-13" stroke="var(--focus-cottage-roof)" stroke-width="1" />
                    <!-- Hanging porch lantern -->
                    <circle cx="-18" cy="-16" r="2.8" fill="var(--accent-gold)" class="hand-lantern" />
                </g>

                <!-- Expressive handcrafted walking student companion -->
                <g
                    class="walker-track"
                    :style="!isStopwatch ? { transform: `translate(${walkerPoint.x.toFixed(1)}px, ${walkerPoint.y.toFixed(1)}px)` } : undefined"
                >
                    <g class="walker-body">
                        <!-- Grounded shadow -->
                        <ellipse cx="0" cy="3" rx="11" ry="2.8" fill="var(--botanical-tree-2)" opacity="0.34" />

                        <!-- BREAK MODE: seated resting companion with steaming warm mug -->
                        <g v-if="isBreak" class="walker-resting">
                            <!-- Small hillside resting log -->
                            <rect x="-12" y="-5" width="22" height="6" rx="3" fill="var(--botanical-tree-2)" />
                            <!-- Backpack beside companion -->
                            <rect x="-11" y="-17" width="7.5" height="11" rx="3" fill="var(--focus-walker-scarf)" />
                            <!-- Seated coat silhouette -->
                            <path d="M-4 -19 C2 -19 5 -15 5 -8 L5 -2 L-5 -2 L-5 -15 Z" fill="var(--focus-walker)" />
                            <!-- Stretched leg -->
                            <path d="M3 -4 L12 -1" stroke="var(--focus-walker)" stroke-width="3.2" stroke-linecap="round" />
                            <!-- Head -->
                            <circle cx="0" cy="-25.5" r="5.5" fill="var(--focus-walker)" />
                            <!-- Warm mug + animated steam -->
                            <rect x="9" y="-12" width="5.5" height="5.5" rx="1.4" fill="var(--focus-walker-scarf)" />
                            <path class="steam-wisp steam-1" d="M10.5 -14 Q12.5 -18 10.5 -22" stroke="var(--accent-gold)" stroke-width="1.5" stroke-linecap="round" />
                            <path class="steam-wisp steam-2" d="M13.5 -14 Q15.5 -18 13.5 -22" stroke="var(--accent-gold)" stroke-width="1.3" stroke-linecap="round" />
                        </g>

                        <!-- FOCUS / IDLE MODE: walking student silhouette with fluttering scarf & lantern -->
                        <g v-else class="walker-figure">
                            <!-- Soft lantern light pool on ground -->
                            <circle cx="13" cy="-12" r="18" fill="url(#sp-hand-light)" class="hand-lantern-glow" />
                            <!-- Swinging legs -->
                            <line class="walker-leg leg-back" x1="-1.5" y1="-11" x2="-6" y2="2" stroke="var(--focus-walker)" stroke-width="3.2" stroke-linecap="round" />
                            <line class="walker-leg leg-front" x1="1.5" y1="-11" x2="6.5" y2="2" stroke="var(--focus-walker)" stroke-width="3.2" stroke-linecap="round" />
                            <!-- Fluttering scarf tail -->
                            <path class="walker-scarf" d="M-2 -21 Q-10 -22 -16 -18 Q-12 -15 -4 -17 Z" fill="var(--focus-walker-scarf)" />
                            <!-- Backpack -->
                            <rect x="-11" y="-24" width="7" height="12.5" rx="3" fill="var(--focus-walker-scarf)" />
                            <!-- Coat / torso -->
                            <path d="M-5 -24.5 C-5 -26 4.5 -26 5.5 -23 L7 -10 C3 -8.5 -4 -8.5 -6 -10 Z" fill="var(--focus-walker)" />
                            <!-- Head -->
                            <circle cx="0.5" cy="-31.5" r="5.5" fill="var(--focus-walker)" />
                            <!-- Forward arm holding warm study lantern -->
                            <path class="walker-arm" d="M3 -20 L11.5 -14.5" stroke="var(--focus-walker)" stroke-width="2.6" stroke-linecap="round" />
                            <circle cx="12.5" cy="-12.5" r="3.2" fill="var(--accent-gold)" class="hand-lantern" />
                        </g>
                    </g>
                </g>
            </g>

            <!-- Completion celebratory warm rising sparks -->
            <g v-if="completed && scene !== 'still'" class="celebration-sparks">
                <circle class="spark spark-1" cx="340" cy="148" r="3.4" fill="var(--accent-gold)" />
                <circle class="spark spark-2" cx="400" cy="138" r="4" fill="var(--accent-apricot)" />
                <circle class="spark spark-3" cx="460" cy="150" r="3.4" fill="var(--accent-gold)" />
                <circle class="spark spark-4" cx="696" cy="144" r="3.8" fill="var(--accent-gold)" />
                <circle class="spark spark-5" cx="722" cy="150" r="3.2" fill="var(--accent-apricot)" />
            </g>
        </svg>
    </div>
</template>

<style scoped>
/* Celestial gentle breathing & twinkling stars */
.celestial-halo {
    transform-box: fill-box;
    transform-origin: center;
    transition: transform 600ms ease, opacity 500ms ease;
}

.focus-scene.is-moving .celestial-halo {
    animation: halo-breathe 6.5s ease-in-out infinite alternate;
}

.focus-scene.is-completed .celestial-halo {
    transform: scale(1.3);
}

@keyframes halo-breathe {
    0% { transform: scale(0.95); opacity: 0.78; }
    100% { transform: scale(1.12); opacity: 1; }
}

.star {
    animation: star-twinkle 4.5s ease-in-out infinite alternate;
    animation-play-state: paused;
}

.focus-scene.is-moving .star { animation-play-state: running; }
.star-2 { animation-duration: 3.4s; animation-delay: -1.1s; }
.star-3 { animation-duration: 5.2s; animation-delay: -2.4s; }
.star-4 { animation-duration: 4.1s; animation-delay: -0.7s; }
.star-5 { animation-duration: 3.8s; animation-delay: -2.9s; }
.star-6 { animation-duration: 4.9s; animation-delay: -1.6s; }
.star-7 { animation-duration: 3.6s; animation-delay: -0.4s; }
.star-8 { animation-duration: 5.4s; animation-delay: -2.1s; }
.star-9 { animation-duration: 4.3s; animation-delay: -1.8s; }

@keyframes star-twinkle {
    0% { opacity: 0.25; }
    100% { opacity: 0.95; }
}

/* Soft drifting clouds */
.cloud {
    animation: cloud-drift 28s ease-in-out infinite alternate;
    animation-play-state: paused;
}

.cloud-2 {
    animation-duration: 34s;
    animation-delay: -9s;
}

.focus-scene.is-moving .cloud { animation-play-state: running; }

@keyframes cloud-drift {
    0% { transform: translateX(-18px); }
    100% { transform: translateX(34px); }
}

/* Valley mist drift */
.mist-band {
    animation: mist-glide 16s ease-in-out infinite alternate;
    animation-play-state: paused;
}

.focus-scene.is-moving .mist-band { animation-play-state: running; }

@keyframes mist-glide {
    0% { transform: translateX(-28px); opacity: 0.55; }
    100% { transform: translateX(28px); opacity: 0.92; }
}

/* Handcrafted trees & foreground grass tufts swaying visibly in natural gusts */
.tree,
.tuft {
    transform-box: fill-box;
    transform-origin: bottom center;
}

.focus-scene.is-animated .tree {
    animation: tree-gust 4.6s cubic-bezier(0.45, 0.05, 0.55, 0.95) infinite alternate;
    animation-play-state: paused;
}

.focus-scene.is-animated .tree-1 { animation-duration: 4.2s; animation-delay: -0.4s; }
.focus-scene.is-animated .tree-2 { animation-duration: 5.1s; animation-delay: -1.8s; }
.focus-scene.is-animated .tree-3 { animation-duration: 4.5s; animation-delay: -1.1s; }
.focus-scene.is-animated .tree-4 { animation-duration: 5.3s; animation-delay: -2.6s; }
.focus-scene.is-animated .tree-5 { animation-duration: 4.0s; animation-delay: -1.5s; }
.focus-scene.is-animated .tree-6 { animation-duration: 4.9s; animation-delay: -0.8s; }

.focus-scene.is-animated .tuft {
    animation: tuft-sway 3.2s ease-in-out infinite alternate;
    animation-play-state: paused;
}

.focus-scene.is-animated .tuft-2 { animation-duration: 3.7s; animation-delay: -1.2s; }
.focus-scene.is-animated .tuft-3 { animation-duration: 3.0s; animation-delay: -0.6s; }

.focus-scene.is-moving .tree,
.focus-scene.is-moving .tuft {
    animation-play-state: running;
}

.focus-scene.is-break.is-animated .tree { animation-duration: 7.4s; }
.focus-scene.is-break.is-animated .tuft { animation-duration: 5.4s; }

@keyframes tree-gust {
    0% { transform: skewX(-3.2deg) rotate(-1.6deg); }
    45% { transform: skewX(2.4deg) rotate(1.3deg); }
    100% { transform: skewX(4.8deg) rotate(2.6deg); }
}

@keyframes tuft-sway {
    0% { transform: skewX(-6deg); }
    100% { transform: skewX(8deg); }
}

/* Visible curling wind ribbons */
.wind-ribbon {
    stroke-dasharray: 150 620;
    stroke-dashoffset: 770;
    opacity: 0;
}

.focus-scene.is-animated .wind-ribbon {
    animation: wind-sweep 6.4s linear infinite;
    animation-play-state: paused;
}

.focus-scene.is-animated .wind-1 { animation-duration: 5.8s; animation-delay: -0.9s; }
.focus-scene.is-animated .wind-2 { animation-duration: 7.1s; animation-delay: -3.2s; }
.focus-scene.is-animated .wind-3 { animation-duration: 8.2s; animation-delay: -1.9s; }
.focus-scene.is-animated .wind-4 { animation-duration: 6.4s; animation-delay: -4.1s; }

.focus-scene.is-moving .wind-ribbon { animation-play-state: running; }
.focus-scene.is-break.is-animated .wind-ribbon { animation-duration: 10.5s; }

@keyframes wind-sweep {
    0% { stroke-dashoffset: 770; opacity: 0; }
    14% { opacity: 0.95; }
    78% { opacity: 0.78; }
    100% { stroke-dashoffset: -180; opacity: 0; }
}

/* Tumbling leaves (Light) & warm floating fireflies (Dark) */
.mote {
    opacity: 0;
    transform-box: fill-box;
    transform-origin: center;
}

.focus-scene.is-animated .mote {
    animation: mote-flight 8.4s ease-in-out infinite;
    animation-play-state: paused;
}

.focus-scene.is-animated .mote-1 { animation-duration: 7.4s; animation-delay: -0.4s; }
.focus-scene.is-animated .mote-2 { animation-duration: 9.2s; animation-delay: -2.6s; }
.focus-scene.is-animated .mote-3 { animation-duration: 7.8s; animation-delay: -4.8s; }
.focus-scene.is-animated .mote-4 { animation-duration: 9.8s; animation-delay: -1.5s; }
.focus-scene.is-animated .mote-5 { animation-duration: 8.2s; animation-delay: -5.9s; }
.focus-scene.is-animated .mote-6 { animation-duration: 9.0s; animation-delay: -3.5s; }
.focus-scene.is-animated .mote-7 { animation-duration: 8.6s; animation-delay: -6.4s; }
.focus-scene.is-animated .mote-8 { animation-duration: 7.9s; animation-delay: -2.1s; }

.focus-scene.is-moving .mote { animation-play-state: running; }

@keyframes mote-flight {
    0% { transform: translate(-34px, -16px) rotate(-18deg) scale(0.85); opacity: 0; }
    15% { opacity: 0.92; }
    50% { transform: translate(68px, 16px) rotate(24deg) scale(1.06); opacity: 0.86; }
    84% { opacity: 0.74; }
    100% { transform: translate(168px, 34px) rotate(60deg) scale(0.8); opacity: 0; }
}

/* Distant gliding birds */
.birds-flock {
    opacity: 0;
    animation: birds-glide 18s linear infinite;
    animation-play-state: paused;
}

.focus-scene.is-moving .birds-flock { animation-play-state: running; }

@keyframes birds-glide {
    0% { transform: translate(-80px, 10px); opacity: 0; }
    12% { opacity: 0.55; }
    50% { transform: translate(160px, -12px); opacity: 0.48; }
    85% { opacity: 0.35; }
    100% { transform: translate(420px, 4px); opacity: 0; }
}

/* Walk scene: illuminated trail, smooth progress stride, fluttering scarf, cottage chimney smoke */
.trail-progress {
    transition: stroke-dashoffset 950ms linear;
}

.walker-track {
    transition: transform 950ms linear;
}

.focus-scene.is-stopwatch.is-animated .walker-track {
    transition: none;
    animation: stopwatch-stroll 26s linear infinite;
    animation-play-state: paused;
}

.focus-scene.is-stopwatch.is-moving .walker-track { animation-play-state: running; }

@keyframes stopwatch-stroll {
    0% { transform: translate(118px, 186px); }
    50% { transform: translate(410px, 170px); }
    100% { transform: translate(678px, 180px); }
}

.walker-body {
    transform-box: fill-box;
    transform-origin: bottom center;
}

.focus-scene.is-moving:not(.is-break) .walker-body {
    animation: walker-bob 0.68s ease-in-out infinite;
}

.walker-leg {
    transform-box: fill-box;
    transform-origin: top center;
}

.focus-scene.is-moving:not(.is-break) .leg-front {
    animation: leg-swing-a 0.68s ease-in-out infinite;
}

.focus-scene.is-moving:not(.is-break) .leg-back {
    animation: leg-swing-b 0.68s ease-in-out infinite;
}

.walker-scarf {
    transform-box: fill-box;
    transform-origin: right center;
}

.focus-scene.is-moving:not(.is-break) .walker-scarf {
    animation: scarf-flutter 0.9s ease-in-out infinite alternate;
}

@keyframes walker-bob {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-2.8px); }
}

@keyframes leg-swing-a {
    0%, 100% { transform: rotate(-22deg); }
    50% { transform: rotate(24deg); }
}

@keyframes leg-swing-b {
    0%, 100% { transform: rotate(22deg); }
    50% { transform: rotate(-22deg); }
}

@keyframes scarf-flutter {
    0% { transform: rotate(-6deg) scaleX(0.95); }
    100% { transform: rotate(10deg) scaleX(1.08); }
}

/* Cottage chimney smoke puffs */
.chimney-puff {
    opacity: 0;
    animation: chimney-rise 4.2s ease-out infinite;
    animation-play-state: paused;
}

.puff-2 { animation-delay: -1.4s; }
.puff-3 { animation-delay: -2.8s; }

.focus-scene.is-moving .chimney-puff { animation-play-state: running; }

@keyframes chimney-rise {
    0% { transform: translate(0, 4px) scale(0.5); opacity: 0; }
    25% { opacity: 0.65; }
    100% { transform: translate(18px, -24px) scale(1.45); opacity: 0; }
}

/* Break warm mug steam */
.steam-wisp {
    opacity: 0;
    animation: steam-rise 2.4s ease-in-out infinite;
    animation-play-state: paused;
}

.steam-2 { animation-delay: -1.1s; }
.focus-scene.is-moving.is-break .steam-wisp { animation-play-state: running; }

@keyframes steam-rise {
    0% { transform: translateY(2px); opacity: 0; }
    40% { opacity: 0.88; }
    100% { transform: translateY(-10px); opacity: 0; }
}

/* Cottage warm light & hand lantern pulse */
.cottage-aura {
    opacity: 0.42;
    transform-box: fill-box;
    transform-origin: center;
    transition: opacity 500ms ease, transform 500ms ease;
}

.focus-scene.is-moving .cottage-aura { opacity: 0.68; }
.focus-scene.is-completed .cottage-aura { opacity: 1; transform: scale(1.38); }

.hand-lantern-glow {
    opacity: 0.48;
}

.focus-scene.is-moving .hand-lantern-glow {
    animation: lantern-pulse 2s ease-in-out infinite;
}

@keyframes lantern-pulse {
    0%, 100% { opacity: 0.46; }
    50% { opacity: 0.96; }
}

/* Completion celebratory sparks */
.spark {
    animation: spark-rise 1.6s ease-out infinite;
}

.spark-2 { animation-delay: 0.3s; }
.spark-3 { animation-delay: 0.6s; }
.spark-4 { animation-delay: 0.15s; }
.spark-5 { animation-delay: 0.45s; }

@keyframes spark-rise {
    0% { transform: translateY(0) scale(0.8); opacity: 0; }
    25% { opacity: 0.95; }
    100% { transform: translateY(-42px) scale(0.3); opacity: 0; }
}
</style>
