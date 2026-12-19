let csrfToken;

async function loadCsrfToken() {
    const response = await fetch('/api/auth/csrf', { credentials: 'same-origin' });
    if (!response.ok) {
        throw new Error('Tidak dapat menyiapkan token keamanan. Coba muat ulang halaman.');
    }

    const payload = await response.json();
    if (typeof payload.csrfToken !== 'string' || payload.csrfToken.length === 0) {
        throw new Error('Server tidak memberikan token keamanan yang valid.');
    }

    csrfToken = payload.csrfToken;
    return csrfToken;
}

async function request(path, options = {}) {
    const method = options.method || 'GET';
    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');

    if (method !== 'GET' && method !== 'HEAD') {
        if (!csrfToken) {
            await loadCsrfToken();
        }

        headers.set('X-CSRF-Token', csrfToken);
        if (options.body && !(options.body instanceof FormData)) {
            headers.set('Content-Type', 'application/json');
        }
    }

    const send = () => fetch(path, {
        ...options,
        method,
        headers,
        credentials: 'same-origin',
    });
    let response = await send();
    let payload = response.status === 204 ? null : await response.json().catch(() => ({}));
    if (
        method !== 'GET'
        && method !== 'HEAD'
        && response.status === 403
        && payload?.message === 'Token keamanan tidak valid. Muat ulang halaman lalu coba kembali.'
    ) {
        headers.set('X-CSRF-Token', await loadCsrfToken());
        response = await send();
        payload = response.status === 204 ? null : await response.json().catch(() => ({}));
    }

    if (response.status === 204) return null;
    if (!response.ok) {
        throw new Error(payload.message || 'Permintaan gagal.');
    }

    return payload;
}

export const api = {
    currentUser: () => request('/api/auth/me'),
    login: (credentials) => request('/api/auth/login', {
        method: 'POST',
        body: JSON.stringify(credentials),
    }),
    register: (details) => request('/api/auth/register', {
        method: 'POST',
        body: JSON.stringify(details),
    }),
    verifyEmail: (details) => request('/api/auth/verify-email', {
        method: 'POST',
        body: JSON.stringify(details),
    }),
    resendVerification: () => request('/api/auth/verification/resend', { method: 'POST' }),
    logout: () => request('/api/auth/logout', { method: 'POST' }),
    fields: (filters = {}) => {
        const query = new URLSearchParams();
        if (filters.search) query.set('q', filters.search);
        if (filters.location) query.set('location', filters.location);
        if (filters.sport) query.set('sport', filters.sport);
        const suffix = query.size ? `?${query.toString()}` : '';
        return request(`/api/customer/fields${suffix}`);
    },
    fieldDetails: (fieldId) => request(`/api/customer/fields/${encodeURIComponent(fieldId)}`),
    fieldAvailability: (fieldId, filters) => {
        const query = new URLSearchParams({
            date: filters.date,
            duration_minutes: String(filters.duration_minutes),
        });
        return request(`/api/customer/fields/${encodeURIComponent(fieldId)}/availability?${query.toString()}`);
    },
    createReservation: (fieldId, details) => request(`/api/customer/fields/${encodeURIComponent(fieldId)}/reservations`, {
        method: 'POST',
        body: JSON.stringify(details),
    }),
    customerReservations: () => request('/api/customer/reservations'),
    customerReservation: (reservationId) => request(`/api/customer/reservations/${encodeURIComponent(reservationId)}`),
    submitReservationPayment: (reservationId, details) => request(`/api/customer/reservations/${encodeURIComponent(reservationId)}/payment`, {
        method: 'POST',
        body: JSON.stringify(details),
    }),
    cancelCustomerReservation: (reservationId) => request(`/api/customer/reservations/${encodeURIComponent(reservationId)}/cancel`, {
        method: 'POST',
    }),
    superAdminDashboard: () => request('/api/super-admin/dashboard'),
    superAdminTenants: () => request('/api/super-admin/tenants'),
    createTenant: (details) => request('/api/super-admin/tenants', {
        method: 'POST',
        body: JSON.stringify(details),
    }),
    updateTenantStatus: (tenantId, status) => request(`/api/super-admin/tenants/${encodeURIComponent(tenantId)}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
    }),
    superAdminReservations: (status = '') => {
        const suffix = status ? `?status=${encodeURIComponent(status)}` : '';
        return request(`/api/super-admin/reservations${suffix}`);
    },
    tenantDashboard: () => request('/api/tenant/dashboard'),
    tenantFieldOptions: () => request('/api/tenant/field-options'),
    tenantFields: () => request('/api/tenant/fields'),
    createTenantField: (details) => request('/api/tenant/fields', {
        method: 'POST',
        body: JSON.stringify(details),
    }),
    updateTenantField: (fieldId, details) => request(`/api/tenant/fields/${encodeURIComponent(fieldId)}`, {
        method: 'PATCH',
        body: JSON.stringify(details),
    }),
    deleteTenantField: (fieldId) => request(`/api/tenant/fields/${encodeURIComponent(fieldId)}`, {
        method: 'DELETE',
    }),
    tenantReservations: (status = '') => {
        const suffix = status ? `?status=${encodeURIComponent(status)}` : '';
        return request(`/api/tenant/reservations${suffix}`);
    },
    updateTenantReservationStatus: (reservationId, status) => request(`/api/tenant/reservations/${encodeURIComponent(reservationId)}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
    }),
    tenantPayments: () => request('/api/tenant/payments'),
    updateTenantPaymentStatus: (paymentId, status) => request(`/api/tenant/payments/${encodeURIComponent(paymentId)}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
    }),
    tenantProfile: () => request('/api/tenant/profile'),
};
