import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { authApi, bookingApi, queueApi } from '@/services/api';

export const useAppStore = defineStore('app', () => {
    // ── State ──
    const theme = ref('light');
    const currentRole = ref(localStorage.getItem('motowash_role') || 'customer');
    const soundEnabled = ref(localStorage.getItem('motowash_sound') !== 'false');
    const sidebarOpen = ref(true);
    const tasks = ref([]);
    const vehicles = ref(JSON.parse(localStorage.getItem('motowash_vehicles') || '[]'));
    const washTimers = ref({});
    const user = ref(JSON.parse(localStorage.getItem('motowash_user') || 'null'));
    const token = ref(localStorage.getItem('motowash_token') || null);
    const activeQueue = ref(null);
    const queueCall = ref(readQueueCall());
    const loading = ref(false);

    // ── Computed ──
    const tasksByStatus = computed(() => ({
        menunggu: tasks.value.filter(t => t.status === 'menunggu'),
        proses: tasks.value.filter(t => t.status === 'proses'),
        selesai: tasks.value.filter(t => t.status === 'selesai'),
        dilewati: tasks.value.filter(t => t.status === 'dilewati'),
    }));

    const myQueue = computed(() => {
        if (!user.value) return null;
        return tasks.value.find(t =>
            t.user_id === user.value.id && t.status !== 'selesai' && t.status !== 'dilewati'
        ) || null;
    });

    const myBookings = computed(() => {
        if (!user.value) return [];
        return tasks.value
            .filter(task => task.user_id === user.value.id)
            .sort((a, b) => new Date(b.created_at) - new Date(a.created_at));
    });

    const myVehicles = computed(() => {
        if (!user.value) return [];
        return vehicles.value.filter(vehicle => vehicle.ownerEmail === user.value.email);
    });

    const queueCallForCurrentUser = computed(() => {
        if (!queueCall.value || !user.value) return null;
        // Match by user name (from queue call) or user_id
        if (queueCall.value.customerName !== user.value.name) return null;
        if (Date.now() - queueCall.value.calledAt > 10000) return null;
        return queueCall.value;
    });

    const stats = computed(() => ({
        total: tasks.value.length,
        menunggu: tasks.value.filter(t => t.status === 'menunggu').length,
        proses: tasks.value.filter(t => t.status === 'proses').length,
        selesai: tasks.value.filter(t => t.status === 'selesai').length,
        pendapatan: tasks.value
            .filter(t => t.status === 'selesai')
            .reduce((sum, task) => sum + (task.service_type === 'Service Motor' ? 10000 : 15000), 0),
    }));

    const nextWaitingTask = computed(() => [...tasks.value]
        .filter(task => task.status === 'menunggu')
        .sort((a, b) =>
            (a.scheduled_time || '').localeCompare(b.scheduled_time || '') ||
            new Date(a.created_at) - new Date(b.created_at)
        )[0] || null);

    // ── API Actions ──

    // Fetch all bookings (live queue) from server
    async function fetchTasks() {
        try {
            loading.value = true;
            const { data } = await queueApi.live();
            tasks.value = normalizeBookings(data);
        } catch (e) {
            console.error('Failed to fetch tasks:', e);
        } finally {
            loading.value = false;
        }
    }

    // Fetch my bookings only (for customer view)
    async function fetchMyBookings() {
        try {
            const { data } = await bookingApi.list();
            // Merge into tasks (avoid duplicates)
            const existingIds = new Set(tasks.value.map(t => t.id));
            const newTasks = normalizeBookings(data).filter(t => !existingIds.has(t.id));
            tasks.value = [...tasks.value, ...newTasks];
        } catch (e) {
            console.error('Failed to fetch bookings:', e);
        }
    }

    // Fetch stats from server
    async function fetchStats() {
        try {
            const { data } = await queueApi.stats();
            return data;
        } catch (e) {
            console.error('Failed to fetch stats:', e);
            return null;
        }
    }

    // Normalize booking data from API (snake_case) to consistent format
    function normalizeBookings(data) {
        return data.map(b => ({
            ...b,
            // Provide camelCase aliases used by frontend views
            queueNumber: b.queue_number,
            customerName: b.user?.name || b.customer_name || 'Unknown',
            bikeModel: b.bike_model,
            platNomor: b.plat_nomor,
            scheduledTime: b.scheduled_time,
            serviceType: b.service_type,
            washerName: b.washer_name,
            startedAt: b.started_at,
            finishedAt: b.finished_at,
            createdAt: b.created_at,
            skipReason: b.skip_reason,
        }));
    }

    // Auth
    async function loginUser(email, password) {
        const { data } = await authApi.login({ email, password });
        setAuth(data.user, data.token);
        return data;
    }

    async function registerUser(name, email, password) {
        const { data } = await authApi.register({ name, email, password });
        setAuth(data.user, data.token);
        return data;
    }

    async function logoutUser() {
        try {
            await authApi.logout();
        } catch (e) {
            // Ignore errors (token may already be invalid)
        }
        logout();
    }

    // Bookings
    async function createBooking(bookingData) {
        const payload = {
            bike_model: bookingData.bikeModel,
            plat_nomor: bookingData.platNomor,
            scheduled_time: bookingData.scheduledTime,
            location: bookingData.location,
            service_type: bookingData.serviceType,
            notes: bookingData.notes || null,
        };

        const { data } = await bookingApi.create(payload);
        const [normalized] = normalizeBookings([data]);
        tasks.value.push(normalized);
        playSound('booking');
        return normalized;
    }

    async function startWash(taskId, washerName) {
        try {
            const { data } = await bookingApi.startWash(taskId);
            const task = tasks.value.find(t => t.id === taskId);
            if (task) {
                Object.assign(task, {
                    status: 'proses',
                    washer_name: data.washer_name,
                    washerName: data.washer_name,
                    started_at: data.started_at,
                    startedAt: data.started_at,
                });
            }
            playSound('start');
        } catch (e) {
            console.error('Failed to start wash:', e);
            throw e;
        }
    }

    async function finishWash(taskId) {
        try {
            const { data } = await bookingApi.finishWash(taskId);
            const task = tasks.value.find(t => t.id === taskId);
            if (task) {
                Object.assign(task, {
                    status: 'selesai',
                    finished_at: data.finished_at,
                    finishedAt: data.finished_at,
                });
            }
            playSound('done');
        } catch (e) {
            console.error('Failed to finish wash:', e);
            throw e;
        }
    }

    async function callNextQueue() {
        try {
            const { data } = await queueApi.callNext();
            const booking = data.booking;
            activeQueue.value = data.called;
            queueCall.value = {
                queueNumber: data.called,
                customerName: booking.user?.name || booking.customer_name,
                location: booking.location,
                calledAt: Date.now(),
            };
            localStorage.setItem('motowash_queue_call', JSON.stringify(queueCall.value));
            playSound('call');
            setTimeout(() => { activeQueue.value = null; }, 5000);
            return queueCall.value;
        } catch (e) {
            console.error('Failed to call next:', e);
            return null;
        }
    }

    async function skipTask(taskId, reason) {
        try {
            const { data } = await queueApi.skip(taskId, reason);
            const task = tasks.value.find(t => t.id === taskId);
            if (task) {
                Object.assign(task, {
                    status: 'dilewati',
                    skip_reason: data.skip_reason,
                    skipReason: data.skip_reason,
                });
            }
            return task;
        } catch (e) {
            console.error('Failed to skip task:', e);
            throw e;
        }
    }

    // Check if a task can be started (must be first in queue of same service type)
    function canStartTask(taskId) {
        const task = tasks.value.find(item => item.id === taskId);
        if (!task || task.status !== 'menunggu') return false;

        return tasks.value
            .filter(item => item.status === 'menunggu' && item.service_type === task.service_type)
            .sort((a, b) =>
                (a.scheduled_time || '').localeCompare(b.scheduled_time || '') ||
                new Date(a.created_at) - new Date(b.created_at)
            )[0]?.id === taskId;
    }

    // ── Local-only actions ──

    function setRole(role) {
        currentRole.value = role;
        localStorage.setItem('motowash_role', role);
    }

    function toggleSound() {
        soundEnabled.value = !soundEnabled.value;
        localStorage.setItem('motowash_sound', soundEnabled.value);
    }

    function toggleSidebar() {
        sidebarOpen.value = !sidebarOpen.value;
    }

    function addVehicle(vehicleData) {
        const vehicle = {
            id: Date.now(),
            ownerEmail: user.value?.email,
            ...vehicleData,
        };
        vehicles.value.push(vehicle);
        localStorage.setItem('motowash_vehicles', JSON.stringify(vehicles.value));
        return vehicle;
    }

    function removeVehicle(vehicleId) {
        vehicles.value = vehicles.value.filter(vehicle => vehicle.id !== vehicleId);
        localStorage.setItem('motowash_vehicles', JSON.stringify(vehicles.value));
    }

    function setAuth(userData, authToken) {
        user.value = userData;
        token.value = authToken;
        localStorage.setItem('motowash_user', JSON.stringify(userData));
        localStorage.setItem('motowash_token', authToken);
        currentRole.value = userData.role || 'customer';
        localStorage.setItem('motowash_role', currentRole.value);
    }

    function logout() {
        user.value = null;
        token.value = null;
        tasks.value = [];
        localStorage.removeItem('motowash_user');
        localStorage.removeItem('motowash_token');
        localStorage.removeItem('motowash_role');
    }

    function syncQueueCall() {
        queueCall.value = readQueueCall();
    }

    function playSound(type) {
        if (!soundEnabled.value) return;
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const sounds = {
                booking: { freq: 523, dur: 0.2, type: 'sine' },
                start: { freq: 659, dur: 0.3, type: 'sine' },
                done: { freq: [523, 659, 784], dur: 0.15, type: 'sine' },
                call: { freq: [784, 659, 523, 659, 784], dur: 0.1, type: 'square' },
            };

            const sound = sounds[type] || sounds.booking;
            const freqs = Array.isArray(sound.freq) ? sound.freq : [sound.freq];

            let time = ctx.currentTime;
            freqs.forEach(freq => {
                const o = ctx.createOscillator();
                const g = ctx.createGain();
                o.connect(g);
                g.connect(ctx.destination);
                o.frequency.value = freq;
                o.type = sound.type;
                g.gain.setValueAtTime(0.3, time);
                g.gain.exponentialRampToValueAtTime(0.001, time + sound.dur);
                o.start(time);
                o.stop(time + sound.dur);
                time += sound.dur;
            });
        } catch (e) {
            // Audio not available
        }
    }

    function initTheme() {
        theme.value = 'light';
        localStorage.setItem('motowash_theme', 'light');
        document.documentElement.classList.remove('dark');
    }

    window.addEventListener('storage', event => {
        if (event.key === 'motowash_queue_call') syncQueueCall();
    });

    return {
        // State
        theme, currentRole, soundEnabled, sidebarOpen,
        tasks, washTimers, vehicles, user, token, activeQueue, queueCall, loading,
        // Computed
        tasksByStatus, myQueue, myBookings, myVehicles, stats, queueCallForCurrentUser, nextWaitingTask,
        // API Actions
        fetchTasks, fetchMyBookings, fetchStats,
        loginUser, registerUser, logoutUser,
        createBooking, startWash, finishWash, callNextQueue, skipTask,
        canStartTask,
        // Local Actions
        setRole, toggleSound, toggleSidebar,
        addVehicle, removeVehicle,
        setAuth, logout, syncQueueCall, playSound, initTheme,
    };
});

function readQueueCall() {
    const storedCall = JSON.parse(localStorage.getItem('motowash_queue_call') || 'null');
    if (!storedCall || Date.now() - storedCall.calledAt > 10000) return null;
    return storedCall;
}
