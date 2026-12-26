<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount } from 'vue';
import {
    Upload,
    RotateCcw,
    RotateCw,
    FlipHorizontal2,
    FlipVertical2,
    ZoomIn,
    ZoomOut,
    SlidersHorizontal,
    Sparkles,
    RefreshCw,
    Check,
} from 'lucide-vue-next';
import ModalDialog from './ModalDialog.vue';
import api, { extractErrorMessage } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';

const props = defineProps({
    open: { type: Boolean, default: false },
    currentAvatar: { type: String, default: null },
});

const emit = defineEmits(['close']);

const auth = useAuthStore();
const app = useAppStore();

const STAGE_SIZE = 248;
const EXPORT_SIZE = 256;
const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;

const PRESETS = [
    {
        id: 'original',
        label: 'Original',
        css: 'none',
        params: { brightness: 1, contrast: 1, saturation: 1, warmth: 0, grayscale: 0, tint: [0, 0, 0] },
    },
    {
        id: 'botanical',
        label: 'Botanical',
        css: 'contrast(1.08) saturate(0.9) brightness(1.04) hue-rotate(-8deg)',
        params: { brightness: 1.04, contrast: 1.08, saturation: 0.9, warmth: -0.06, grayscale: 0, tint: [-6, 11, 2] },
    },
    {
        id: 'warm',
        label: 'Warm Ivory',
        css: 'sepia(0.26) saturate(1.12) brightness(1.05) contrast(1.04)',
        params: { brightness: 1.05, contrast: 1.04, saturation: 1.12, warmth: 0.42, grayscale: 0, tint: [10, 4, -8] },
    },
    {
        id: 'mono',
        label: 'Studio B&W',
        css: 'grayscale(1) contrast(1.22) brightness(1.04)',
        params: { brightness: 1.04, contrast: 1.22, saturation: 0, warmth: 0, grayscale: 1, tint: [0, 0, 0] },
    },
    {
        id: 'vivid',
        label: 'Crisp Vivid',
        css: 'contrast(1.18) saturate(1.48) brightness(1.03)',
        params: { brightness: 1.03, contrast: 1.18, saturation: 1.48, warmth: 0.08, grayscale: 0, tint: [0, 0, 0] },
    },
    {
        id: 'soft',
        label: 'Soft Film',
        css: 'contrast(0.86) brightness(1.08) saturate(0.82) sepia(0.16)',
        params: { brightness: 1.08, contrast: 0.86, saturation: 0.82, warmth: 0.24, grayscale: 0, tint: [9, 6, 3] },
    },
];

const fileInputRef = ref(null);
const canvasRef = ref(null);

const imageEl = ref(null);
const objectUrl = ref(null);
const dragOver = ref(false);
const activeTab = ref('filters');

// Transform & filter state
const zoom = ref(1);
const offsetX = ref(0);
const offsetY = ref(0);
const rotation = ref(0);
const flipH = ref(false);
const flipV = ref(false);
const presetId = ref('original');
const brightness = ref(100);
const contrast = ref(100);
const saturation = ref(100);
const warmth = ref(0);

// Pointer drag & rAF redraw state
const dragging = ref(false);
const dragStart = ref({ x: 0, y: 0, ox: 0, oy: 0 });
let rafId = null;

const saving = ref(false);
const error = ref('');

const hasCustomAdjustments = computed(() => (
    brightness.value !== 100
    || contrast.value !== 100
    || saturation.value !== 100
    || warmth.value !== 0
));

const activePreset = computed(() => PRESETS.find((p) => p.id === presetId.value) || PRESETS[0]);

function revokeObjectUrl() {
    if (objectUrl.value) {
        URL.revokeObjectURL(objectUrl.value);
        objectUrl.value = null;
    }
}

function resetAdjustments() {
    brightness.value = 100;
    contrast.value = 100;
    saturation.value = 100;
    warmth.value = 0;
    scheduleDraw();
}

function resetEdits() {
    zoom.value = 1;
    offsetX.value = 0;
    offsetY.value = 0;
    rotation.value = 0;
    flipH.value = false;
    flipV.value = false;
    presetId.value = 'original';
    brightness.value = 100;
    contrast.value = 100;
    saturation.value = 100;
    warmth.value = 0;
    nextTick(scheduleDraw);
}

function loadImageSrc(src, isObjectUrl = false) {
    error.value = '';
    const img = new Image();
    if (!src.startsWith('data:') && !src.startsWith('blob:')) {
        img.crossOrigin = 'anonymous';
    }
    img.onload = () => {
        if (!isObjectUrl) revokeObjectUrl();
        imageEl.value = img;
        resetEdits();
        nextTick(scheduleDraw);
    };
    img.onerror = () => {
        if (isObjectUrl) revokeObjectUrl();
        error.value = 'Could not read that image. Try a JPG, PNG, or WebP photo.';
    };
    img.src = src;
}

function handleFile(file) {
    if (!file) return;
    error.value = '';
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        error.value = 'Choose a JPG, PNG, or WebP image.';
        return;
    }
    if (file.size > MAX_UPLOAD_BYTES) {
        error.value = 'Image must be 8 MB or smaller.';
        return;
    }
    revokeObjectUrl();
    const url = URL.createObjectURL(file);
    objectUrl.value = url;
    loadImageSrc(url, true);
}

function onFileChange(event) {
    const file = event.target.files?.[0];
    if (file) handleFile(file);
    event.target.value = '';
}

function onDrop(event) {
    dragOver.value = false;
    const file = event.dataTransfer?.files?.[0];
    if (file) handleFile(file);
}

function clampOffsets(size) {
    const img = imageEl.value;
    if (!img) return;
    const rotated = Math.abs(rotation.value) % 180 === 90;
    const iw = rotated ? img.naturalHeight : img.naturalWidth;
    const ih = rotated ? img.naturalWidth : img.naturalHeight;
    const baseScale = Math.max(size / iw, size / ih);
    const drawnW = iw * baseScale * zoom.value;
    const drawnH = ih * baseScale * zoom.value;
    const maxX = Math.max(0, (drawnW - size) / 2);
    const maxY = Math.max(0, (drawnH - size) / 2);
    offsetX.value = Math.min(maxX, Math.max(-maxX, offsetX.value));
    offsetY.value = Math.min(maxY, Math.max(-maxY, offsetY.value));
}

function clampByte(v) {
    return v < 0 ? 0 : v > 255 ? 255 : v;
}

/**
 * Pixel-level color pipeline so presets and Brightness/Contrast/Saturation/Warmth sliders
 * work identically across every browser (including Safari/WebKit and headless canvases
 * where CanvasRenderingContext2D.filter is unsupported or ignored).
 */
function applyPixelFilters(ctx, pixelWidth, pixelHeight) {
    const p = activePreset.value.params;
    const brightFactor = p.brightness * (brightness.value / 100);
    const contrastFactor = p.contrast * (contrast.value / 100);
    const satFactor = p.grayscale >= 1 ? 0 : p.saturation * (saturation.value / 100);
    const warmShift = p.warmth + warmth.value / 100;
    const [tintR, tintG, tintB] = p.tint;

    const isIdentity = Math.abs(brightFactor - 1) < 0.001
        && Math.abs(contrastFactor - 1) < 0.001
        && Math.abs(satFactor - 1) < 0.001
        && Math.abs(warmShift) < 0.001
        && tintR === 0 && tintG === 0 && tintB === 0;

    if (isIdentity) return;

    const imgData = ctx.getImageData(0, 0, pixelWidth, pixelHeight);
    const data = imgData.data;

    const warmR = warmShift >= 0 ? 32 * warmShift : 22 * warmShift;
    const warmG = warmShift >= 0 ? 10 * warmShift : 4 * warmShift;
    const warmB = warmShift >= 0 ? -30 * warmShift : -32 * warmShift;

    for (let i = 0; i < data.length; i += 4) {
        let r = data[i] * brightFactor;
        let g = data[i + 1] * brightFactor;
        let b = data[i + 2] * brightFactor;

        // Contrast around mid-gray (128)
        if (contrastFactor !== 1) {
            r = (r - 128) * contrastFactor + 128;
            g = (g - 128) * contrastFactor + 128;
            b = (b - 128) * contrastFactor + 128;
        }

        // Saturation / grayscale via Rec.709 luminance
        if (satFactor !== 1) {
            const luma = 0.2126 * r + 0.7152 * g + 0.0722 * b;
            r = luma + (r - luma) * satFactor;
            g = luma + (g - luma) * satFactor;
            b = luma + (b - luma) * satFactor;
        }

        // Warmth (golden ↔ cool) + preset editorial tint
        r += warmR + tintR;
        g += warmG + tintG;
        b += warmB + tintB;

        data[i] = clampByte(r);
        data[i + 1] = clampByte(g);
        data[i + 2] = clampByte(b);
    }

    ctx.putImageData(imgData, 0, 0);
}

function renderToCanvas(canvas, size, withMask) {
    const img = imageEl.value;
    if (!canvas || !img) return;

    const dpr = withMask ? Math.min(window.devicePixelRatio || 1, 2) : 1;
    const px = Math.round(size * dpr);
    canvas.width = px;
    canvas.height = px;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    if (!ctx) return;

    ctx.save();
    ctx.scale(dpr, dpr);
    ctx.clearRect(0, 0, size, size);

    const scaleRatio = size / STAGE_SIZE;
    const rotated = Math.abs(rotation.value) % 180 === 90;
    const iw = rotated ? img.naturalHeight : img.naturalWidth;
    const ih = rotated ? img.naturalWidth : img.naturalHeight;
    const baseScale = Math.max(size / iw, size / ih);
    const drawScale = baseScale * zoom.value;

    ctx.translate(size / 2 + offsetX.value * scaleRatio, size / 2 + offsetY.value * scaleRatio);
    ctx.rotate((rotation.value * Math.PI) / 180);
    ctx.scale(flipH.value ? -1 : 1, flipV.value ? -1 : 1);
    ctx.drawImage(
        img,
        (-img.naturalWidth * drawScale) / 2,
        (-img.naturalHeight * drawScale) / 2,
        img.naturalWidth * drawScale,
        img.naturalHeight * drawScale,
    );
    ctx.restore();

    // Apply deterministic pixel filters before the preview crop mask
    applyPixelFilters(ctx, px, px);

    if (withMask) {
        ctx.save();
        ctx.scale(dpr, dpr);
        ctx.fillStyle = 'rgba(13, 21, 18, 0.48)';
        ctx.beginPath();
        ctx.rect(0, 0, size, size);
        ctx.arc(size / 2, size / 2, size / 2 - 4, 0, Math.PI * 2, true);
        ctx.fill();

        ctx.strokeStyle = 'rgba(255, 255, 255, 0.85)';
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.arc(size / 2, size / 2, size / 2 - 4, 0, Math.PI * 2);
        ctx.stroke();
        ctx.restore();
    }
}

function drawPreview() {
    if (!imageEl.value || !canvasRef.value) return;
    clampOffsets(STAGE_SIZE);
    renderToCanvas(canvasRef.value, STAGE_SIZE, true);
}

function scheduleDraw() {
    if (rafId !== null) return;
    rafId = requestAnimationFrame(() => {
        rafId = null;
        drawPreview();
    });
}

function onPointerDown(e) {
    if (!imageEl.value) return;
    dragging.value = true;
    dragStart.value = { x: e.clientX, y: e.clientY, ox: offsetX.value, oy: offsetY.value };
    e.currentTarget?.setPointerCapture?.(e.pointerId);
}

function onPointerMove(e) {
    if (!dragging.value) return;
    offsetX.value = dragStart.value.ox + (e.clientX - dragStart.value.x);
    offsetY.value = dragStart.value.oy + (e.clientY - dragStart.value.y);
    scheduleDraw();
}

function onPointerUp(e) {
    dragging.value = false;
    e.currentTarget?.releasePointerCapture?.(e.pointerId);
}

function onWheel(e) {
    if (!imageEl.value) return;
    const delta = e.deltaY < 0 ? 0.1 : -0.1;
    zoom.value = Number(Math.min(3, Math.max(1, zoom.value + delta)).toFixed(2));
}

function rotateBy(deg) {
    rotation.value = (rotation.value + deg + 360) % 360;
}

function adjustZoom(delta) {
    zoom.value = Number(Math.min(3, Math.max(1, zoom.value + delta)).toFixed(2));
}

function exportAvatarDataUri() {
    const out = document.createElement('canvas');
    renderToCanvas(out, EXPORT_SIZE, false);

    // Prefer compact WebP; fall back to JPEG when browser lacks WebP canvas encoding.
    let uri = out.toDataURL('image/webp', 0.86);
    if (!uri.startsWith('data:image/webp')) {
        uri = out.toDataURL('image/jpeg', 0.88);
    }
    if (uri.length > 275000) {
        uri = out.toDataURL('image/jpeg', 0.76);
    }
    if (uri.length > 275000) {
        uri = out.toDataURL('image/jpeg', 0.62);
    }
    return uri;
}

async function saveAvatar() {
    if (!imageEl.value || saving.value) return;
    saving.value = true;
    error.value = '';
    try {
        const avatarData = exportAvatarDataUri();
        const { data } = await api.put('/profile/avatar', { avatar_data: avatarData });
        auth.setUser(data.user);
        app.toast(data.message || 'Profile photo updated.');
        emit('close');
    } catch (e) {
        error.value = extractErrorMessage(e, 'Could not save profile photo.');
    } finally {
        saving.value = false;
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            error.value = '';
            activeTab.value = 'filters';
            if (props.currentAvatar) {
                loadImageSrc(props.currentAvatar, false);
            } else {
                imageEl.value = null;
                resetEdits();
            }
        } else {
            revokeObjectUrl();
        }
    },
    { immediate: true },
);

watch(canvasRef, (el) => {
    if (el && imageEl.value) {
        drawPreview();
    }
});

watch([zoom, rotation, flipH, flipV, presetId, brightness, contrast, saturation, warmth], () => {
    scheduleDraw();
});

onBeforeUnmount(() => {
    if (rafId !== null) cancelAnimationFrame(rafId);
    revokeObjectUrl();
});
</script>

<template>
    <ModalDialog
        :open="open"
        title="Profile photo"
        subtitle="Crop, rotate, adjust, or apply a filter before saving."
        max-width="max-w-2xl"
        @close="emit('close')"
    >
        <input
            ref="fileInputRef"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            class="sr-only"
            @change="onFileChange"
        />

        <div v-if="error" role="alert" class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">
            {{ error }}
        </div>

        <!-- Empty upload dropzone -->
        <div
            v-if="!imageEl"
            class="rounded-xl border-2 border-dashed p-8 sm:p-10 text-center transition cursor-pointer"
            :class="dragOver ? 'border-accent bg-accent-soft/40' : 'border-line bg-canvas/60 hover:border-line-strong'"
            @click="fileInputRef?.click()"
            @dragover.prevent="dragOver = true"
            @dragleave.prevent="dragOver = false"
            @drop.prevent="onDrop"
        >
            <div class="mx-auto w-11 h-11 rounded-full bg-accent-soft text-accent flex items-center justify-center mb-3">
                <Upload class="w-5 h-5" aria-hidden="true" />
            </div>
            <p class="text-sm font-semibold text-fg">Choose a photo or drop it here</p>
            <p class="text-xs text-fg-muted mt-1">JPG, PNG, or WebP up to 8 MB. Cropped cleanly to a square avatar.</p>
            <button type="button" class="btn-primary mt-4" @click.stop="fileInputRef?.click()">
                <Upload class="w-4 h-4" aria-hidden="true" />
                Upload photo
            </button>
        </div>

        <!-- Active editor -->
        <div v-else class="grid grid-cols-1 md:grid-cols-12 gap-5 items-start">
            <!-- Left: circular crop viewport + transform toolbar -->
            <div class="md:col-span-6 flex flex-col items-center gap-3">
                <div
                    class="relative rounded-2xl overflow-hidden border border-line bg-canvas select-none touch-none max-w-full"
                    :style="{ width: `${STAGE_SIZE}px`, height: `${STAGE_SIZE}px` }"
                    @dragover.prevent="dragOver = true"
                    @dragleave.prevent="dragOver = false"
                    @drop.prevent="onDrop"
                >
                    <canvas
                        ref="canvasRef"
                        :style="{ width: `${STAGE_SIZE}px`, height: `${STAGE_SIZE}px` }"
                        class="block cursor-grab active:cursor-grabbing"
                        aria-label="Profile photo crop preview. Drag to reposition."
                        @pointerdown="onPointerDown"
                        @pointermove="onPointerMove"
                        @pointerup="onPointerUp"
                        @pointercancel="onPointerUp"
                        @wheel.prevent="onWheel"
                    />
                </div>

                <p class="text-[11px] text-fg-muted">Drag to reposition · Scroll or slide to zoom</p>

                <!-- Zoom slider -->
                <div class="w-full max-w-62 flex items-center gap-2">
                    <button
                        type="button"
                        class="p-1.5 rounded-lg border border-line bg-canvas text-fg-secondary hover:text-fg transition"
                        aria-label="Zoom out"
                        @click="adjustZoom(-0.15)"
                    >
                        <ZoomOut class="w-3.5 h-3.5" aria-hidden="true" />
                    </button>
                    <input
                        v-model.number="zoom"
                        type="range"
                        min="1"
                        max="3"
                        step="0.02"
                        aria-label="Zoom level"
                        class="flex-1 accent-accent"
                    />
                    <button
                        type="button"
                        class="p-1.5 rounded-lg border border-line bg-canvas text-fg-secondary hover:text-fg transition"
                        aria-label="Zoom in"
                        @click="adjustZoom(0.15)"
                    >
                        <ZoomIn class="w-3.5 h-3.5" aria-hidden="true" />
                    </button>
                </div>

                <!-- Transform actions -->
                <div class="flex flex-wrap items-center justify-center gap-1.5">
                    <button type="button" class="btn-secondary px-2.5! py-1.5! text-xs!" title="Rotate left" aria-label="Rotate left" @click="rotateBy(-90)">
                        <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" />
                    </button>
                    <button type="button" class="btn-secondary px-2.5! py-1.5! text-xs!" title="Rotate right" aria-label="Rotate right" @click="rotateBy(90)">
                        <RotateCw class="w-3.5 h-3.5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="btn-secondary px-2.5! py-1.5! text-xs!"
                        :class="{ 'border-accent! text-accent!': flipH }"
                        title="Flip horizontal"
                        aria-label="Flip horizontal"
                        @click="flipH = !flipH"
                    >
                        <FlipHorizontal2 class="w-3.5 h-3.5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="btn-secondary px-2.5! py-1.5! text-xs!"
                        :class="{ 'border-accent! text-accent!': flipV }"
                        title="Flip vertical"
                        aria-label="Flip vertical"
                        @click="flipV = !flipV"
                    >
                        <FlipVertical2 class="w-3.5 h-3.5" aria-hidden="true" />
                    </button>
                    <button type="button" class="btn-secondary px-2.5! py-1.5! text-xs!" title="Reset edits" @click="resetEdits">
                        <RefreshCw class="w-3.5 h-3.5" aria-hidden="true" />
                        Reset
                    </button>
                </div>
            </div>

            <!-- Right: filters & fine-tune adjustments -->
            <div class="md:col-span-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="inline-flex rounded-lg border border-line bg-canvas p-0.5" role="tablist">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeTab === 'filters'"
                            class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium transition"
                            :class="activeTab === 'filters' ? 'bg-surface text-fg shadow-xs' : 'text-fg-secondary hover:text-fg'"
                            @click="activeTab = 'filters'"
                        >
                            <Sparkles class="w-3.5 h-3.5" aria-hidden="true" />
                            Filters
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activeTab === 'adjust'"
                            class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium transition"
                            :class="activeTab === 'adjust' ? 'bg-surface text-fg shadow-xs' : 'text-fg-secondary hover:text-fg'"
                            @click="activeTab = 'adjust'"
                        >
                            <SlidersHorizontal class="w-3.5 h-3.5" aria-hidden="true" />
                            Adjust
                            <span v-if="hasCustomAdjustments" class="w-1.5 h-1.5 rounded-full bg-accent" aria-hidden="true" />
                        </button>
                    </div>

                    <button
                        type="button"
                        class="text-xs font-medium text-accent hover:underline"
                        @click="fileInputRef?.click()"
                    >
                        Replace photo
                    </button>
                </div>

                <!-- Filters grid -->
                <div v-if="activeTab === 'filters'" class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                    <button
                        v-for="preset in PRESETS"
                        :key="preset.id"
                        type="button"
                        class="group rounded-xl border p-2 text-left transition flex flex-col items-center gap-1.5"
                        :class="presetId === preset.id ? 'border-accent bg-accent-soft/45' : 'border-line bg-canvas hover:border-line-strong'"
                        @click="presetId = preset.id"
                    >
                        <div class="relative w-12 h-12 rounded-full overflow-hidden border border-line shrink-0">
                            <img
                                :src="imageEl.src"
                                :alt="preset.label"
                                class="w-full h-full object-cover"
                                :style="{ filter: preset.css }"
                            />
                            <span
                                v-if="presetId === preset.id"
                                class="absolute inset-0 bg-accent/25 flex items-center justify-center text-white"
                            >
                                <Check class="w-4 h-4 drop-shadow" aria-hidden="true" />
                            </span>
                        </div>
                        <span class="text-[11px] font-medium text-fg">{{ preset.label }}</span>
                    </button>
                </div>

                <!-- Fine-tune sliders -->
                <div v-else class="space-y-3.5 rounded-xl border border-line bg-canvas/50 p-3.5">
                    <div>
                        <div class="flex justify-between text-xs mb-1">
                            <label for="av-bright" class="font-medium text-fg-secondary">Brightness</label>
                            <span class="font-mono text-fg-muted">{{ brightness }}%</span>
                        </div>
                        <input id="av-bright" v-model.number="brightness" type="range" min="40" max="160" step="1" class="w-full accent-accent" />
                    </div>
                    <div>
                        <div class="flex justify-between text-xs mb-1">
                            <label for="av-contrast" class="font-medium text-fg-secondary">Contrast</label>
                            <span class="font-mono text-fg-muted">{{ contrast }}%</span>
                        </div>
                        <input id="av-contrast" v-model.number="contrast" type="range" min="40" max="160" step="1" class="w-full accent-accent" />
                    </div>
                    <div>
                        <div class="flex justify-between text-xs mb-1">
                            <label for="av-sat" class="font-medium text-fg-secondary">Saturation</label>
                            <span class="font-mono text-fg-muted">{{ saturation }}%</span>
                        </div>
                        <input id="av-sat" v-model.number="saturation" type="range" min="0" max="200" step="1" class="w-full accent-accent" />
                    </div>
                    <div>
                        <div class="flex justify-between text-xs mb-1">
                            <label for="av-warm" class="font-medium text-fg-secondary">Warmth</label>
                            <span class="font-mono text-fg-muted">{{ warmth > 0 ? `+${warmth}` : warmth }}</span>
                        </div>
                        <input id="av-warm" v-model.number="warmth" type="range" min="-50" max="80" step="1" class="w-full accent-accent" />
                    </div>
                    <div v-if="hasCustomAdjustments" class="pt-1 flex justify-end">
                        <button type="button" class="text-[11px] font-medium text-accent hover:underline" @click="resetAdjustments">
                            Reset adjustments
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <template #footer>
            <button type="button" class="btn-secondary" @click="emit('close')">Cancel</button>
            <button
                v-if="imageEl"
                type="button"
                class="btn-primary"
                :disabled="saving"
                @click="saveAvatar"
            >
                {{ saving ? 'Saving...' : 'Save photo' }}
            </button>
        </template>
    </ModalDialog>
</template>
