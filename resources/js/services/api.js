import axios from 'axios';

const api = axios.create({
    baseURL: '/api/v1',
    headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json',
        'Content-Type': 'application/json',
    },
});

// Intercept requests to attach token
api.interceptors.request.use((config) => {
    const token = localStorage.getItem('motowash_token');
    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
});

// Intercept responses: redirect to login on 401
api.interceptors.response.use(
    (response) => response,
    (error) => {
        if (error.response?.status === 401) {
            localStorage.removeItem('motowash_token');
            localStorage.removeItem('motowash_user');
            window.location.href = '/login';
        }
        return Promise.reject(error);
    }
);

// ── Auth ──
export const authApi = {
    register(data) {
        return api.post('/register', data);
    },
    login(data) {
        return api.post('/login', data);
    },
    logout() {
        return api.post('/logout');
    },
    me() {
        return api.get('/me');
    },
};

// ── Bookings ──
export const bookingApi = {
    list() {
        return api.get('/bookings');
    },
    create(data) {
        return api.post('/bookings', data);
    },
    show(id) {
        return api.get(`/bookings/${id}`);
    },
    update(id, data) {
        return api.patch(`/bookings/${id}`, data);
    },
    destroy(id) {
        return api.delete(`/bookings/${id}`);
    },
    startWash(id) {
        return api.patch(`/bookings/${id}/start`);
    },
    finishWash(id) {
        return api.patch(`/bookings/${id}/finish`);
    },
};

// ── Queue ──
export const queueApi = {
    live() {
        return api.get('/queue/live');
    },
    callNext() {
        return api.post('/queue/call-next');
    },
    skip(id, reason) {
        return api.post(`/queue/${id}/skip`, { reason });
    },
    stats() {
        return api.get('/queue/stats');
    },
};

export default api;
