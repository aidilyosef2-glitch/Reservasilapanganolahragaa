import assert from 'node:assert/strict';
import test from 'node:test';

const { api } = await import('../src/api.js');

test('API refreshes a stale CSRF token once and retries the request', async () => {
    const originalFetch = globalThis.fetch;
    let csrfRequests = 0;
    let loginRequests = 0;
    const submittedTokens = [];

    globalThis.fetch = async (input, options = {}) => {
        const path = new URL(input, 'http://localhost').pathname;
        if (path === '/api/auth/csrf') {
            csrfRequests += 1;
            return new Response(JSON.stringify({ csrfToken: `token-${csrfRequests}` }), {
                status: 200,
                headers: { 'Content-Type': 'application/json' },
            });
        }

        loginRequests += 1;
        submittedTokens.push(new Headers(options.headers).get('X-CSRF-Token'));
        const isStaleToken = loginRequests === 2;
        return new Response(JSON.stringify({
            message: isStaleToken
                ? 'Token keamanan tidak valid. Muat ulang halaman lalu coba kembali.'
                : 'Email, password, atau tenant tidak cocok.',
        }), {
            status: isStaleToken ? 403 : 422,
            headers: { 'Content-Type': 'application/json' },
        });
    };

    try {
        await assert.rejects(
            api.login({ email: 'user@example.test', password: 'wrong-password' }),
            /Email, password, atau tenant tidak cocok/,
        );
        await assert.rejects(
            api.login({ email: 'user@example.test', password: 'wrong-password' }),
            /Email, password, atau tenant tidak cocok/,
        );

        assert.equal(csrfRequests, 2);
        assert.equal(loginRequests, 3);
        assert.deepEqual(submittedTokens, ['token-1', 'token-1', 'token-2']);
    } finally {
        globalThis.fetch = originalFetch;
    }
});

test('booking API builds the availability query and submits customer selection', async () => {
    const originalFetch = globalThis.fetch;
    const calls = [];

    globalThis.fetch = async (input, options = {}) => {
        const path = new URL(input, 'http://localhost').pathname;
        if (path === '/api/auth/csrf') {
            return new Response(JSON.stringify({ csrfToken: 'booking-token' }), {
                status: 200,
                headers: { 'Content-Type': 'application/json' },
            });
        }

        calls.push({
            url: new URL(input, 'http://localhost'),
            method: options.method || 'GET',
            body: options.body ? JSON.parse(options.body) : null,
        });
        return new Response(JSON.stringify({ times: [], reservation: { id: 12 } }), {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
        });
    };

    try {
        await api.fieldAvailability(7, { date: '2026-12-19', duration_minutes: 10 });
        await api.createReservation(7, {
            date: '2026-12-19',
            start_time: '10:00',
            duration_minutes: 10,
            customer_note: 'Mohon siapkan bola',
        });

        assert.equal(calls[0].url.pathname, '/api/customer/fields/7/availability');
        assert.equal(calls[0].url.searchParams.get('duration_minutes'), '10');
        assert.equal(calls[1].method, 'POST');
        assert.equal(calls[1].url.pathname, '/api/customer/fields/7/reservations');
        assert.equal(calls[1].body.start_time, '10:00');
    } finally {
        globalThis.fetch = originalFetch;
    }
});

test('role-scoped management and cancellation API calls use expected endpoints and methods', async () => {
    const originalFetch = globalThis.fetch;
    const calls = [];

    globalThis.fetch = async (input, options = {}) => {
        const url = new URL(input, 'http://localhost');
        if (url.pathname === '/api/auth/csrf') {
            return new Response(JSON.stringify({ csrfToken: 'role-token' }), {
                status: 200,
                headers: { 'Content-Type': 'application/json' },
            });
        }
        calls.push({
            pathname: url.pathname,
            search: url.search,
            method: options.method || 'GET',
            body: options.body ? JSON.parse(options.body) : null,
        });
        return new Response(JSON.stringify({ ok: true }), {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
        });
    };

    try {
        await api.cancelCustomerReservation(15);
        await api.createTenant({ name: 'Arena Baru', slug: 'arena-baru' });
        await api.updateTenantStatus(3, 'suspended');
        await api.updateTenantReservationStatus(22, 'confirmed');
        await api.updateTenantPaymentStatus(9, 'verified');

        assert.deepEqual(calls.map((c) => [c.method, c.pathname]), [
            ['POST', '/api/customer/reservations/15/cancel'],
            ['POST', '/api/super-admin/tenants'],
            ['PATCH', '/api/super-admin/tenants/3/status'],
            ['PATCH', '/api/tenant/reservations/22/status'],
            ['PATCH', '/api/tenant/payments/9/status'],
        ]);
        assert.deepEqual(calls[1].body, { name: 'Arena Baru', slug: 'arena-baru' });
        assert.deepEqual(calls[2].body, { status: 'suspended' });
        assert.deepEqual(calls[3].body, { status: 'confirmed' });
        assert.deepEqual(calls[4].body, { status: 'verified' });
    } finally {
        globalThis.fetch = originalFetch;
    }
});
