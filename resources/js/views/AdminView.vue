<template>
    <div class="page-shell p-4 md:p-6 lg:p-8 space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <p class="label">Admin · Operasional</p>
                <h1 class="text-2xl font-bold text-primary mt-1">Panel Kasir & Kontrol Cuci</h1>
                <p class="text-muted text-sm mt-0.5">Kelola verifikasi pembayaran, antrean cuci, dan status pengambilan</p>
            </div>
            <div class="flex items-center gap-2">
                <button
                    @click="callNext"
                    class="btn-secondary px-4 py-2 text-xs sm:text-sm flex items-center gap-2 justify-center"
                    :disabled="store.tasksByStatus.menunggu.length === 0"
                >
                    <SpeakerWaveIcon class="w-4 h-4 text-accent" />
                    Panggil Antrean Berikutnya
                </button>
            </div>
        </div>

        <!-- 1. CHECK-IN CEPAT / INPUT NOMOR ANTREAN MANUAL -->
        <div class="card p-5 bg-gradient-to-r from-surface to-surface-2 border border-theme shadow-sm">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-accent animate-ping" />
                        <p class="label font-bold text-accent">Check-in Antrean (Scan / Manual)</p>
                    </div>
                    <h2 class="text-base font-bold text-primary mt-1">Input Kode Antrean Pembeli</h2>
                    <p class="text-xs text-muted">
                        Ketik kode antrean (contoh: <span class="font-mono font-bold text-accent">C-07</span>) saat pembeli tiba untuk langsung didaftarkan ke antrean cuci
                    </p>
                </div>
                <form @submit.prevent="handleCheckIn" class="flex gap-2 w-full lg:w-auto">
                    <input
                        v-model="manualQueueInput"
                        type="text"
                        class="input-field font-mono uppercase tracking-wider text-sm px-4 py-2.5 w-full sm:w-64"
                        placeholder="Contoh: C-07..."
                        required
                    />
                    <button
                        type="submit"
                        :disabled="checkingIn"
                        class="btn-primary text-sm px-5 py-2.5 shrink-0 flex items-center gap-2 cursor-pointer"
                    >
                        <span v-if="checkingIn" class="flex items-center gap-1.5">
                            <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                            Memproses...
                        </span>
                        <span v-else>✓ Check-in / Daftarkan</span>
                    </button>
                </form>
            </div>

            <!-- Feedback Alert -->
            <div
                v-if="checkInResult"
                class="mt-3 p-3.5 rounded-xl text-xs flex items-center justify-between gap-2 transition-all"
                :class="checkInResult.success ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/30' : 'bg-red-500/10 text-red-400 border border-red-500/30'"
            >
                <div class="flex items-center gap-2">
                    <span class="text-base">{{ checkInResult.success ? '✓' : '⚠️' }}</span>
                    <span class="font-medium">{{ checkInResult.message }}</span>
                </div>
                <button type="button" @click="checkInResult = null" class="text-xs opacity-75 hover:opacity-100 cursor-pointer">✕</button>
            </div>
        </div>

        <!-- 2. VERIFIKASI BUKTI PEMBAYARAN QRIS MASUK -->
        <section class="card p-5 border-2" :class="pendingProofs.length ? 'border-amber-500/50 glow-cyan' : 'border-theme'">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div class="flex items-center gap-2.5">
                    <span class="text-2xl">📸</span>
                    <div>
                        <h2 class="text-base font-bold text-primary">Verifikasi Bukti Pembayaran QRIS</h2>
                        <p class="text-xs text-muted">Periksa kesesuaian transfer sebelum barcode pembeli diaktifkan</p>
                    </div>
                </div>
                <span
                    class="text-xs font-bold px-3 py-1 rounded-full"
                    :class="pendingProofs.length ? 'bg-amber-500 text-white animate-pulse' : 'bg-surface-2 text-muted'"
                >
                    {{ pendingProofs.length }} Bukti Menunggu Persetujuan
                </span>
            </div>

            <!-- List Bukti yang Menunggu Verifikasi -->
            <div v-if="pendingProofs.length" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div
                    v-for="task in pendingProofs"
                    :key="task.id"
                    class="rounded-2xl border border-amber-500/30 bg-surface-2/60 p-4 space-y-3 shadow-sm hover:border-amber-400 transition-all"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <span class="font-black text-lg text-accent font-mono">{{ task.queueNumber }}</span>
                            <p class="text-xs font-bold text-primary mt-0.5">
                                {{ task.vehicleType === 'mobil' ? '🚗 Mobil' : '🛵 Motor' }} · {{ task.bikeModel }}
                            </p>
                            <p class="text-[11px] font-mono text-muted">{{ task.platNomor }} · {{ task.scheduledTime }} WIB</p>
                        </div>
                        <div class="text-right">
                            <span class="text-[10px] text-muted block">Tagihan:</span>
                            <span class="text-sm font-black text-accent">
                                Rp {{ Number(task.paymentAmount || 15000).toLocaleString('id-ID') }}
                            </span>
                        </div>
                    </div>

                    <!-- Gambar Bukti Transfer -->
                    <div class="relative rounded-xl overflow-hidden bg-black/30 border border-theme aspect-video flex items-center justify-center group cursor-pointer"
                        @click="openProofModal(task.paymentProof)"
                    >
                        <img
                            v-if="task.paymentProof"
                            :src="task.paymentProof"
                            alt="Bukti Transfer"
                            class="w-full h-full object-contain group-hover:scale-105 transition-transform"
                        />
                        <div v-else class="text-xs text-muted">Tidak ada gambar</div>
                        <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-xs font-semibold gap-1">
                            <span>🔍 Klik untuk Perbesar</span>
                        </div>
                    </div>

                    <!-- Tombol Setujui / Tolak -->
                    <div class="grid grid-cols-2 gap-2 pt-1">
                        <button
                            type="button"
                            @click="handleVerify(task, true)"
                            class="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                        >
                            <span>✓</span> Setujui (Valid)
                        </button>
                        <button
                            type="button"
                            @click="handleVerify(task, false)"
                            class="px-3 py-2 rounded-xl bg-red-600/20 hover:bg-red-600 text-red-300 hover:text-white border border-red-500/30 font-bold text-xs flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                        >
                            <span>✕</span> Tolak (Salah)
                        </button>
                    </div>
                </div>
            </div>
            <p v-else class="text-xs text-muted py-3 text-center">
                ✓ Tidak ada bukti pembayaran baru yang menunggu verifikasi.
            </p>
        </section>

        <!-- STATISTIK RINGKAS -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="stat-card" v-for="s in statCards" :key="s.label">
                <p class="label mb-2">{{ s.label }}</p>
                <p class="text-3xl font-bold tabular text-primary">{{ s.value }}</p>
                <p class="text-xs text-muted mt-1">{{ s.sub }}</p>
            </div>
        </div>

        <!-- 3. KONTROL ANTREAN & SELESAIKAN CUCI -->
        <section class="card overflow-hidden">
            <div class="p-5 border-b border-theme flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold text-primary text-base">Semua Antrean Hari Ini</h2>
                    <p class="text-xs text-muted mt-0.5">Monitoring antrean masuk, proses cuci, dan klik selesaikan cuci untuk notifikasi customer</p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-xs px-2.5 py-1 rounded-full bg-surface-2 text-muted font-medium">
                        {{ store.tasks.length }} total pesanan
                    </span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-theme bg-surface-2 text-xs font-semibold text-muted uppercase tracking-wider">
                            <th class="text-left px-4 py-3">No</th>
                            <th class="text-left px-4 py-3">Customer & Kendaraan</th>
                            <th class="text-left px-4 py-3">Layanan & Jam</th>
                            <th class="text-left px-4 py-3">Status Verifikasi</th>
                            <th class="text-left px-4 py-3">Status Cuci</th>
                            <th class="text-right px-4 py-3">Aksi Petugas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-theme">
                        <tr
                            v-for="task in store.tasks"
                            :key="task.id"
                            class="hover:bg-surface-2/60 transition-colors"
                            :class="task.status === 'proses' ? 'bg-accent/5' : ''"
                        >
                            <td class="px-4 py-3 font-mono font-bold text-accent text-base">
                                {{ task.queueNumber }}
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-bold text-primary">
                                    {{ task.vehicleType === 'mobil' ? '🚗' : '🛵' }} {{ task.bikeModel }}
                                </p>
                                <p class="text-xs font-mono text-muted">{{ task.platNomor }} · {{ task.customerName }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <span class="text-xs font-semibold text-primary block">{{ task.serviceType }}</span>
                                <span class="text-xs text-muted tabular">Pukul {{ task.scheduledTime }} WIB</span>
                                <span class="text-xs font-black text-accent block mt-0.5">
                                    Rp {{ Number(task.paymentAmount || 15000).toLocaleString('id-ID') }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="space-y-1">
                                    <span v-if="task.paymentStatus === 'paid'" class="badge-done block w-fit">
                                        ✓ Lunas & Barcode Aktif
                                    </span>
                                    <span v-else-if="task.paymentStatus === 'pending_verification'" class="badge-waiting block w-fit">
                                        ⏳ Menunggu Verifikasi
                                    </span>
                                    <span v-else-if="task.paymentStatus === 'rejected'" class="badge-skipped block w-fit">
                                        ❌ Ditolak Admin
                                    </span>
                                    <span v-else class="text-xs text-muted block">
                                        Belum Bayar
                                    </span>

                                    <!-- Tombol Cepat Set Lunas Manual -->
                                    <button
                                        v-if="task.paymentStatus !== 'paid'"
                                        type="button"
                                        @click="store.confirmPayment(task.id)"
                                        class="text-[10px] text-accent font-semibold hover:underline cursor-pointer"
                                    >
                                        + Set Lunas Tunai / Override
                                    </button>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span :class="statusBadgeClass(task.status)">
                                    {{ statusLabel(task.status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <!-- Tombol Mulai Cuci (Jika masih menunggu & barcode aktif) -->
                                    <button
                                        v-if="['menunggu', 'dipanggil'].includes(task.status)"
                                        type="button"
                                        @click="handleCheckInItem(task)"
                                        class="btn-primary px-3 py-1 text-xs cursor-pointer"
                                    >
                                        Mulai Cuci
                                    </button>

                                    <!-- TOMBOL SELESAIKAN CUCI (NOTIFIKASI KE CUSTOMER) -->
                                    <button
                                        v-if="task.status === 'proses'"
                                        type="button"
                                        @click="handleCompleteWash(task)"
                                        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs flex items-center gap-1 shadow-md transition-all cursor-pointer animate-pulse"
                                        title="Selesaikan cuci dan beri notif ke customer"
                                    >
                                        <span>✨</span> Selesaikan Cuci
                                    </button>

                                    <span v-if="task.status === 'selesai'" class="text-xs font-semibold text-emerald-500 flex items-center gap-1">
                                        <span>✓</span> Sudah Diambil / Selesai
                                    </span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- MODAL PREVIEW BUKTI TRANSFER BESAR -->
        <Teleport to="body">
            <div
                v-if="selectedProofModal"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm"
                @click.self="selectedProofModal = null"
            >
                <div class="relative max-w-lg w-full bg-slate-900 border border-slate-800 rounded-3xl p-5 text-center shadow-2xl">
                    <button
                        @click="selectedProofModal = null"
                        class="absolute top-4 right-4 text-slate-400 hover:text-white p-2"
                    >
                        ✕
                    </button>
                    <h3 class="text-sm font-bold text-white mb-3">Foto Bukti Pembayaran QRIS</h3>
                    <div class="rounded-2xl overflow-hidden bg-black/50 max-h-[70vh] flex items-center justify-center">
                        <img :src="selectedProofModal" alt="Bukti Transfer" class="max-h-[65vh] object-contain rounded-xl" />
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useAppStore } from '@/stores/app';
import { SpeakerWaveIcon } from '@heroicons/vue/24/outline';

const store = useAppStore();
const manualQueueInput = ref('');
const checkingIn = ref(false);
const checkInResult = ref(null);
const selectedProofModal = ref(null);

let fetchInterval;

onMounted(() => {
    store.fetchTasks();
    fetchInterval = setInterval(store.fetchTasks, 4000);
});

onUnmounted(() => {
    clearInterval(fetchInterval);
});

// Daftar antrean yang mengunggah bukti bayar dan menunggu verifikasi
const pendingProofs = computed(() => {
    return store.tasks.filter(t => t.paymentStatus === 'pending_verification' && t.paymentProof);
});

const statCards = computed(() => [
    { label: 'Total Pesanan', value: store.stats.total, sub: 'Hari ini' },
    { label: 'Perlu Verifikasi', value: pendingProofs.value.length, sub: 'Bukti transfer QRIS' },
    { label: 'Sedang Dicuci', value: store.tasksByStatus.proses.length, sub: 'Di area cuci' },
    { label: 'Selesai', value: store.stats.selesai, sub: 'Siap diambil / beres' },
]);

function statusBadgeClass(s) {
    return {
        menunggu: 'badge-waiting',
        dipanggil: 'badge-waiting border-accent text-accent',
        proses: 'badge-process',
        selesai: 'badge-done',
        dilewati: 'badge-skipped',
    }[s] || 'badge-waiting';
}

function statusLabel(s) {
    return {
        menunggu: 'Menunggu',
        dipanggil: 'Dipanggil',
        proses: 'Sedang Dicuci',
        selesai: 'Selesai & Siap Diambil',
        dilewati: 'Dilewati',
    }[s] || s;
}

function openProofModal(proofUrl) {
    if (proofUrl) selectedProofModal.value = proofUrl;
}

async function handleCheckIn() {
    if (!manualQueueInput.value?.trim()) return;
    checkingIn.value = true;
    checkInResult.value = null;
    try {
        const res = await store.checkInQueue(manualQueueInput.value.trim());
        checkInResult.value = res;
        if (res.success) {
            manualQueueInput.value = '';
            store.fetchTasks();
            setTimeout(() => {
                if (checkInResult.value?.success) checkInResult.value = null;
            }, 6000);
        }
    } catch (err) {
        checkInResult.value = { success: false, message: 'Gagal check-in antrean.' };
    } finally {
        checkingIn.value = false;
    }
}

async function handleCheckInItem(task) {
    const res = await store.checkInQueue(task.queueNumber);
    alert(res.message);
    store.fetchTasks();
}

async function handleVerify(task, isValid) {
    let reason = '';
    if (!isValid) {
        reason = window.prompt(`Alasan tolak bukti transfer ${task.queueNumber}:`, 'Bukti pembayaran tidak sesuai atau tidak terbaca.') || '';
        if (!reason) return;
    }

    try {
        await store.verifyPayment(task.id, isValid, reason);
        store.fetchTasks();
    } catch (err) {
        console.error('Gagal verifikasi pembayaran:', err);
    }
}

async function handleCompleteWash(task) {
    const ok = window.confirm(`Selesaikan pencucian untuk antrean ${task.queueNumber} (${task.bikeModel})? Customer akan menerima notifikasi siap diambil.`);
    if (!ok) return;

    try {
        await store.completeWash(task.id);
        store.fetchTasks();
    } catch (err) {
        console.error('Gagal selesaikan cuci:', err);
    }
}

async function callNext() {
    await store.callNextQueue();
}
</script>
