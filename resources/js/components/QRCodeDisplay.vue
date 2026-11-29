<template>
    <div class="inline-flex flex-col items-center group">
        <!-- Small QR Display -->
        <div
            class="bg-white p-2 rounded-xl shadow-sm border border-slate-200 inline-block overflow-hidden transition-all duration-200"
            :class="{
                'cursor-pointer hover:shadow-md hover:border-indigo-300 hover:scale-[1.02] active:scale-95': value,
            }"
            :style="{ width: size + 'px', height: size + 'px' }"
            :title="value ? 'Klik untuk memperbesar' : undefined"
            role="button"
            :tabindex="value ? 0 : undefined"
            @click="openModal"
            @keydown.enter.prevent="openModal"
            @keydown.space.prevent="openModal"
        >
            <img
                v-if="dataUrl"
                :src="dataUrl"
                :alt="`QR Code: ${value}`"
                class="w-full h-full object-contain block select-none"
            />
            <div
                v-else
                class="w-full h-full flex items-center justify-center bg-slate-100 text-slate-400 text-xs"
            >
                <svg class="w-6 h-6 animate-spin text-slate-400" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                </svg>
            </div>
        </div>

        <!-- Token Label (if enabled) -->
        <p v-if="showLabel" class="text-[11px] font-mono text-slate-500 mt-1 truncate max-w-[180px]">
            {{ value }}
        </p>

        <!-- Hint text under small QR -->
        <button
            v-if="value"
            type="button"
            @click="openModal"
            class="mt-1 text-[10px] text-slate-400 hover:text-indigo-600 flex items-center gap-1 transition-colors cursor-pointer select-none"
        >
            <svg class="w-3 h-3 text-slate-400 group-hover:text-indigo-600 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-5h-4m4 0v4m0-4l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
            </svg>
            <span>Tap untuk perbesar</span>
        </button>

        <!-- Fullscreen / Popup Modal -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0 scale-95"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100 scale-100"
                leave-to-class="opacity-0 scale-95"
            >
                <div
                    v-if="isOpen"
                    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm select-none"
                    @click.self="closeModal"
                    role="dialog"
                    aria-modal="true"
                    aria-label="QR Code Fullscreen"
                >
                    <!-- Modal Card -->
                    <div
                        class="relative w-full max-w-sm bg-slate-900 border border-slate-800 rounded-3xl p-6 sm:p-7 flex flex-col items-center shadow-2xl text-center transform transition-all"
                        @click.stop
                    >
                        <!-- Close Button (Top-Right) -->
                        <button
                            type="button"
                            @click="closeModal"
                            class="absolute top-4 right-4 w-9 h-9 rounded-full bg-slate-800/80 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            aria-label="Tutup"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>

                        <!-- Modal Header Badge -->
                        <div class="mb-4">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-indigo-500/10 text-indigo-400 border border-indigo-500/20">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                                </svg>
                                Scan QR Code
                            </span>
                        </div>

                        <!-- Large QR Display with Subtle Pulse/Glow Animation -->
                        <div class="relative flex items-center justify-center">
                            <div
                                class="qr-glow-animation bg-white p-3 rounded-2xl shadow-xl flex items-center justify-center overflow-hidden"
                                :style="{ width: modalSize + 'px', height: modalSize + 'px' }"
                            >
                                <img
                                    v-if="modalDataUrl"
                                    :src="modalDataUrl"
                                    :alt="`QR Code: ${value}`"
                                    class="w-full h-full object-contain block select-none"
                                />
                                <div
                                    v-else
                                    class="w-full h-full flex items-center justify-center bg-slate-100 text-slate-400 text-sm"
                                >
                                    <svg class="w-8 h-8 animate-spin text-slate-400" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                                    </svg>
                                </div>
                            </div>
                        </div>

                        <!-- Token Value Display -->
                        <div class="mt-5 w-full">
                            <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold mb-1">Kode Antrean / Token</p>
                            <div class="px-4 py-2 bg-slate-800/90 rounded-xl border border-slate-700 font-mono text-base font-bold text-indigo-300 tracking-wider break-all select-all">
                                {{ value }}
                            </div>
                        </div>

                        <!-- Hint Text -->
                        <p class="mt-4 text-xs sm:text-sm text-slate-200 font-medium flex items-center justify-center gap-1.5">
                            <svg class="w-4 h-4 text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Arahkan QR ke scanner untuk verifikasi</span>
                        </p>

                        <!-- Dismiss Hint -->
                        <p class="mt-2 text-[11px] text-slate-500">
                            Tekan ESC atau klik di luar untuk menutup
                        </p>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<script setup>
import { ref, watch, onMounted, onUnmounted } from 'vue';
import QRCode from 'qrcode';

const props = defineProps({
    value: {
        type: String,
        required: true,
        default: 'MW1:INITIAL',
    },
    size: {
        type: Number,
        default: 140,
    },
    margin: {
        type: Number,
        default: 2,
    },
    showLabel: {
        type: Boolean,
        default: false,
    },
});

const dataUrl = ref('');
const modalDataUrl = ref('');
const isOpen = ref(false);
const modalSize = 280; // Large size for optimal scanning by ESP32-CAM

async function generateQR() {
    if (!props.value) {
        dataUrl.value = '';
        return;
    }

    try {
        dataUrl.value = await QRCode.toDataURL(props.value, {
            width: props.size * 2, // 2x for sharp rendering on retina / mobile displays
            margin: props.margin,
            errorCorrectionLevel: 'M',
            color: {
                dark: '#000000',
                light: '#FFFFFF',
            },
        });
    } catch (err) {
        console.error('Failed to generate standard QR code:', err);
    }
}

async function generateModalQR() {
    if (!props.value) {
        modalDataUrl.value = '';
        return;
    }

    try {
        // Higher-resolution data URL specifically for the fullscreen modal
        modalDataUrl.value = await QRCode.toDataURL(props.value, {
            width: modalSize * 2,
            margin: props.margin,
            errorCorrectionLevel: 'M',
            color: {
                dark: '#000000',
                light: '#FFFFFF',
            },
        });
    } catch (err) {
        console.error('Failed to generate modal QR code:', err);
    }
}

async function generateAll() {
    await Promise.all([generateQR(), generateModalQR()]);
}

function openModal() {
    if (!props.value) return;
    isOpen.value = true;
    if (typeof window !== 'undefined') {
        window.addEventListener('keydown', onKeyDown);
    }
    if (typeof document !== 'undefined') {
        document.body.classList.add('overflow-hidden');
    }
}

function closeModal() {
    isOpen.value = false;
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', onKeyDown);
    }
    if (typeof document !== 'undefined') {
        document.body.classList.remove('overflow-hidden');
    }
}

function onKeyDown(event) {
    if (event.key === 'Escape') {
        closeModal();
    }
}

watch(() => [props.value, props.size, props.margin], generateAll);

onMounted(() => {
    generateAll();
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', onKeyDown);
    }
    if (typeof document !== 'undefined') {
        document.body.classList.remove('overflow-hidden');
    }
});
</script>

<style scoped>
@keyframes qr-pulse-glow {
    0%, 100% {
        box-shadow: 0 0 15px rgba(99, 102, 241, 0.4), 0 0 30px rgba(99, 102, 241, 0.2);
    }
    50% {
        box-shadow: 0 0 30px rgba(99, 102, 241, 0.7), 0 0 50px rgba(99, 102, 241, 0.35);
    }
}

.qr-glow-animation {
    animation: qr-pulse-glow 2.4s infinite ease-in-out;
}
</style>
