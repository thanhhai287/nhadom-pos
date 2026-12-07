<template>
    <div
        v-if="open"
        class="pos-modal-backdrop pos-modal-backdrop--center"
        role="dialog"
        aria-modal="true"
        aria-label="Quét mã vạch bằng camera"
        @click.self="emit('close')"
    >
        <div class="pos-dialog pos-camera-modal">
            <header class="pos-dialog__header">
                <h2 class="pos-dialog__title">
                    <i class="bi bi-upc-scan" aria-hidden="true"></i>
                    <span>Quét mã vạch bằng camera</span>
                </h2>
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-dialog__close"
                    aria-label="Đóng camera quét mã"
                    @click="emit('close')"
                >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </header>

            <div class="pos-dialog__body pos-camera-modal__body">
                <div class="pos-camera-modal__viewport">
                    <video
                        ref="videoRef"
                        class="pos-camera-modal__video"
                        autoplay
                        muted
                        playsinline
                    ></video>
                    <div class="pos-camera-modal__frame" aria-hidden="true"></div>
                </div>

                <p class="pos-camera-modal__guide">
                    Hướng camera sau vào mã vạch sản phẩm để thêm liên tục vào giỏ hàng.
                </p>

                <div v-if="cameraError" class="pos-alert pos-alert--danger" role="alert">
                    <span>{{ cameraError }}</span>
                </div>

                <div
                    v-else-if="scanStatus"
                    class="pos-alert"
                    :class="scanStatus.type === 'error' ? 'pos-alert--danger' : 'pos-alert--info'"
                    role="status"
                >
                    <span>{{ scanStatus.message }}</span>
                </div>
            </div>

            <footer class="pos-dialog__footer">
                <button type="button" class="pos-btn pos-btn--secondary" @click="emit('close')">
                    Đóng (Esc)
                </button>
            </footer>
        </div>
    </div>
</template>

<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    scanStatus: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close', 'scanned']);

const videoRef = ref(null);
const cameraError = ref('');

let scannerControls = null;
let lastCode = '';
let lastScanAt = 0;
const DUPLICATE_COOLDOWN_MS = 1200;

function stopScanner() {
    if (scannerControls && typeof scannerControls.stop === 'function') {
        try {
            scannerControls.stop();
        } catch (error) {
            // ignore cleanup errors
        }
        scannerControls = null;
    }

    const videoEl = videoRef.value;
    if (videoEl && videoEl.srcObject && typeof videoEl.srcObject.getTracks === 'function') {
        for (const track of videoEl.srcObject.getTracks()) {
            track.stop();
        }
        videoEl.srcObject = null;
    }
}

async function startScanner() {
    cameraError.value = '';
    lastCode = '';
    lastScanAt = 0;

    if (typeof navigator === 'undefined' || !navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
        cameraError.value = 'Trình duyệt hoặc kết nối hiện tại không hỗ trợ truy cập camera (cần HTTPS hoặc localhost).';
        return;
    }

    await nextTick();
    if (!props.open || !videoRef.value) {
        return;
    }

    try {
        const { BrowserMultiFormatReader } = await import('@zxing/browser');
        const codeReader = new BrowserMultiFormatReader();

        scannerControls = await codeReader.decodeFromConstraints(
            {
                audio: false,
                video: {
                    facingMode: { ideal: 'environment' },
                },
            },
            videoRef.value,
            (result) => {
                if (!result) {
                    return;
                }

                const text = typeof result.getText === 'function' ? result.getText() : String(result.text || '');
                const cleaned = text.trim();
                if (!cleaned) {
                    return;
                }

                const now = Date.now();
                if (cleaned === lastCode && now - lastScanAt < DUPLICATE_COOLDOWN_MS) {
                    return;
                }

                lastCode = cleaned;
                lastScanAt = now;
                emit('scanned', cleaned);
            }
        );
    } catch (error) {
        cameraError.value = 'Không thể mở camera. Vui lòng cấp quyền truy cập camera cho trình duyệt.';
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            startScanner();
        } else {
            stopScanner();
        }
    }
);

onBeforeUnmount(() => {
    stopScanner();
});
</script>
