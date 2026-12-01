<template>
    <div class="page-shell p-4 md:p-6 lg:p-8 space-y-6">
        <!-- Welcome Header -->
        <div class="flex flex-col gap-1">
            <p class="label">Overview</p>
            <h1 class="text-2xl md:text-3xl font-bold tracking-tight text-primary">Selamat Datang, {{ firstName }}!</h1>
            <p class="text-muted text-sm">{{ dateStr }} <span class="mx-1 text-slate-300">•</span> Mode: <span class="font-semibold text-accent capitalize">{{ store.currentRole }}</span></p>
        </div>

        <!-- Stats Row -->
        <div v-if="store.currentRole !== 'customer'" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div
                v-for="stat in statCards"
                :key="stat.label"
                class="stat-card card-hover min-h-36 flex flex-col justify-between"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center" :style="`background: ${stat.color}12`">
                        <component :is="stat.icon" class="w-5 h-5" :style="`color: ${stat.color}`" />
                    </div>
                    <span class="text-xs font-semibold px-2 py-1 rounded-full text-right" :style="`background: ${stat.color}15; color: ${stat.color}`">
                        {{ stat.change }}
                    </span>
                </div>
                <div class="mt-5">
                    <p class="text-2xl font-bold text-primary tabular leading-none">{{ stat.value }}</p>
                    <p class="text-xs text-muted mt-2">{{ stat.label }}</p>
                </div>
            </div>
        </div>

        <!-- Pickup Notification (Customer) -->
        <div v-if="store.currentRole === 'customer' && store.myQueue?.status === 'selesai'" class="card p-5 bg-gradient-to-r from-emerald-500/15 via-teal-500/15 to-emerald-500/15 border-2 border-emerald-500 rounded-2xl">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-emerald-500 text-white flex items-center justify-center font-bold text-2xl animate-bounce shrink-0">
                    ✓
                </div>
                <div>
                    <h3 class="text-lg font-bold text-emerald-800 dark:text-emerald-200">Kendaraan Sudah Selesai Dicuci!</h3>
                    <p class="text-sm text-emerald-700 dark:text-emerald-300">Kendaraan Anda ({{ store.myQueue.queueNumber }} - {{ store.myQueue.bikeModel }}) telah selesai dibersihkan dan siap diambil di lokasi MotoWash.</p>
                </div>
            </div>
        </div>

        <!-- Queue Call Notification (Customer) -->
        <Transition name="bounce">
            <div v-if="store.currentRole === 'customer' && store.queueCallForCurrentUser" class="card p-5 glow-cyan border-l-4" style="border-left-color: var(--color-accent)">
                <div class="flex items-start gap-4">
                    <div class="w-12 h-12 rounded-xl flex items-center justify-center animate-pulse shrink-0" style="background: var(--color-accent)">
                        <SpeakerWaveIcon class="w-6 h-6 text-white" />
                    </div>
                    <div>
                        <p class="label">Antrean kamu dipanggil</p>
                        <p class="text-3xl font-black tabular mt-0.5 text-accent">{{ store.queueCallForCurrentUser.queueNumber }}</p>
                        <p class="text-sm text-muted mt-1">Silakan menuju area cuci MotoWash.</p>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- My Queue Card (Customer) -->
        <div v-if="store.currentRole === 'customer' && store.myQueue" class="card p-5 glow-cyan">
            <div class="flex items-center gap-2 mb-4">
                <div class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
                <p class="label">Antrean Anda</p>
            </div>
            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-4">
                <div class="text-center">
                    <div class="text-5xl font-black tabular" style="color: var(--color-accent)">{{ store.myQueue.queueNumber }}</div>
                    <p class="text-xs text-muted mt-1">Nomor Antrean</p>
                </div>
                <div class="flex-1 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span :class="statusBadgeClass(store.myQueue.status)">{{ statusLabel(store.myQueue.status) }}</span>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-200">
                            {{ store.myQueue.vehicleType === 'mobil' ? '🚗 Mobil' : '🛵 Motor' }} • {{ store.myQueue.serviceType }}
                        </span>
                        <span v-if="store.myQueue.barcodeActive" class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                            ✓ Terverifikasi
                        </span>
                        <span v-else class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                            ⏳ Menunggu Verifikasi
                        </span>
                    </div>
                    <p class="text-sm font-semibold text-primary">{{ store.myQueue.bikeModel }} • {{ store.myQueue.platNomor }}</p>
                    <p class="text-xs text-muted">🕐 Jam Booking: {{ store.myQueue.scheduledTime }}</p>
                    <router-link to="/booking" class="inline-block text-xs text-indigo-600 font-semibold hover:underline">
                        Lihat Status QRIS & Bukti Pembayaran →
                    </router-link>
                </div>
                <div class="text-center">
                    <QRCodeDisplay
                        v-if="store.myQueue.barcodeActive"
                        :value="store.myQueue.qr_token || store.myQueue.qrToken || store.myQueue.queueNumber"
                        :size="100"
                    />
                    <div
                        v-else
                        class="w-[100px] h-[100px] rounded-xl bg-slate-900/90 border border-amber-500/30 flex flex-col items-center justify-center p-2 text-center text-white"
                    >
                        <span class="text-xl">🔒</span>
                        <span class="text-[10px] font-bold text-amber-300 mt-0.5 leading-tight">QR Terkunci</span>
                    </div>
                    <p class="text-[10px] font-medium mt-1" :class="store.myQueue.barcodeActive ? 'text-emerald-600' : 'text-amber-600'">
                        {{ store.myQueue.barcodeActive ? 'QR Code Aktif' : 'Menunggu Admin' }}
                    </p>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div v-if="quickActions.length > 0">
            <p class="label mb-3">Aksi Cepat</p>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                <router-link
                    v-for="action in quickActions"
                    :key="action.to"
                    :to="action.to"
                    class="card card-hover p-4 flex flex-col items-center gap-2 text-center cursor-pointer"
                >
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-indigo-600 text-white">
                        <component :is="action.icon" class="w-5 h-5" />
                    </div>
                    <p class="text-sm font-semibold text-primary">{{ action.label }}</p>
                    <p class="text-xs text-muted">{{ action.desc }}</p>
                </router-link>
            </div>
        </div>

        <!-- Recent Queue -->
        <div v-if="store.currentRole !== 'customer'">
            <div class="flex items-center justify-between mb-3">
                <p class="label">Antrean Terkini</p>
                <router-link to="/antrean" class="text-xs text-accent hover:underline">Lihat Semua →</router-link>
            </div>
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-theme">
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase tracking-wider">Antrean</th>
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase tracking-wider">Customer</th>
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase tracking-wider hidden md:table-cell">Motor</th>
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase tracking-wider hidden lg:table-cell">Lokasi</th>
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase tracking-wider">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-theme">
                            <tr v-for="task in recentTasks" :key="task.id" class="hover:bg-surface-2 transition-colors">
                                <td class="px-4 py-3">
                                    <span class="font-bold tabular text-accent">{{ task.queueNumber }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-primary">{{ task.customerName }}</p>
                                    <p class="text-xs text-muted">{{ task.scheduledTime }}</p>
                                </td>
                                <td class="px-4 py-3 hidden md:table-cell text-muted">{{ task.bikeModel }}</td>
                                <td class="px-4 py-3 hidden lg:table-cell text-muted text-xs">{{ task.location }}</td>
                                <td class="px-4 py-3">
                                    <span :class="statusBadgeClass(task.status)">{{ statusLabel(task.status) }}</span>
                                </td>
                            </tr>
                            <tr v-if="recentTasks.length === 0">
                                <td colspan="5" class="px-6 py-12">
                                    <div class="mx-auto flex max-w-xs flex-col items-center text-center">
                                        <div class="flex h-12 w-12 items-center justify-center rounded-2xl border border-dashed border-indigo-200 bg-indigo-50 text-indigo-500">
                                            <QueueListIcon class="h-6 w-6" />
                                        </div>
                                        <p class="mt-3 text-sm font-semibold text-primary">Belum ada antrean</p>
                                        <p class="mt-1 text-xs leading-5 text-muted">Antrean terbaru akan muncul di sini setelah customer melakukan booking.</p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted } from 'vue';
import { useAppStore } from '@/stores/app';
import {
    QueueListIcon, WrenchScrewdriverIcon, CheckCircleIcon,
    CurrencyDollarIcon, PlusCircleIcon, ChartBarIcon,
    SpeakerWaveIcon,
} from '@heroicons/vue/24/outline';
import QRCodeDisplay from '@/components/QRCodeDisplay.vue';

const store = useAppStore();
let queueCallTicker;

onMounted(() => {
    queueCallTicker = setInterval(store.syncQueueCall, 1000);
});

onUnmounted(() => clearInterval(queueCallTicker));

const firstName = computed(() => (store.user?.name || 'Tamu').split(' ')[0]);

const dateStr = computed(() => new Date().toLocaleDateString('id-ID', {
    weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'
}));

const statCards = computed(() => [
    {
        label: 'Total Antrean Hari Ini',
        value: store.stats.total,
        icon: QueueListIcon,
        color: '#4f46e5',
        change: 'Hari ini',
    },
    {
        label: 'Sedang Menunggu',
        value: store.stats.menunggu,
        icon: QueueListIcon,
        color: '#6366f1',
        change: `${store.stats.menunggu} antri`,
    },
    {
        label: 'Sedang Dicuci',
        value: store.stats.proses,
        icon: WrenchScrewdriverIcon,
        color: '#64748b',
        change: `${store.stats.proses} aktif`,
    },
    {
        label: 'Pendapatan Hari Ini',
        value: `Rp ${(store.stats.pendapatan / 1000).toFixed(0)}K`,
        icon: CurrencyDollarIcon,
        color: '#475569',
        change: `${store.stats.selesai} selesai`,
    },
]);

const allQuickActions = [
    { to: '/booking', label: 'Booking Cuci', desc: 'Daftar antrean cuci mobil/motor', icon: PlusCircleIcon },
    { to: '/antrean', label: 'Antrean Live', desc: 'Lihat progres antrean live', icon: QueueListIcon },
    { to: '/admin', label: 'Panel Kasir & Admin', desc: 'Verifikasi bayar & input antrean', icon: ChartBarIcon },
];

const quickActions = computed(() => allQuickActions.filter(action => {
    const allowedRoles = {
        '/booking': ['customer', 'admin'],
        '/antrean': ['customer', 'admin'],
        '/admin': ['admin'],
    };

    return allowedRoles[action.to]?.includes(store.currentRole);
}));

const recentTasks = computed(() => [...store.tasks].slice(-5).reverse());

function statusBadgeClass(status) {
    return {
        menunggu: 'badge-waiting',
        proses: 'badge-process',
        selesai: 'badge-done',
        dilewati: 'badge-skipped',
    }[status] || 'badge-waiting';
}

function statusLabel(status) {
    return { menunggu: 'Menunggu', proses: 'Sedang Dicuci', selesai: 'Selesai', dilewati: 'Dilewati' }[status] || status;
}
</script>

<style scoped>
.divide-theme > * + * { border-top: 1px solid var(--color-border); }
</style>
