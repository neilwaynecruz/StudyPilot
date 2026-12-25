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

// Quadratic Bezier point helper so the celestial arc and walking companion hug their paths cleanly
function quadPoint(t, p0, p1, p2) {
    const u = 1 - t;
    return {
        x: u * u * p0.x + 2 * u * t * p1.x + t * t * p2.x,
        y: u * u * p0.y + 2 * u * t * p1.y + t * t * p2.y,
    };
}

const skyOrb = computed(() => {
    const t = props.scene === 'still' ? 0.86 : clampedProgress.value;
    return quadPoint(t, { x: 76, y: 112 }, { x: 400, y: 22 }, { x: 724, y: 112 });
});

const walkerPoint = computed(() => {
    const t = clampedProgress.value;
    return quadPoint(t, { x: 112, y: 162 }, { x: 400, y: 136 }, { x: 684, y: 158 });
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

    <!-- Focus mode interactive botanical stage (Breeze | Walk | Still), width-fitted so nothing clips -->
    <div v-else :class="focusClasses" aria-hidden="true" class="pointer-events-none select-none absolute inset-0 overflow-hidden">
        <!-- Upper sky layer: progress celestial arc, wind ribbons, drifting leaves/fireflies -->
        <svg
            viewBox="0 0 800 220"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            preserveAspectRatio="xMidYMin meet"
            class="absolute inset-x-0 top-0 w-full h-auto"
        >
            <path
                v-if="scene !== 'still'"
                d="M76 112 Q400 22 724 112"
                stroke="var(--botanical-hill-2)"
                stroke-opacity="0.16"
                stroke-width="1.25"
                stroke-dasharray="4 7"
            />

            <g
                class="sky-orb"
                :style="{ transform: `translate(${skyOrb.x.toFixed(1)}px, ${skyOrb.y.toFixed(1)}px)` }"
            >
                <circle r="26" fill="var(--botanical-sun)" class="orb-halo" />
                <circle r="11" fill="var(--accent-gold)" opacity="0.24" />
                <circle r="6" fill="var(--accent-apricot)" opacity="0.30" />
            </g>

            <g v-if="scene !== 'still'" class="wind-layer" :opacity="scene === 'breeze' ? 0.56 : 0.28">
                <path
                    class="wind-ribbon wind-1"
                    d="M-40 82 C95 66, 175 98, 305 78 C415 62, 480 86, 610 72"
                    stroke="var(--botanical-hill-2)"
                    stroke-width="1.65"
                    stroke-linecap="round"
                />
                <path
                    class="wind-ribbon wind-2"
                    d="M150 144 C270 130, 365 156, 495 138 C615 122, 705 146, 845 132"
                    stroke="var(--botanical-tree-1)"
                    stroke-width="1.4"
                    stroke-linecap="round"
                />
                <path
                    class="wind-ribbon wind-3"
                    d="M-20 192 C115 180, 225 200, 365 186 C495 172, 625 196, 825 180"
                    stroke="var(--botanical-hill-2)"
                    stroke-width="1.25"
                    stroke-linecap="round"
                />
            </g>

            <g v-if="scene === 'breeze'" class="leaves-layer">
                <ellipse class="leaf leaf-1" cx="72" cy="112" rx="4.5" ry="2.2" />
                <ellipse class="leaf leaf-2" cx="210" cy="76" rx="3.8" ry="1.9" />
                <ellipse class="leaf leaf-3" cx="348" cy="158" rx="4.2" ry="2" />
                <ellipse class="leaf leaf-4" cx="510" cy="96" rx="3.6" ry="1.8" />
                <ellipse class="leaf leaf-5" cx="642" cy="152" rx="4.4" ry="2.1" />
                <ellipse class="leaf leaf-6" cx="152" cy="184" rx="3.5" ry="1.7" />
            </g>
        </svg>

        <!-- Bottom horizon layer: hills, swaying pines, walking trail, companion, glowing lantern -->
        <svg
            viewBox="0 0 800 185"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            preserveAspectRatio="xMidYMax meet"
            class="absolute inset-x-0 bottom-0 w-full h-auto"
        >
            <!-- Distant soft hill -->
            <path
                d="M0 148C160 114 290 138 450 118C600 100 700 126 800 112V185H0V148Z"
                fill="var(--botanical-hill-1)"
                opacity="0.54"
            />

            <!-- Swaying botanical pine grove framing both edges -->
            <g fill="var(--botanical-tree-2)" opacity="0.80">
                <path class="pine pine-1" d="M42 86L64 176H20L42 86Z" />
                <path class="pine pine-2" d="M88 108L106 176H70L88 108Z" fill="var(--botanical-tree-1)" />
                <path class="pine pine-3" d="M144 98L164 176H124L144 98Z" />
                <path class="pine pine-4" d="M648 102L668 176H628L648 102Z" fill="var(--botanical-tree-1)" />
                <path class="pine pine-5" d="M708 82L732 176H684L708 82Z" />
                <path class="pine pine-6" d="M762 106L782 176H742L762 106Z" fill="var(--botanical-tree-1)" />
            </g>

            <!-- Foreground meadow hill -->
            <path
                d="M0 164C180 144 360 166 560 152C680 144 745 156 800 150V185H0V164Z"
                fill="var(--botanical-tree-1)"
                opacity="0.42"
            />

            <!-- WALK SCENE: curved trail, glowing destination lantern, and study companion -->
            <g v-if="scene === 'walk'" class="walk-layer">
                <path
                    d="M112 162 Q400 136 684 158"
                    stroke="var(--bg-surface)"
                    stroke-opacity="0.72"
                    stroke-width="2.2"
                    stroke-dasharray="4 6"
                    stroke-linecap="round"
                />

                <!-- Destination study lantern post -->
                <g transform="translate(706, 158)" class="destination-lantern">
                    <circle cx="0" cy="-22" r="20" fill="var(--accent-gold)" class="lantern-glow" />
                    <rect x="-1.6" y="-22" width="3.2" height="24" rx="1.6" class="walker-ink" />
                    <path d="M-8.5 -22 L0 -28.5 L8.5 -22 Z" class="walker-ink" />
                    <rect x="-4.2" y="-22" width="8.4" height="8.4" rx="2" fill="var(--accent-gold)" />
                    <circle cx="0" cy="-17.8" r="2.2" fill="var(--accent-apricot)" />
                </g>

                <!-- Walking student companion -->
                <g
                    class="walker-track"
                    :style="!isStopwatch ? { transform: `translate(${walkerPoint.x.toFixed(1)}px, ${walkerPoint.y.toFixed(1)}px)` } : undefined"
                >
                    <g class="walker-body">
                        <ellipse cx="0" cy="2" rx="8.5" ry="2.2" fill="var(--botanical-tree-2)" opacity="0.32" />

                        <!-- Break resting posture -->
                        <g v-if="isBreak" class="walker-resting">
                            <rect x="-8.5" y="-14" width="6" height="9" rx="2.5" fill="var(--accent-apricot)" />
                            <path d="M-3 -15 C1 -15 3.5 -12 3.5 -7 L3.5 -1 L-4 -1 L-4 -12 Z" class="walker-ink" />
                            <path d="M2 -3 L9.5 -1" class="walker-stroke" stroke-width="2.6" stroke-linecap="round" />
                            <circle cx="0" cy="-20.5" r="4.4" class="walker-ink" />
                            <path class="steam-wisp" d="M11.5 -8 Q13.5 -12 11.5 -16" stroke="var(--accent-gold)" stroke-width="1.4" stroke-linecap="round" opacity="0.88" />
                        </g>

                        <!-- Active / Idle walking posture -->
                        <g v-else class="walker-figure">
                            <line class="walker-leg leg-back walker-stroke" x1="-1" y1="-9" x2="-4.5" y2="1" stroke-width="2.6" stroke-linecap="round" />
                            <line class="walker-leg leg-front walker-stroke" x1="1" y1="-9" x2="5" y2="1" stroke-width="2.6" stroke-linecap="round" />
                            <rect x="-9" y="-20" width="5.8" height="9.8" rx="2.4" fill="var(--accent-apricot)" />
                            <rect x="-3.8" y="-20.5" width="7.4" height="12" rx="3.4" class="walker-ink" />
                            <circle cx="0.5" cy="-25.8" r="4.4" class="walker-ink" />
                            <line class="walker-arm walker-stroke" x1="2.2" y1="-16.5" x2="8" y2="-12" stroke-width="2" stroke-linecap="round" />
                            <circle cx="9.2" cy="-10.5" r="2.6" fill="var(--accent-gold)" class="hand-lantern" />
                        </g>
                    </g>
                </g>
            </g>

            <!-- Completion celebratory warm sparks -->
            <g v-if="completed && scene !== 'still'" class="celebration-sparks">
                <circle class="spark spark-1" cx="350" cy="128" r="3" fill="var(--accent-gold)" />
                <circle class="spark spark-2" cx="400" cy="120" r="3.5" fill="var(--accent-apricot)" />
                <circle class="spark spark-3" cx="450" cy="130" r="3" fill="var(--accent-gold)" />
                <circle class="spark spark-4" cx="706" cy="126" r="3.2" fill="var(--accent-gold)" />
            </g>
        </svg>
    </div>
</template>

<style scoped>
.walker-ink {
    fill: var(--botanical-tree-2);
}

.walker-stroke {
    stroke: var(--botanical-tree-2);
}

:global(.dark) .walker-ink {
    fill: var(--text-primary);
}

:global(.dark) .walker-stroke {
    stroke: var(--text-primary);
}

.sky-orb {
    transition: transform 900ms ease-out;
}

.orb-halo {
    transition: opacity 400ms ease, transform 600ms ease;
    transform-box: fill-box;
    transform-origin: center;
}

.focus-scene.is-completed .orb-halo {
    opacity: 1;
    transform: scale(1.28);
}

/* Pine tree swaying anchored to base */
.pine {
    transform-box: fill-box;
    transform-origin: bottom center;
}

.focus-scene.is-animated .pine {
    animation: pine-sway 6.2s ease-in-out infinite alternate;
    animation-play-state: paused;
}

.focus-scene.is-animated .pine-1 { animation-duration: 5.4s; animation-delay: -0.6s; }
.focus-scene.is-animated .pine-2 { animation-duration: 6.6s; animation-delay: -2.1s; }
.focus-scene.is-animated .pine-3 { animation-duration: 5.8s; animation-delay: -1.4s; }
.focus-scene.is-animated .pine-4 { animation-duration: 6.9s; animation-delay: -3.0s; }
.focus-scene.is-animated .pine-5 { animation-duration: 5.2s; animation-delay: -1.8s; }
.focus-scene.is-animated .pine-6 { animation-duration: 6.4s; animation-delay: -0.9s; }

.focus-scene.is-moving .pine {
    animation-play-state: running;
}

.focus-scene.is-break.is-animated .pine {
    animation-duration: 9.5s;
}

@keyframes pine-sway {
    0% { transform: skewX(-2.2deg) rotate(-1.1deg); }
    50% { transform: skewX(1.6deg) rotate(0.9deg); }
    100% { transform: skewX(3.2deg) rotate(1.8deg); }
}

/* Flowing wind ribbons */
.wind-ribbon {
    stroke-dasharray: 120 560;
    stroke-dashoffset: 680;
    opacity: 0;
}

.focus-scene.is-animated .wind-ribbon {
    animation: wind-flow 8.5s linear infinite;
    animation-play-state: paused;
}

.focus-scene.is-animated .wind-1 { animation-duration: 7.4s; animation-delay: -1.2s; }
.focus-scene.is-animated .wind-2 { animation-duration: 9.2s; animation-delay: -4.4s; }
.focus-scene.is-animated .wind-3 { animation-duration: 10.6s; animation-delay: -2.8s; }

.focus-scene.is-moving .wind-ribbon {
    animation-play-state: running;
}

.focus-scene.is-break.is-animated .wind-ribbon {
    animation-duration: 13s;
}

@keyframes wind-flow {
    0% { stroke-dashoffset: 680; opacity: 0; }
    16% { opacity: 0.9; }
    78% { opacity: 0.7; }
    100% { stroke-dashoffset: -160; opacity: 0; }
}

/* Floating botanical leaves (Light) & warm firefly motes (Dark) */
.leaf {
    fill: var(--botanical-hill-2);
    opacity: 0;
    transform-box: fill-box;
    transform-origin: center;
}

:global(.dark) .leaf {
    fill: var(--accent-gold);
}

.focus-scene.is-animated .leaf {
    animation: leaf-drift 10.5s ease-in-out infinite;
    animation-play-state: paused;
}

.focus-scene.is-animated .leaf-1 { animation-duration: 9.2s; animation-delay: -0.5s; }
.focus-scene.is-animated .leaf-2 { animation-duration: 11.4s; animation-delay: -3.2s; }
.focus-scene.is-animated .leaf-3 { animation-duration: 8.8s; animation-delay: -5.4s; }
.focus-scene.is-animated .leaf-4 { animation-duration: 12.2s; animation-delay: -1.9s; }
.focus-scene.is-animated .leaf-5 { animation-duration: 10.0s; animation-delay: -6.8s; }
.focus-scene.is-animated .leaf-6 { animation-duration: 11.8s; animation-delay: -4.1s; }

.focus-scene.is-moving .leaf {
    animation-play-state: running;
}

@keyframes leaf-drift {
    0% { transform: translate(-26px, -12px) rotate(-14deg); opacity: 0; }
    15% { opacity: 0.62; }
    50% { transform: translate(58px, 14px) rotate(18deg); opacity: 0.55; }
    85% { opacity: 0.48; }
    100% { transform: translate(136px, 28px) rotate(42deg); opacity: 0; }
}

/* Walk scene: smooth progress translation + stopwatch loop + walking gait */
.walker-track {
    transition: transform 950ms linear;
}

.focus-scene.is-stopwatch.is-animated .walker-track {
    transition: none;
    animation: stopwatch-stroll 28s linear infinite;
    animation-play-state: paused;
}

.focus-scene.is-stopwatch.is-moving .walker-track {
    animation-play-state: running;
}

@keyframes stopwatch-stroll {
    0% { transform: translate(112px, 162px); }
    50% { transform: translate(400px, 148px); }
    100% { transform: translate(684px, 158px); }
}

.walker-body {
    transform-box: fill-box;
    transform-origin: bottom center;
}

.focus-scene.is-moving:not(.is-break) .walker-body {
    animation: walker-bob 0.72s ease-in-out infinite;
}

.walker-leg {
    transform-box: fill-box;
    transform-origin: top center;
}

.focus-scene.is-moving:not(.is-break) .leg-front {
    animation: leg-swing-a 0.72s ease-in-out infinite;
}

.focus-scene.is-moving:not(.is-break) .leg-back {
    animation: leg-swing-b 0.72s ease-in-out infinite;
}

@keyframes walker-bob {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-2.4px); }
}

@keyframes leg-swing-a {
    0%, 100% { transform: rotate(-18deg); }
    50% { transform: rotate(22deg); }
}

@keyframes leg-swing-b {
    0%, 100% { transform: rotate(20deg); }
    50% { transform: rotate(-20deg); }
}

.steam-wisp {
    animation: steam-rise 2.4s ease-in-out infinite;
    animation-play-state: paused;
}

.focus-scene.is-moving.is-break .steam-wisp {
    animation-play-state: running;
}

@keyframes steam-rise {
    0% { transform: translateY(2px); opacity: 0; }
    40% { opacity: 0.85; }
    100% { transform: translateY(-8px); opacity: 0; }
}

.lantern-glow {
    opacity: 0.24;
    transition: opacity 500ms ease, transform 500ms ease;
    transform-box: fill-box;
    transform-origin: center;
}

.focus-scene.is-moving .lantern-glow {
    opacity: 0.42;
}

.focus-scene.is-completed .lantern-glow {
    opacity: 0.82;
    transform: scale(1.45);
}

.hand-lantern {
    opacity: 0.75;
}

.focus-scene.is-moving .hand-lantern {
    animation: lantern-pulse 2.2s ease-in-out infinite;
}

@keyframes lantern-pulse {
    0%, 100% { opacity: 0.55; }
    50% { opacity: 1; }
}

/* Completion celebratory rising sparkles */
.spark {
    animation: spark-rise 1.6s ease-out infinite;
}

.spark-2 { animation-delay: 0.3s; }
.spark-3 { animation-delay: 0.6s; }
.spark-4 { animation-delay: 0.15s; }

@keyframes spark-rise {
    0% { transform: translateY(0) scale(0.8); opacity: 0; }
    25% { opacity: 0.9; }
    100% { transform: translateY(-38px) scale(0.3); opacity: 0; }
}

/* Strictly honor system and in-app Reduce Motion preferences */
:global(.reduce-motion) .pine,
:global(.reduce-motion) .wind-ribbon,
:global(.reduce-motion) .leaf,
:global(.reduce-motion) .walker-track,
:global(.reduce-motion) .walker-body,
:global(.reduce-motion) .walker-leg,
:global(.reduce-motion) .steam-wisp,
:global(.reduce-motion) .hand-lantern,
:global(.reduce-motion) .spark {
    animation: none !important;
}

@media (prefers-reduced-motion: reduce) {
    .pine,
    .wind-ribbon,
    .leaf,
    .walker-track,
    .walker-body,
    .walker-leg,
    .steam-wisp,
    .hand-lantern,
    .spark {
        animation: none !important;
    }
}
</style>
