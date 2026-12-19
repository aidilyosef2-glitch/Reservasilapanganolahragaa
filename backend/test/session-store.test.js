import assert from 'node:assert/strict';
import test from 'node:test';
import { createSessionId } from '../session-store.js';

process.env.DB_HOST ??= '127.0.0.1';
process.env.DB_DATABASE ??= 'test';
process.env.DB_USERNAME ??= 'test';
const {
    registerCustomer,
    requireCsrf,
    verifyCustomerEmail,
} = await import('../auth.js');

function createResponse() {
    return {
        statusCode: null,
        body: null,
        status(code) {
            this.statusCode = code;
            return this;
        },
        json(body) {
            this.body = body;
            return this;
        },
    };
}

test('JavaScript sessions use an isolated prefixed identifier', () => {
    assert.match(createSessionId(), /^js_[0-9a-f]{48}$/);
});

test('CSRF middleware accepts the session token', () => {
    let proceeded = false;
    const req = {
        session: { csrfToken: 'a'.repeat(64) },
        get: () => 'a'.repeat(64),
    };

    requireCsrf(req, {}, () => {
        proceeded = true;
    });

    assert.equal(proceeded, true);
});

test('CSRF middleware rejects a missing or incorrect token', () => {
    const req = { session: { csrfToken: 'a'.repeat(64) }, get: () => 'b'.repeat(64) };
    const res = createResponse();

    requireCsrf(req, res, () => assert.fail('Invalid CSRF token passed the middleware.'));

    assert.equal(res.statusCode, 403);
    assert.match(res.body.message, /token/i);
});

test('public registration rejects attempts to choose a role or tenant', async () => {
    const res = createResponse();
    const errors = [];

    await registerCustomer({
        body: {
            name: 'Customer Example',
            email: 'customer@example.test',
            password: 'a-strong-password',
            password_confirmation: 'a-strong-password',
            role: 'super-admin',
            tenant_id: 1,
        },
    }, res, (error) => errors.push(error));

    assert.equal(res.statusCode, 422);
    assert.equal(errors.length, 0);
});

test('email verification rejects malformed tokens without a database lookup', async () => {
    const res = createResponse();
    const errors = [];

    await verifyCustomerEmail({ body: { token: 'not-a-token' } }, res, (error) => errors.push(error));

    assert.equal(res.statusCode, 422);
    assert.equal(errors.length, 0);
});
