<script setup>
import { computed, onBeforeUnmount, onMounted, shallowRef, useTemplateRef, watch } from 'vue';
import { useTheme } from '@/composables/useTheme';
import { createClayRenderer } from '@/lib/clayRenderer';

const props = defineProps({
    scene: { type: String, required: true },
    running: Boolean,
    isBreak: Boolean,
    completed: Boolean,
});

const canvas = useTemplateRef('companion');
const { isDark, reducedMotion } = useTheme();
const prefersStill = window.matchMedia('(prefers-reduced-motion: reduce)');
const systemStill = shallowRef(prefersStill.matches);
const still = computed(() => reducedMotion.value || systemStill.value || props.scene === 'still');
const resolution = window.innerWidth < 600 ? 26 : 40;
const unavailable = shallowRef(false);
let renderer;
let observer;
let visible = false;
let frame;
let lastPaint = 0;
let elapsed = 0;
let stridePhase = 0;
let greetingStart = -2;
let lookTarget = 0;
let look = 0;

function followPointer(event) {
    if (event.pointerType !== 'mouse' || still.value) return;
    const bounds = canvas.value.getBoundingClientRect();
    lookTarget = (event.clientX - bounds.left) / bounds.width - .5;
}

function greet() {
    greetingStart = elapsed;
}

function updateMotion() {
    systemStill.value = prefersStill.matches;
}

function drawFootbridge(shape, pace) {
    // The boards move one stride per cycle. Both shoes land at y = -86.
    shape(0x683b32, 0, -106, 0, 207, 12, 54, 0, 0, 0, 10);
    const offset = (pace * 108 / Math.PI) % 72;
    for (let i = -8; i <= 6; i++) {
        const x = i * 36 + offset;
        const left = Math.max(-207, x - 17);
        const right = Math.min(207, x + 17);
        const width = (right - left) / 2;
        if (width > 0) {
            shape(i % 2 ? 0xde9053 : 0xf1ac64, left + width, -93, 0, width, 7, 59, 0, 0, 0, Math.min(3, width));
        }
    }
    for (const side of [-1, 1]) {
        const x = side * 171;
        shape(0x844733, x, -85, -36, 12, 57, 13, 0, 0, 0, 6);
        shape(0xd48746, x, -30, -36, 16, 6, 16, 0, 0, 0, 3);
        shape(0xffdb83, x, -13, -36, 11, 14, 11, 0, 0, 0, 5);
        shape(0x654039, x, 1, -36, 16, 6, 16, 0, 0, 0, 5);
        shape(0xe6ac61, x, 8, -36, 5, 5, 5);
        shape(0xe0ad73, side * 124, -55, -43, 50, 3, 3, side * .26);
        shape(0xe0ad73, side * 40, -71, -43, 43, 3, 3, side * .08);
    }
    shape(0x985134, 0, -86, 8, 65, 2, 36);
}

function drawStride(shape, side, pace, lift) {
    const step = side * Math.cos(pace);
    const rise = Math.max(0, side * Math.sin(pace));
    const ankle = side * 14 + step * 27;
    const sole = -86 + rise * 17;
    const depth = side * 19;
    shape(0x205648, side * 13 + step * 12, (sole - 41 + lift) / 2, depth, 12, 21, 12, step * .58);
    shape(0x653d31, ankle - 5, sole + 4, depth, 21, 5, 16, 0, 0, 0, 4);
    shape(0xffbc65, ankle - 5, sole + 12, depth, 20, 10, 16, 0, 0, 0, 9);
    shape(0xfff7df, ankle, sole + 21, depth, 15, 5, 15);

    const arm = -step * 1.08;
    const shoulder = side * 26;
    const reach = 32 * Math.sin(arm);
    const drop = 32 * Math.cos(arm);
    shape(0x20644f, shoulder + reach / 2, -33 + lift - drop / 2, side * 42, 13, 22, 14, arm);
    shape(0xfff7df, shoulder + reach, -33 + lift - drop, side * 45, 14, 14, 14);
}

function drawPinwheel(shape, time) {
    const angle = time * 2.8 + .7 * Math.sin(time * 2);
    shape(0xd49755, -149, -44, -20, 3, 45, 3);
    for (let i = 0; i < 4; i++) {
        const turn = angle + i * Math.PI / 2;
        shape(i % 2 ? 0xffb151 : 0xfff2c4, -149 + 14 * Math.cos(turn), 14 * Math.sin(turn), -15,
            16, 8, 3, turn + .42, 0, .4);
    }
    shape(0xf47445, -149, 0, -8, 6, 6, 6);
}

function draw(time) {
    const { shape } = renderer;
    const { sin, cos, abs } = Math;
    const greeting = time - greetingStart;
    const waving = greeting >= 0 && greeting < 1.65;
    const celebrating = props.completed || waving;
    const hike = props.scene === 'walk';
    const resting = props.isBreak && !hike && !celebrating;
    const walking = hike && !celebrating;
    const reading = props.running && !walking && !resting && !celebrating;
    const pace = still.value ? .45 : stridePhase;
    const sway = sin(time * 1.8);
    const hop = 12 * sin(Math.PI * Math.min(1, greeting * 2));
    const jump = waving ? hop : props.completed ? 9 * abs(sin(time * 3)) : 0;
    const lift = walking ? 13 + 6 * sin(pace) ** 2 : jump;
    const turn = walking ? -.86 + .09 * cos(pace) + look * .46 : -.12 + .17 * sin(time * 1.25) + look;
    // Keep facial features on the visor when the flat renderer projects the head.
    const yaw = renderer.flat ? turn * .42 : turn;
    const nod = resting ? -.08 + .06 * sway : reading ? .20 + .055 * sway : .06 * cos(time * 2);
    const headY = 24 + lift + (walking ? 1 : 4) * sway;
    const cream = 0xfff7df;
    const pine = 0x20644f;
    const mint = 0x81d8a3;
    const ink = 0x102f31;
    renderer.clear();

    if (hike) {
        drawFootbridge(shape, walking ? pace : 0);
        shape(0x9b472b, 54, -53 + lift, -29, 29, 32, 24, -.1, -.45, 0, 15);
        shape(0xe7813c, 62, -51 + lift, -24, 27, 31, 22, -.1, -.45, 0, 14);
        shape(0xffbb57, 66, -57 + lift, -2, 20, 15, 7, -.1, 0, 0, 6);
        shape(cream, 65, -52 + lift, 6, 5, 5, 3);
        shape(pine, 74, -24 + lift, -12, 33, 11, 12, -.11, -.36);
        shape(0xff9960, 92, -36 + lift, -30, 46, 9, 7, .17 * sin(time * 4));
    } else {
        shape(isDark.value ? 0x276451 : 0x64af86, 0, -114, 0, 183, 26, 115);
        shape(isDark.value ? 0x529671 : 0x9dd79b, 0, -104, 0, 181, 19, 115);
        shape(isDark.value ? 0x367658 : 0x70b987, 0, -86, 8, 68 - jump, 3, 45);
        if (props.scene === 'breeze') drawPinwheel(shape, time);
        for (const side of [-1, 1]) {
            const rock = side * 143;
            shape(pine, rock, -75, -23, 21, 36, 20, side * -.38 + sway * .09);
            shape(0x63c28c, rock - side * 20, -77, -16, 15, 24, 13, side * .42 + sway * .12);
            shape(0xb4db73, rock + side * 16, -88, -5, 11, 22, 10, side * -.9 + sway * .14);
            const starY = (side < 0 ? 58 : 87) + 9 * sin(time * 2 + side);
            const starX = side * (145 + 10 * cos(time + side));
            const sparkle = (celebrating ? 1.4 : 1) + .2 * sin(time * 3 + side);
            shape(0xffcf66, starX, starY, -40, 3 * sparkle, 12 * sparkle, 3, sway * .27);
            shape(0xffcf66, starX, starY, -40, 10 * sparkle, 3 * sparkle, 3, sway * .27);
            shape(0x8cd5ac, side * 180, 21 + 12 * sin(time + side), -20, 4, 4, 4);
            shape(0xffcc66, rock - side * 9, -88, 21, 7, 7, 7);
            shape(cream, rock + side * 3, -93, 26, 4, 4, 4);
        }
    }

    if (walking) drawStride(shape, -1, pace, lift);
    shape(pine, 0, -46 + lift, 0, 45, 36, 39);
    shape(mint, 0, -46 + lift, 6, 43, 33, 39);
    if (walking) {
        drawStride(shape, 1, pace, lift);
        shape(0xfe8842, 0, -31 + lift, 18, 47, 8, 40, -.08);
    } else {
        for (const side of [-1, 1]) {
            shape(cream, side * 26, -73 + jump, 17, 19, 14, 23);
            if (celebrating) {
                const wave = waving && side > 0 ? sin(greeting * 14) : .4 * sway;
                shape(pine, side * 62, -40 + lift, 24, 34, 14, 14, side * (.53 + .25 * wave));
                shape(cream, side * (89 - wave * 6), -23 + lift + wave * 12, 29, 14, 15, 15);
            } else {
                shape(pine, side * (resting ? 41 : 48), -47, 19, 15, 23, 16, side * (resting ? -.62 : .29));
            }
        }
    }

    // Rotate each facial feature around the same pivot as the head.
    function head(color, dx, dy, dz, w, h, depth, roll = 0, round = 0) {
        const z = dz * cos(nod) + dy * sin(nod);
        shape(color, dx * cos(yaw) + z * sin(yaw), headY + dy * cos(nod) - dz * sin(nod),
            z * cos(yaw) - dx * sin(yaw), w, h, depth, roll, yaw, nod, round);
    }

    head(pine, 0, 6, -4, 88, 72, 48, 0, 47);
    head(cream, 0, 0, 0, 84, 68, 61, 0, 53);
    head(0x295447, 0, -2, 43, 71, 49, 29, 0, 28);
    head(ink, 0, -3, 48, 69, 46, 27, 0, 26);
    const glance = reading ? 4 * sin(time * 3) : 0;
    const blink = resting ? 0 : Math.min(1, abs(sin(time * .87 + 1.25)) * 13);
    for (const side of [-1, 1]) {
        head(0x174638, side * 84, -3, 0, 13, 33, 32, 0, 12);
        head(0x61bd91, side * 94, -3, 0, 13, 29, 28, 0, 12);
        head(0xa5e4b7, side * 104, -3, 0, 6, 18, 18);
        if (celebrating) {
            for (let i = -3; i <= 3; i++) {
                head(0xb0ffcf, side * 27 + i * 2.6, 3 - i * i * .55, 75, 3.2, 3.2, 2);
            }
        } else {
            head(0xb0ffcf, side * 27 + glance, reading ? -5 : -2, 75, 9 - blink * 3, 2 + blink * 10, 3);
        }
        head(0xffaa90, side * 41, -17, 75, 8, 3.5, 2);
    }
    for (let i = -3; i <= 3; i++) {
        head(0xb0ffcf, i * 2.3, -17 + i * i * .45, 75, 2.1, 2.1, 1.8);
    }
    head(0x419263, 0, 87, 0, 4, 16, 4, -.1 * sway);
    head(0x78d77d, -17, 102, 0, 24, 11, 9, -.54 + .15 * sway);
    head(0xa6df70, 18, 108, 0, 26, 12, 9, .72 + .17 * sway);

    if (waving) {
        const y = 30 + 72 * greeting;
        const size = 1 - Math.pow(greeting / 1.65, 3);
        for (const side of [-1, 1]) {
            shape(0xff8878, 126 + side * 6 * size, y, 50, 9 * size, 15 * size, 8 * size, -side * .64);
        }
    } else if (resting) {
        const cupY = -59 + 4 * sway;
        shape(cream, 0, cupY - 17, 61, 29, 4, 23);
        shape(0xffb563, 0, cupY, 62, 23, 18, 18, 0, 0, 0, 10);
        shape(cream, 0, cupY + 15, 62, 23, 4, 19);
        shape(0x864729, 0, cupY + 17, 62, 19, 2, 16);
        shape(cream, 0, cupY, 81, 6, 6, 2);
        for (const side of [-1, 1]) {
            shape(cream, side * 27, cupY, 54, 14, 13, 16);
        }
    } else if (!walking && !celebrating) {
        const bookY = -59 + 2 * sway;
        const pageTurn = Math.max(0, (time % 4) - 2.8) * Math.PI / 1.2;
        if (pageTurn > 0) {
            shape(cream, 26 * cos(pageTurn), bookY + 8 + 17 * sin(pageTurn), 60, 26, 18, 1, .24 * cos(pageTurn), pageTurn, -.18, 1);
        }
        const opening = .27 + .05 * sin(time * 2.4);
        for (const side of [-1, 1]) {
            shape(cream, side * 29, bookY + 4, 65, 29, 20, 4, side * opening, side * .22, -.18, 3);
            shape(0xd77844, side * 29, bookY, 70, 30, 19, 3, side * opening, side * .22, -.18, 2);
            shape(0xf9a761, side * 29, bookY + 1, 72, 28, 18, 2, side * opening, side * .22, -.18, 2);
            shape(cream, side * 54, bookY - 2, 71, 12, 14, 11, -side * .45);
        }
        shape(0xca6b37, 0, bookY - 6, 79, 4, 20, 4);
        shape(0xffedb0, 25, bookY + 4, 78, 12, 2, 2, opening);
        shape(0xffedb0, 25, bookY - 2, 78, 7, 1.5, 2, opening);
    }
}

function animate(now) {
    if (now - lastPaint >= 1000 / 30) {
        const delta = Math.min(now - lastPaint, 80) / 1000;
        elapsed += delta;
        stridePhase += delta * (props.isBreak ? 2.9 : props.running ? 5.7 : 4.3);
        lastPaint = now;
        look += (lookTarget - look) * .16;
        draw(elapsed);
    }
    frame = requestAnimationFrame(animate);
}

function refresh() {
    cancelAnimationFrame(frame);
    if (!visible || !renderer || document.hidden) return;
    if (still.value) {
        look = lookTarget = 0;
        draw(0);
    } else {
        frame = requestAnimationFrame(animate);
    }
}

function suspend() {
    cancelAnimationFrame(frame);
    renderer = null;
}

function initialize() {
    renderer = createClayRenderer(canvas.value);
    unavailable.value = !renderer;
    refresh();
}

watch([isDark, still, () => props.scene, () => props.running, () => props.isBreak, () => props.completed], () => {
    greetingStart = -2;
    refresh();
});

onMounted(() => {
    initialize();
    observer = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        refresh();
    });
    observer.observe(canvas.value);
    prefersStill.addEventListener('change', updateMotion);
    document.addEventListener('visibilitychange', refresh);
});

onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    observer.disconnect();
    prefersStill.removeEventListener('change', updateMotion);
    document.removeEventListener('visibilitychange', refresh);
    renderer?.dispose?.();
});
</script>

<template>
    <button
        v-show="!unavailable"
        type="button"
        class="companion relative rounded-full"
        :disabled="still"
        :aria-label="still ? 'Study companion' : 'Say hello to your study companion'"
        :title="still ? undefined : 'Say hello'"
        @pointermove="followPointer"
        @pointerleave="lookTarget = 0"
        @click="greet"
    >
        <canvas
            ref="companion"
            :width="resolution * 22"
            :height="resolution * 17"
            aria-hidden="true"
            @webglcontextlost.prevent="suspend"
            @webglcontextrestored="initialize"
        />
    </button>
</template>

<style scoped>
.companion {
    grid-area: character;
    width: min(100%, 72cqw, 19rem);
    aspect-ratio: 22 / 17;
}

canvas {
    display: block;
    width: 100%;
    height: 100%;
}

@container (width >= 33rem) {
    .companion {
        width: min(100%, 28rem);
    }
}

@media (height < 44rem) and (width < 64rem) {
    .companion {
        max-width: 34svh;
    }

    @container (width >= 33rem) {
        .companion {
            max-width: 62svh;
        }
    }
}
</style>
