import { defineStore } from 'pinia';
import { ref, computed } from 'vue';

const SAMPLE_TASKS = [
    {
        id: 1,
        queueNumber: 'C-01',
        customerName: 'Budi Santoso',
        bikeModel: 'Honda Vario 125',
        platNomor: 'B 1234 XY',
        location: 'Parkir Depan Kantin',
        scheduledTime: '09:00',
        serviceType: 'Cuci Motor',
        status: 'selesai',
        washerName: 'Agus',
        createdAt: new Date(Date.now() - 3600000).toISOString(),
    },
    {
        id: 2,
        queueNumber: 'C-02',
        customerName: 'Siti Rahayu',
        bikeModel: 'Yamaha NMAX',
        platNomor: 'D 5678 AB',
        location: 'Parkir Basement B2',
        scheduledTime: '10:00',
        serviceType: 'Cuci Motor',
        status: 'proses',
        washerName: 'Budi',
        createdAt: new Date(Date.now() - 1800000).toISOString(),
        startedAt: new Date(Date.now() - 900000).toISOString(),
    },
    {
        id: 3,
        queueNumber: 'C-03',
        customerName: 'Rizky Pratama',
        bikeModel: 'Honda PCX 160',
        platNomor: 'F 9012 CD',
        location: 'Parkir Timur Lt. 2',
        scheduledTime: '10:30',
        serviceType: 'Cuci Motor',
        status: 'menunggu',
        washerName: null,
        createdAt: new Date(Date.now() - 600000).toISOString(),
    },
    {
        id: 4,
        queueNumber: 'C-04',
        customerName: 'Dewi Lestari',
        bikeModel: 'Yamaha Aerox 155',
        platNomor: 'B 3456 EF',
        location: 'Parkir Depan Kantin',
        scheduledTime: '11:00',
        serviceType: 'Cuci Motor',
        status: 'menunggu',
        washerName: null,
        createdAt: new Date(Date.now() - 300000).toISOString(),
    },
    {
        id: 5,
        queueNumber: 'C-05',
        customerName: 'Andi Kurniawan',
        bikeModel: 'Kawasaki Ninja 250',
        platNomor: 'AB 7890 GH',
        location: 'Parkir Selatan',
        scheduledTime: '11:30',
        serviceType: 'Cuci Motor',
        status: 'menunggu',
        washerName: null,
        createdAt: new Date().toISOString(),
    },
    {
        id: 6,
        queueNumber: 'S-01',
        customerName: 'Fajar Nugraha',
        bikeModel: 'Honda Beat Street',
        platNomor: 'B 2468 KLM',
        location: 'Parkir Basement B1',
        scheduledTime: '11:00',
        serviceType: 'Service Motor',
        notes: 'Motor sulit menyala dan terdengar bunyi dari bagian CVT.',
        status: 'menunggu',
        washerName: null,
        createdAt: new Date(Date.now() - 240000).toISOString(),
    },
    {
        id: 7,
        queueNumber: 'S-02',
        customerName: 'Nadia Putri',
        bikeModel: 'Yamaha NMAX',
        platNomor: 'D 1357 QRS',
        location: 'Parkir Timur Lt. 1',
        scheduledTime: '11:30',
        serviceType: 'Service Motor',
        notes: 'Mohon cek rem depan dan kondisi oli mesin.',
        status: 'menunggu',
        washerName: null,
        createdAt: new Date(Date.now() - 120000).toISOString(),
    },
    {
        id: 8,
        queueNumber: 'S-03',
        customerName: 'Rangga Saputra',
        bikeModel: 'Suzuki Satria F150',
        platNomor: 'F 8642 TUV',
        location: 'Parkir Selatan',
        scheduledTime: '12:00',
        serviceType: 'Service Motor',
        notes: 'Rantai terasa kendur dan minta pemeriksaan gear set.',
        status: 'proses',
        washerName: 'Agus',
        createdAt: new Date(Date.now() - 1500000).toISOString(),
        startedAt: new Date(Date.now() - 600000).toISOString(),
    },
];

export function normalizeBooking(b) {
    if (!b) return null;
    return {
        id: b.id,
        user_id: b.user_id,
        queueNumber: b.queue_number || b.queueNumber,
        queue_number: b.queue_number || b.queueNumber,
        qrToken: b.qr_token || b.qrToken,
        qr_token: b.qr_token || b.qrToken,
        qr_token_expires_at: b.qr_token_expires_at,
        customerName: b.user?.name || b.customerName || (b.user_id ? `Customer #${b.user_id}` : 'Customer'),
        user: b.user,
        bikeModel: b.bike_model || b.bikeModel,
        platNomor: b.plat_nomor || b.platNomor,
        location: b.location,
        scheduledTime: b.scheduled_time || b.scheduledTime,
        serviceType: b.service_type || b.serviceType,
        notes: b.notes,
        status: b.status,
        skipReason: b.skip_reason || b.skipReason,
        washerName: b.washer_name || b.washerName,
        vehicleType: b.vehicle_type || b.vehicleType || 'motor',
        paymentMethod: b.payment_method || b.paymentMethod || null,
        paymentStatus: b.payment_status || b.paymentStatus || 'unpaid',
        paymentAmount: b.payment_amount || b.paymentAmount || 15000,
        paymentProof: b.payment_proof || b.paymentProof || null,
        paymentRejectionReason: b.payment_rejection_reason || b.paymentRejectionReason || null,
        barcodeActive: Boolean(b.barcode_active ?? b.barcodeActive),
        paidAt: b.paid_at || b.paidAt || null,
        createdAt: b.created_at || b.createdAt || new Date().toISOString(),
        startedAt: b.started_at || b.startedAt,
        finishedAt: b.finished_at || b.finishedAt,
    };
}

export const useAppStore = defineStore('app', () => {
    // State
    const theme = ref('light');
    const currentRole = ref(localStorage.getItem('motowash_role') || 'customer');
    const soundEnabled = ref(localStorage.getItem('motowash_sound') !== 'false');
    const sidebarOpen = ref(true);
    const tasks = ref(SAMPLE_TASKS.map(normalizeBooking));
    const vehicles = ref(JSON.parse(localStorage.getItem('motowash_vehicles') || '[]'));
    const nextQueueNum = ref(6);
    const nextServiceQueueNum = ref(1);
    const washTimers = ref({});
    const user = ref(JSON.parse(localStorage.getItem('motowash_user') || 'null'));
    const token = ref(localStorage.getItem('motowash_token') || null);
    const activeQueue = ref(null);
    const queueCall = ref(readQueueCall());

    // Computed
    const tasksByStatus = computed(() => ({
        menunggu: tasks.value.filter(t => t.status === 'menunggu'),
        dipanggil: tasks.value.filter(t => t.status === 'dipanggil'),
        proses: tasks.value.filter(t => t.status === 'proses'),
        selesai: tasks.value.filter(t => t.status === 'selesai'),
        dilewati: tasks.value.filter(t => t.status === 'dilewati'),
    }));

    const myQueue = computed(() => {
        if (!user.value) return null;
        return tasks.value.find(t => (t.customerName === user.value.name || (user.value.id && t.user_id === user.value.id)) && !['selesai', 'dilewati'].includes(t.status)) || null;
    });

    const myBookings = computed(() => {
        if (!user.value) return [];
        return tasks.value
            .filter(task => (user.value.id && task.user_id === user.value.id) || task.customerName === user.value.name)
            .sort((a, b) => new Date(b.createdAt) - new Date(a.createdAt));
    });

    const myVehicles = computed(() => {
        if (!user.value) return [];
        return vehicles.value.filter(vehicle => vehicle.ownerEmail === user.value.email);
    });

    const queueCallForCurrentUser = computed(() => {
        if (!queueCall.value || !user.value || queueCall.value.customerName !== user.value.name) return null;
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
            .reduce((sum, task) => sum + Number(task.paymentAmount || 15000), 0),
    }));

    // Actions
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

    async function fetchTasks() {
        if (!token.value || token.value.startsWith('demo-token-') || !window.axios) return;
        try {
            window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
            const endpoint = (currentRole.value === 'customer') ? '/bookings' : '/queue/live';
            const res = await window.axios.get(endpoint);
            if (Array.isArray(res.data)) {
                tasks.value = res.data.map(normalizeBooking);
            }
        } catch (err) {
            console.warn('Gagal fetch antrean dari server:', err);
        }
    }

    async function createBooking(bookingData) {
        const priceMap = {
            motor: { 'Cuci Biasa': 15000, Steam: 25000, Detailing: 50000 },
            mobil: { 'Cuci Biasa': 40000, Steam: 60000, Detailing: 120000 },
        };
        const vType = bookingData.vehicleType || 'motor';
        const sType = bookingData.serviceType || 'Cuci Biasa';
        const amount = priceMap[vType]?.[sType] ?? 15000;

        if (token.value && !token.value.startsWith('demo-token-') && window.axios) {
            window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
            const res = await window.axios.post('/bookings', {
                vehicle_type: vType,
                bike_model: bookingData.bikeModel,
                plat_nomor: bookingData.platNomor,
                scheduled_time: bookingData.scheduledTime,
                location: bookingData.location || 'MotoWash Station',
                service_type: sType,
                notes: bookingData.notes || null,
            });
            const normalized = normalizeBooking(res.data);
            tasks.value.unshift(normalized);
            playSound('booking');
            return normalized;
        }

        // Offline / demo fallback
        const existingMax = tasks.value
            .map(t => parseInt(String(t.queueNumber || '').replace(/^C-/i, ''), 10))
            .filter(n => !Number.isNaN(n))
            .reduce((m, n) => Math.max(m, n), 0);
        const nextNum = Math.max(nextQueueNum.value, existingMax + 1);
        const queueNum = `C-${String(nextNum).padStart(2, '0')}`;
        const mockToken = 'MW1:' + Math.random().toString(36).substring(2, 10).toUpperCase() + Date.now().toString(36).toUpperCase();
        const newTask = normalizeBooking({
            id: Date.now(),
            user_id: user.value?.id || null,
            vehicle_type: vType,
            queue_number: queueNum,
            qr_token: mockToken,
            customerName: user.value?.name || bookingData.customerName || 'Customer',
            bike_model: bookingData.bikeModel,
            plat_nomor: bookingData.platNomor,
            location: bookingData.location || 'MotoWash Station',
            scheduled_time: bookingData.scheduledTime,
            service_type: sType,
            notes: bookingData.notes,
            status: 'menunggu',
            payment_status: 'unpaid',
            payment_amount: amount,
            barcode_active: false,
            washer_name: null,
            created_at: new Date().toISOString(),
        });
        tasks.value.unshift(newTask);
        nextQueueNum.value = nextNum + 1;
        playSound('booking');
        return newTask;
    }

    async function startWash(taskId, washerName) {
        const task = tasks.value.find(t => t.id === taskId);
        if (task && (task.status === 'menunggu' || task.status === 'dipanggil') && !canStartTask(taskId)) return;

        if (token.value && window.axios) {
            try {
                window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
                await window.axios.patch(`/bookings/${taskId}/start`);
            } catch (err) {
                console.warn('API start wash gagal:', err);
            }
        }

        if (task) {
            task.status = 'proses';
            task.washerName = washerName || user.value?.name;
            task.startedAt = new Date().toISOString();
            washTimers.value[taskId] = {
                startTime: Date.now(),
                elapsed: 0,
            };
            playSound('start');
        }
    }

    async function finishWash(taskId) {
        const task = tasks.value.find(t => t.id === taskId);
        if (token.value && window.axios) {
            try {
                window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
                await window.axios.patch(`/bookings/${taskId}/finish`);
            } catch (err) {
                console.warn('API finish wash gagal:', err);
            }
        }
        if (task) {
            task.status = 'selesai';
            task.finishedAt = new Date().toISOString();
            delete washTimers.value[taskId];
            playSound('done');
        }
    }

    async function callNextQueue() {
        if (token.value && window.axios) {
            try {
                window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
                const res = await window.axios.post('/queue/call-next');
                if (res.data?.booking) {
                    const next = normalizeBooking(res.data.booking);
                    const localIdx = tasks.value.findIndex(t => t.id === next.id);
                    if (localIdx >= 0) {
                        tasks.value[localIdx].status = 'dipanggil';
                    }
                    activeQueue.value = next.queueNumber;
                    queueCall.value = {
                        queueNumber: next.queueNumber,
                        customerName: next.customerName,
                        location: next.location,
                        calledAt: Date.now(),
                    };
                    localStorage.setItem('motowash_queue_call', JSON.stringify(queueCall.value));
                    playSound('call');
                    setTimeout(() => { activeQueue.value = null; }, 5000);
                    return next;
                }
            } catch (err) {
                console.warn('API call next gagal, fallback ke local:', err);
            }
        }

        const next = nextWaitingTask.value;
        if (next) {
            next.status = 'dipanggil';
            activeQueue.value = next.queueNumber;
            queueCall.value = {
                queueNumber: next.queueNumber,
                customerName: next.customerName,
                location: next.location,
                calledAt: Date.now(),
            };
            localStorage.setItem('motowash_queue_call', JSON.stringify(queueCall.value));
            playSound('call');
            setTimeout(() => { activeQueue.value = null; }, 5000);
        }
        return next;
    }

    function syncQueueCall() {
        queueCall.value = readQueueCall();
    }

    const nextWaitingTask = computed(() => [...tasks.value]
        .filter(task => task.status === 'menunggu')
        .sort((a, b) => a.scheduledTime.localeCompare(b.scheduledTime) || new Date(a.createdAt) - new Date(b.createdAt))[0] || null);

    async function skipTask(taskId, reason) {
        const task = tasks.value.find(item => item.id === taskId);
        if (task && (task.status === 'menunggu' || task.status === 'dipanggil') && reason?.trim()) {
            if (token.value && window.axios) {
                try {
                    window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
                    await window.axios.post(`/queue/${taskId}/skip`, { reason: reason.trim() });
                } catch (err) {
                    console.warn('API skip antrean gagal:', err);
                }
            }
            task.status = 'dilewati';
            task.skipReason = reason.trim();
            return task;
        }

        return null;
    }

    function canStartTask(taskId) {
        const task = tasks.value.find(item => item.id === taskId);

        if (!task || (task.status !== 'menunggu' && task.status !== 'dipanggil')) return false;

        return tasks.value
            .filter(item => (item.status === 'menunggu' || item.status === 'dipanggil') && item.serviceType === task.serviceType)
            .sort((a, b) => a.scheduledTime.localeCompare(b.scheduledTime) || new Date(a.createdAt) - new Date(b.createdAt))[0]?.id === taskId;
    }

    function setAuth(userData, authToken) {
        user.value = userData;
        token.value = authToken;
        localStorage.setItem('motowash_user', JSON.stringify(userData));
        localStorage.setItem('motowash_token', authToken);
        currentRole.value = userData.role || 'customer';
        localStorage.setItem('motowash_role', currentRole.value);
        if (authToken && window.axios) {
            window.axios.defaults.headers.common['Authorization'] = `Bearer ${authToken}`;
        }
    }

    function logout() {
        if (token.value && window.axios) {
            window.axios.post('/logout').catch(() => {});
            delete window.axios.defaults.headers.common['Authorization'];
        }
        user.value = null;
        token.value = null;
        localStorage.removeItem('motowash_user');
        localStorage.removeItem('motowash_token');
    }

    function playSound(type) {
        if (!soundEnabled.value) return;
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.connect(gain);
        gain.connect(ctx.destination);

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
    }

    function initTheme() {
        theme.value = 'light';
        localStorage.setItem('motowash_theme', 'light');
        document.documentElement.classList.remove('dark');
    }

    window.addEventListener('storage', event => {
        if (event.key === 'motowash_queue_call') syncQueueCall();
    });

    async function payBooking(taskId, method) {
        const task = tasks.value.find(t => t.id === taskId);
        if (token.value && window.axios) {
            try {
                window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
                const res = await window.axios.post(`/bookings/${taskId}/pay`, { payment_method: method });
                if (res.data) {
                    const normalized = normalizeBooking(res.data);
                    const idx = tasks.value.findIndex(t => t.id === taskId);
                    if (idx >= 0) tasks.value[idx] = normalized;
                    playSound('done');
                    return normalized;
                }
            } catch (err) {
                console.warn('API pay booking gagal, fallback lokal:', err);
            }
        }

        if (task) {
            task.paymentMethod = method;
            task.paymentStatus = (method === 'qris') ? 'paid' : 'unpaid';
            if (method === 'qris') task.paidAt = new Date().toISOString();
            playSound('done');
            return task;
        }
        return null;
    }

    async function uploadPaymentProof(taskId, proofInput) {
        const task = tasks.value.find(t => t.id === taskId);
        if (token.value && !token.value.startsWith('demo-token-') && window.axios) {
            window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
            let payload;
            let config = {};
            if (typeof File !== 'undefined' && proofInput instanceof File) {
                payload = new FormData();
                payload.append('proof', proofInput);
                config = { headers: { 'Content-Type': 'multipart/form-data' } };
            } else {
                payload = { proof: proofInput };
            }

            const res = await window.axios.post(`/bookings/${taskId}/upload-proof`, payload, config);
            if (res.data?.booking) {
                const normalized = normalizeBooking(res.data.booking);
                const idx = tasks.value.findIndex(t => t.id === taskId);
                if (idx >= 0) {
                    tasks.value[idx] = normalized;
                } else {
                    tasks.value.unshift(normalized);
                }
                playSound('done');
                return normalized;
            }
            return null;
        }

        if (task) {
            task.paymentProof = typeof proofInput === 'string' ? proofInput : URL.createObjectURL(proofInput);
            task.paymentMethod = 'qris';
            task.paymentStatus = 'pending_verification';
            task.barcodeActive = false;
            playSound('done');
            return task;
        }
        return null;
    }

    async function verifyPayment(taskId, isValid, rejectionReason = '') {
        const task = tasks.value.find(t => t.id === taskId);
        if (token.value && window.axios) {
            try {
                window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
                const res = await window.axios.post(`/bookings/${taskId}/verify-payment`, {
                    is_valid: isValid,
                    rejection_reason: rejectionReason,
                });
                if (res.data?.booking) {
                    const normalized = normalizeBooking(res.data.booking);
                    const idx = tasks.value.findIndex(t => t.id === taskId);
                    if (idx >= 0) tasks.value[idx] = normalized;
                    playSound(isValid ? 'done' : 'call');
                    return normalized;
                }
            } catch (err) {
                console.warn('API verify payment gagal, fallback lokal:', err);
            }
        }

        if (task) {
            if (isValid) {
                task.paymentStatus = 'paid';
                task.barcodeActive = true;
                task.paidAt = new Date().toISOString();
                task.paymentRejectionReason = null;
            } else {
                task.paymentStatus = 'rejected';
                task.barcodeActive = false;
                task.paymentRejectionReason = rejectionReason || 'Bukti pembayaran ditolak.';
            }
            playSound(isValid ? 'done' : 'call');
            return task;
        }
        return null;
    }

    async function completeWash(taskId) {
        const task = tasks.value.find(t => t.id === taskId);
        if (token.value && window.axios) {
            try {
                window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
                const res = await window.axios.patch(`/bookings/${taskId}/complete-wash`);
                if (res.data?.booking) {
                    const normalized = normalizeBooking(res.data.booking);
                    const idx = tasks.value.findIndex(t => t.id === taskId);
                    if (idx >= 0) tasks.value[idx] = normalized;
                    playSound('done');
                    return normalized;
                }
            } catch (err) {
                console.warn('API complete wash gagal, fallback lokal:', err);
            }
        }

        if (task) {
            task.status = 'selesai';
            task.finishedAt = new Date().toISOString();
            playSound('done');
            return task;
        }
        return null;
    }

    async function confirmPayment(taskId) {
        const task = tasks.value.find(t => t.id === taskId);
        if (token.value && window.axios) {
            try {
                window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
                const res = await window.axios.patch(`/bookings/${taskId}/confirm-payment`);
                if (res.data) {
                    const normalized = normalizeBooking(res.data);
                    const idx = tasks.value.findIndex(t => t.id === taskId);
                    if (idx >= 0) tasks.value[idx] = normalized;
                    playSound('done');
                    return normalized;
                }
            } catch (err) {
                console.warn('API confirm payment gagal, fallback lokal:', err);
            }
        }

        if (task) {
            task.paymentMethod = 'cash';
            task.paymentStatus = 'paid';
            task.barcodeActive = true;
            task.paidAt = new Date().toISOString();
            playSound('done');
            return task;
        }
        return null;
    }

    async function checkInQueue(queueCode) {
        const trimmed = (queueCode || '').trim();
        if (!trimmed) return { success: false, message: 'Masukkan nomor antrean atau kode token.' };

        if (token.value && !token.value.startsWith('demo-token-') && window.axios) {
            try {
                window.axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`;
                const res = await window.axios.post('/queue/check-in', { queue_number: trimmed });
                if (res.data?.booking) {
                    const updated = normalizeBooking(res.data.booking);
                    const idx = tasks.value.findIndex(t => t.id === updated.id);
                    if (idx >= 0) {
                        tasks.value[idx] = updated;
                    } else {
                        tasks.value.unshift(updated);
                    }
                    playSound('call');
                    return { success: true, message: res.data.message, booking: updated };
                }
            } catch (err) {
                const errMsg = err.response?.data?.message || 'Check-in gagal. Periksa nomor antrean.';
                return { success: false, message: errMsg, booking: err.response?.data?.booking ? normalizeBooking(err.response.data.booking) : null };
            }
        }

        // Local fallback (demo mode)
        const localTask = tasks.value.find(t =>
            (t.queueNumber && t.queueNumber.toUpperCase() === trimmed.toUpperCase()) ||
            (t.qrToken && t.qrToken.toUpperCase() === trimmed.toUpperCase()) ||
            (t.qrToken && t.qrToken.toUpperCase().includes(trimmed.toUpperCase()))
        );

        if (!localTask) {
            return { success: false, message: `Nomor antrean '${trimmed}' tidak ditemukan.` };
        }

        if (!localTask.barcodeActive || localTask.paymentStatus !== 'paid') {
            return {
                success: false,
                message: `Scan Gagal: Pembayaran antrean ${localTask.queueNumber} belum disetujui admin! Barcode terkunci.`,
                booking: localTask,
            };
        }

        if (localTask.status === 'menunggu' || localTask.status === 'dipanggil') {
            localTask.status = 'proses';
            localTask.washerName = user.value?.name || 'Admin MotoWash';
            localTask.startedAt = new Date().toISOString();
            playSound('start');
            return { success: true, message: `Antrean ${localTask.queueNumber} berhasil diverifikasi & mulai dicuci!`, booking: localTask };
        }

        return { success: true, message: `Antrean ${localTask.queueNumber} berstatus: ${localTask.status}`, booking: localTask };
    }

    return {
        theme, currentRole, soundEnabled, sidebarOpen,
        tasks, nextQueueNum, washTimers, vehicles, user, token, activeQueue, queueCall,
        tasksByStatus, myQueue, myBookings, myVehicles, stats, queueCallForCurrentUser, nextWaitingTask,
        setRole, toggleSound, toggleSidebar,
        addVehicle, removeVehicle,
        createBooking, startWash, finishWash, callNextQueue, syncQueueCall, skipTask, canStartTask,
        payBooking, confirmPayment, checkInQueue,
        uploadPaymentProof, verifyPayment, completeWash,
        fetchTasks, setAuth, logout, playSound, initTheme,
    };
});

function readQueueCall() {
    const storedCall = JSON.parse(localStorage.getItem('motowash_queue_call') || 'null');

    if (!storedCall || Date.now() - storedCall.calledAt > 10000) return null;

    return storedCall;
}
