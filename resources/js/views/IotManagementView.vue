<template>
    <div class="page-shell p-4 md:p-6 lg:p-8 space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <p class="label">Admin · IoT & Hardware</p>
                <h1 class="text-2xl font-bold text-primary mt-1">IoT Management & MQTT Scanner</h1>
                <p class="text-muted text-sm mt-1">
                    Kelola perangkat ESP32-CAM, aturan transisi antrean, dan pantau log scanner realtime
                </p>
            </div>
            <div class="flex items-center gap-2">
                <button
                    @click="fetchData"
                    class="btn-secondary flex items-center gap-1.5 text-xs py-2 px-3"
                    :disabled="loading"
                >
                    <ArrowPathIcon class="w-4 h-4" :class="{ 'animate-spin': loading }" />
                    Refresh
                </button>
                <button
                    @click="showAddDeviceModal = true"
                    class="btn-primary flex items-center gap-1.5 text-xs py-2 px-3.5"
                >
                    <PlusIcon class="w-4 h-4" />
                    + Tambah Perangkat
                </button>
            </div>
        </div>

        <!-- Metric Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="stat-card">
                <p class="label mb-1">Total Perangkat</p>
                <p class="text-3xl font-bold tabular text-primary">{{ devices.length }}</p>
                <p class="text-xs text-muted mt-1">{{ onlineDevicesCount }} online · {{ activeDevicesCount }} aktif</p>
            </div>
            <div class="stat-card">
                <p class="label mb-1">Total Scan Tercatat</p>
                <p class="text-3xl font-bold tabular text-primary">{{ totalScansCount }}</p>
                <p class="text-xs text-muted mt-1">Sepanjang waktu</p>
            </div>
            <div class="stat-card">
                <p class="label mb-1">Scan Berhasil</p>
                <p class="text-3xl font-bold tabular text-green-500">{{ successfulScansCount }}</p>
                <p class="text-xs text-muted mt-1">{{ scanSuccessRate }}% success rate</p>
            </div>
            <div class="stat-card">
                <p class="label mb-1">Scan Ditolak</p>
                <p class="text-3xl font-bold tabular text-red-500">{{ rejectedScansCount }}</p>
                <p class="text-xs text-muted mt-1">Aturan/token tidak valid</p>
            </div>
        </div>

        <!-- Tabs Navigation -->
        <div class="border-b border-theme flex gap-4">
            <button
                v-for="tab in tabs"
                :key="tab.id"
                @click="activeTab = tab.id"
                class="py-3 px-2 text-sm font-semibold border-b-2 transition-all flex items-center gap-2"
                :class="activeTab === tab.id
                    ? 'border-accent text-accent'
                    : 'border-transparent text-muted hover:text-primary'"
            >
                <component :is="tab.icon" class="w-4 h-4" />
                {{ tab.label }}
                <span v-if="tab.badge !== undefined" class="text-xs px-2 py-0.5 rounded-full bg-surface-2 text-muted">
                    {{ tab.badge }}
                </span>
            </button>
        </div>

        <!-- TAB 1: DEVICE MANAGEMENT -->
        <div v-if="activeTab === 'devices'" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div
                    v-for="dev in devices"
                    :key="dev.id"
                    class="card p-5 space-y-4 border-l-4"
                    :style="`border-left-color: ${dev.is_active ? 'var(--color-accent)' : '#94a3b8'}`"
                >
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-base text-primary">{{ dev.device_name }}</span>
                                <span
                                    class="w-2.5 h-2.5 rounded-full"
                                    :class="dev.status === 'online' ? 'bg-green-500 animate-pulse' : 'bg-slate-400'"
                                    :title="dev.status"
                                />
                            </div>
                            <p class="text-xs font-mono text-accent mt-0.5">{{ dev.device_id }}</p>
                            <p class="text-xs text-muted mt-0.5">📍 {{ dev.location }}</p>
                        </div>
                        <span
                            class="text-xs px-2 py-0.5 rounded-full font-medium"
                            :class="dev.is_active ? 'bg-green-500/10 text-green-600' : 'bg-slate-500/10 text-slate-500'"
                        >
                            {{ dev.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>

                    <div class="p-3 rounded-lg bg-surface-2 text-xs space-y-1.5 font-mono">
                        <div class="flex justify-between">
                            <span class="text-muted">MQTT Topic:</span>
                            <span class="truncate max-w-[180px] text-primary" :title="dev.mqtt_topic">{{ dev.mqtt_topic }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted">Firmware:</span>
                            <span class="text-primary">{{ dev.firmware_version || 'v1.0.0' }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted">Last Seen:</span>
                            <span class="text-primary">{{ formatDate(dev.last_seen_at) }}</span>
                        </div>
                    </div>

                    <!-- Scan Rule for this device -->
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <p class="text-xs font-semibold text-primary">Aturan Transisi Status:</p>
                            <button
                                @click="openAddRuleModal(dev)"
                                class="text-xs text-accent hover:underline"
                            >
                                + Aturan
                            </button>
                        </div>
                        <div v-if="dev.rules && dev.rules.length" class="space-y-1">
                            <div
                                v-for="r in dev.rules"
                                :key="r.id"
                                class="flex items-center justify-between p-2 rounded bg-surface border border-theme text-xs"
                            >
                                <div class="flex items-center gap-1.5">
                                    <span class="font-semibold text-primary">{{ r.from_status }}</span>
                                    <span class="text-muted">→</span>
                                    <span class="font-semibold text-accent">{{ r.to_status }}</span>
                                </div>
                                <button
                                    @click="deleteRule(dev, r)"
                                    class="text-red-500 hover:text-red-700 text-[11px]"
                                    title="Hapus aturan"
                                >
                                    ✕
                                </button>
                            </div>
                        </div>
                        <p v-else class="text-xs text-muted italic">Belum ada aturan scan untuk device ini.</p>
                    </div>

                    <!-- Actions -->
                    <div class="pt-3 border-t border-theme flex items-center justify-between gap-2">
                        <button
                            @click="toggleDeviceActive(dev)"
                            class="text-xs px-3 py-1.5 rounded-lg border border-theme hover:bg-surface-2 transition-colors"
                        >
                            {{ dev.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                        </button>
                        <div class="flex gap-1.5">
                            <button
                                @click="openSimulatorWithDevice(dev)"
                                class="btn-secondary text-xs py-1.5 px-2.5"
                                title="Uji scan perangkat ini"
                            >
                                🧪 Test
                            </button>
                            <button
                                @click="deleteDevice(dev)"
                                class="text-xs text-red-500 hover:bg-red-500/10 px-2 py-1.5 rounded transition-colors"
                                title="Hapus perangkat"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: SCAN MONITORING (LIVE LOGS) -->
        <div v-if="activeTab === 'logs'" class="space-y-4">
            <div class="card overflow-hidden">
                <div class="p-4 border-b border-theme flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <p class="font-semibold text-sm text-primary">Riwayat Pemindaian QR Scanner</p>
                        <p class="text-xs text-muted">Seluruh event yang dikirimkan kamera dan diproses oleh Laravel</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <select v-model="logFilterDevice" class="input-field text-xs py-1.5 w-auto">
                            <option value="">Semua Perangkat</option>
                            <option v-for="d in devices" :key="d.device_id" :value="d.device_id">
                                {{ d.device_name }} ({{ d.device_id }})
                            </option>
                        </select>
                        <select v-model="logFilterStatus" class="input-field text-xs py-1.5 w-auto">
                            <option value="">Semua Hasil</option>
                            <option value="valid">Sukses Saja</option>
                            <option value="invalid">Ditolak Saja</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-theme bg-surface-2">
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase">Waktu</th>
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase">Perangkat</th>
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase">Antrean</th>
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase">Customer</th>
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase">Transisi</th>
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase">Hasil</th>
                                <th class="text-left px-4 py-3 text-xs font-semibold text-muted uppercase">Keterangan / Alasan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-theme">
                            <tr
                                v-for="log in filteredLogs"
                                :key="log.id"
                                class="hover:bg-surface-2 transition-colors"
                            >
                                <td class="px-4 py-3 text-xs tabular text-muted whitespace-nowrap">
                                    {{ formatDate(log.scanned_at) }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-semibold text-xs text-primary">{{ log.device_id }}</span>
                                    <p class="text-[10px] text-muted">{{ log.device?.device_name || 'ESP32' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <span v-if="log.booking" class="font-bold tabular text-accent">
                                        {{ log.booking.queue_number }}
                                    </span>
                                    <span v-else class="text-xs text-muted">-</span>
                                </td>
                                <td class="px-4 py-3 text-xs text-primary">
                                    {{ log.booking?.user?.name || log.booking?.customerName || '-' }}
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <div v-if="log.to_status" class="flex items-center gap-1.5">
                                        <span class="text-muted">{{ log.from_status }}</span>
                                        <span>→</span>
                                        <span class="font-bold text-accent">{{ log.to_status }}</span>
                                    </div>
                                    <span v-else class="text-muted text-xs">{{ log.from_status || '-' }}</span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span
                                        v-if="log.is_valid"
                                        class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full font-semibold bg-green-500/10 text-green-600"
                                    >
                                        ✓ Diterima
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full font-semibold bg-red-500/10 text-red-600"
                                    >
                                        ✕ Ditolak
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-xs text-muted max-w-xs truncate" :title="log.rejection_reason || 'Scan diproses dan status diperbarui.'">
                                    {{ log.rejection_reason || 'Sukses' }}
                                </td>
                            </tr>
                            <tr v-if="filteredLogs.length === 0">
                                <td colspan="7" class="p-8 text-center text-sm text-muted">
                                    Belum ada log scan yang cocok dengan filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 3: SCAN SIMULATOR (TESTING FITUR TANPA ESP32-CAM) -->
        <div v-if="activeTab === 'simulator'" class="space-y-4">
            <div class="card p-6 max-w-2xl mx-auto space-y-5 glow-cyan">
                <div>
                    <h2 class="text-lg font-bold text-primary">Simulator Pemindaian QR ESP32-CAM</h2>
                    <p class="text-xs text-muted mt-1">
                        Gunakan fitur ini untuk menguji respon sistem terhadap scan QR tanpa memerlukan hardware fisik ESP32-CAM.
                    </p>
                </div>

                <form @submit.prevent="runSimulation" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-muted mb-1.5">Pilih Perangkat Scanner *</label>
                        <select v-model="simForm.deviceId" class="input-field" required>
                            <option value="">-- Pilih Device --</option>
                            <option v-for="d in devices" :key="d.device_id" :value="d.device_id">
                                {{ d.device_name }} ({{ d.device_id }}) · 📍 {{ d.location }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-xs font-semibold text-muted">Pilih Antrean atau Masukkan QR Token *</label>
                            <span class="text-[11px] text-muted">Token format: MW1:...</span>
                        </div>
                        <select v-model="simForm.selectedBookingId" @change="onSimBookingChange" class="input-field mb-2">
                            <option value="">-- Pilih dari Antrean Aktif Hari Ini --</option>
                            <option
                                v-for="b in activeBookingsList"
                                :key="b.id"
                                :value="b.id"
                            >
                                {{ b.queue_number || b.queueNumber }} · Status: {{ b.status }} ({{ b.bike_model || b.bikeModel }})
                            </option>
                        </select>
                        <input
                            v-model="simForm.qrToken"
                            type="text"
                            class="input-field font-mono"
                            placeholder="MW1:UNIQUE_TOKEN..."
                            required
                        />
                    </div>

                    <div v-if="simResult" class="p-4 rounded-xl border" :class="simResult.success ? 'bg-green-500/10 border-green-500/30 text-green-700' : 'bg-red-500/10 border-red-500/30 text-red-700'">
                        <div class="flex items-center gap-2 font-bold text-sm">
                            <span>{{ simResult.success ? '✓ Scan Berhasil Divalidasi' : '✕ Scan Ditolak / Gagal' }}</span>
                        </div>
                        <p class="text-xs mt-1.5">{{ simResult.message }}</p>
                        <div v-if="simResult.booking" class="text-xs mt-2 font-mono">
                            Antrean: {{ simResult.booking.queue_number }} | Status Baru: <strong>{{ simResult.booking.status }}</strong>
                        </div>
                    </div>

                    <div class="pt-2">
                        <button
                            type="submit"
                            class="btn-primary w-full py-2.5 flex items-center justify-center gap-2"
                            :disabled="simulating"
                        >
                            <span v-if="simulating" class="animate-spin">⏳</span>
                            <span v-else>🚀 Eksekusi Simulasi Scan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: ADD DEVICE -->
        <Transition name="fade">
            <div v-if="showAddDeviceModal" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4" @click.self="showAddDeviceModal = false">
                <div class="card p-6 w-full max-w-md space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="font-bold text-lg text-primary">Tambah ESP32-CAM Baru</h3>
                        <button @click="showAddDeviceModal = false" class="text-muted hover:text-primary">✕</button>
                    </div>
                    <form @submit.prevent="submitAddDevice" class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-muted mb-1">Device ID *</label>
                            <input v-model="newDevice.device_id" type="text" class="input-field font-mono uppercase" placeholder="CAM-004" required />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-muted mb-1">Nama Perangkat *</label>
                            <input v-model="newDevice.device_name" type="text" class="input-field" placeholder="ESP32-CAM Bay 2" required />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-muted mb-1">Lokasi *</label>
                            <input v-model="newDevice.location" type="text" class="input-field" placeholder="Washing Bay 2" required />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-muted mb-1">MQTT Topic</label>
                            <input v-model="newDevice.mqtt_topic" type="text" class="input-field font-mono text-xs" :placeholder="`motowash/devices/${newDevice.device_id || 'CAM-XXX'}/scan`" />
                        </div>
                        <div class="pt-2 flex justify-end gap-2">
                            <button type="button" @click="showAddDeviceModal = false" class="btn-secondary text-xs">Batal</button>
                            <button type="submit" class="btn-primary text-xs">Simpan Perangkat</button>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>

        <!-- MODAL: ADD SCAN RULE -->
        <Transition name="fade">
            <div v-if="showAddRuleModal" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4" @click.self="showAddRuleModal = false">
                <div class="card p-6 w-full max-w-md space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="font-bold text-lg text-primary">Tambah Aturan Scan: {{ targetDeviceForRule?.device_id }}</h3>
                        <button @click="showAddRuleModal = false" class="text-muted hover:text-primary">✕</button>
                    </div>
                    <form @submit.prevent="submitAddRule" class="space-y-3">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-muted mb-1">Status Awal *</label>
                                <select v-model="newRule.from_status" class="input-field text-xs" required>
                                    <option value="menunggu">menunggu</option>
                                    <option value="dipanggil">dipanggil</option>
                                    <option value="proses">proses</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-muted mb-1">Status Tujuan *</label>
                                <select v-model="newRule.to_status" class="input-field text-xs" required>
                                    <option value="dipanggil">dipanggil</option>
                                    <option value="proses">proses</option>
                                    <option value="selesai">selesai</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-muted mb-1">Pesan Sukses</label>
                            <input v-model="newRule.success_message" type="text" class="input-field text-xs" placeholder="Pencucian motor dimulai!" />
                        </div>
                        <div class="pt-2 flex justify-end gap-2">
                            <button type="button" @click="showAddRuleModal = false" class="btn-secondary text-xs">Batal</button>
                            <button type="submit" class="btn-primary text-xs">Simpan Aturan</button>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import { useAppStore } from '@/stores/app';
import {
    CpuChipIcon,
    QueueListIcon,
    ArrowPathIcon,
    PlusIcon,
    PlayIcon,
} from '@heroicons/vue/24/outline';

const store = useAppStore();
const activeTab = ref('devices');
const loading = ref(false);
const simulating = ref(false);

const devices = ref([]);
const scanLogs = ref([]);
const logFilterDevice = ref('');
const logFilterStatus = ref('');

const showAddDeviceModal = ref(false);
const showAddRuleModal = ref(false);
const targetDeviceForRule = ref(null);

const newDevice = reactive({
    device_id: '',
    device_name: '',
    location: '',
    mqtt_topic: '',
});

const newRule = reactive({
    from_status: 'menunggu',
    to_status: 'dipanggil',
    success_message: '',
});

const simForm = reactive({
    deviceId: 'CAM-001',
    selectedBookingId: '',
    qrToken: '',
});
const simResult = ref(null);

let pollInterval;

const tabs = computed(() => [
    { id: 'devices', label: 'Perangkat ESP32', icon: CpuChipIcon, badge: devices.value.length },
    { id: 'logs', label: 'Monitoring Scan', icon: QueueListIcon, badge: scanLogs.value.length },
    { id: 'simulator', label: 'Simulator Scan', icon: PlayIcon },
]);

const onlineDevicesCount = computed(() => devices.value.filter(d => d.status === 'online').length);
const activeDevicesCount = computed(() => devices.value.filter(d => d.is_active).length);
const totalScansCount = computed(() => scanLogs.value.length);
const successfulScansCount = computed(() => scanLogs.value.filter(l => l.is_valid).length);
const rejectedScansCount = computed(() => scanLogs.value.filter(l => !l.is_valid).length);
const scanSuccessRate = computed(() => {
    if (!scanLogs.value.length) return 100;
    return Math.round((successfulScansCount.value / scanLogs.value.length) * 100);
});

const filteredLogs = computed(() => {
    return scanLogs.value.filter(l => {
        if (logFilterDevice.value && l.device_id !== logFilterDevice.value) return false;
        if (logFilterStatus.value === 'valid' && !l.is_valid) return false;
        if (logFilterStatus.value === 'invalid' && l.is_valid) return false;
        return true;
    });
});

const activeBookingsList = computed(() => {
    return store.tasks.filter(t => ['menunggu', 'dipanggil', 'proses'].includes(t.status));
});

function onSimBookingChange() {
    const booking = store.tasks.find(t => t.id == simForm.selectedBookingId);
    if (booking) {
        simForm.qrToken = booking.qr_token || booking.qrToken || ('MW1:' + booking.queueNumber);
    }
}

function formatDate(dateStr) {
    if (!dateStr) return 'Belum pernah';
    const d = new Date(dateStr);
    return d.toLocaleString('id-ID', {
        hour: '2-digit', minute: '2-digit', second: '2-digit',
        day: 'numeric', month: 'short'
    });
}

async function fetchData() {
    loading.value = true;
    try {
        if (window.axios && store.token) {
            window.axios.defaults.headers.common['Authorization'] = `Bearer ${store.token}`;
            const [devRes, logRes] = await Promise.all([
                window.axios.get('/admin/devices'),
                window.axios.get('/admin/scan-logs?per_page=50'),
            ]);
            devices.value = devRes.data;
            scanLogs.value = logRes.data.data || logRes.data;
        }
        await store.fetchTasks();
    } catch (err) {
        console.warn('Gagal memuat data IoT dari backend:', err);
    } finally {
        loading.value = false;
    }
}

async function toggleDeviceActive(dev) {
    try {
        const nextActive = !dev.is_active;
        await window.axios.patch(`/admin/devices/${dev.id}`, {
            is_active: nextActive,
            status: nextActive ? dev.status : 'disabled',
        });
        dev.is_active = nextActive;
    } catch (err) {
        alert('Gagal memperbarui status aktif perangkat.');
    }
}

async function submitAddDevice() {
    try {
        const res = await window.axios.post('/admin/devices', {
            device_id: newDevice.device_id,
            device_name: newDevice.device_name,
            location: newDevice.location,
            mqtt_topic: newDevice.mqtt_topic || `motowash/devices/${newDevice.device_id}/scan`,
        });
        devices.value.unshift(res.data);
        showAddDeviceModal.value = false;
        Object.assign(newDevice, { device_id: '', device_name: '', location: '', mqtt_topic: '' });
    } catch (err) {
        alert(err.response?.data?.message || 'Gagal menambahkan perangkat.');
    }
}

async function deleteDevice(dev) {
    if (!confirm(`Hapus perangkat ${dev.device_name} (${dev.device_id})?`)) return;
    try {
        await window.axios.delete(`/admin/devices/${dev.id}`);
        devices.value = devices.value.filter(d => d.id !== dev.id);
    } catch (err) {
        alert('Gagal menghapus perangkat.');
    }
}

function openAddRuleModal(dev) {
    targetDeviceForRule.value = dev;
    showAddRuleModal.value = true;
}

async function submitAddRule() {
    if (!targetDeviceForRule.value) return;
    try {
        const res = await window.axios.post(`/admin/devices/${targetDeviceForRule.value.id}/rules`, {
            from_status: newRule.from_status,
            to_status: newRule.to_status,
            success_message: newRule.success_message,
        });

        if (!targetDeviceForRule.value.rules) targetDeviceForRule.value.rules = [];
        const existingIdx = targetDeviceForRule.value.rules.findIndex(r => r.from_status === newRule.from_status);
        if (existingIdx >= 0) {
            targetDeviceForRule.value.rules[existingIdx] = res.data;
        } else {
            targetDeviceForRule.value.rules.push(res.data);
        }

        showAddRuleModal.value = false;
    } catch (err) {
        alert(err.response?.data?.message || 'Gagal menambahkan aturan.');
    }
}

async function deleteRule(dev, rule) {
    if (!confirm(`Hapus aturan ${rule.from_status} → ${rule.to_status}?`)) return;
    try {
        await window.axios.delete(`/admin/devices/${dev.id}/rules/${rule.id}`);
        dev.rules = dev.rules.filter(r => r.id !== rule.id);
    } catch (err) {
        alert('Gagal menghapus aturan.');
    }
}

function openSimulatorWithDevice(dev) {
    simForm.deviceId = dev.device_id;
    activeTab.value = 'simulator';
}

async function runSimulation() {
    simulating.value = true;
    simResult.value = null;
    try {
        const res = await window.axios.post('/admin/simulate-scan', {
            device_id: simForm.deviceId,
            qr_token: simForm.qrToken.trim(),
        });
        simResult.value = res.data;
        await fetchData();
    } catch (err) {
        simResult.value = err.response?.data || { success: false, message: 'Gagal mengeksekusi simulasi scan.' };
        await fetchData();
    } finally {
        simulating.value = false;
    }
}

onMounted(() => {
    fetchData();
    pollInterval = setInterval(fetchData, 8000);
});

onUnmounted(() => {
    if (pollInterval) clearInterval(pollInterval);
});
</script>
