import 'dotenv/config';
import { randomBytes } from 'node:crypto';
import bcrypt from 'bcryptjs';
import express from 'express';
import session from 'express-session';
import rateLimit from 'express-rate-limit';
import helmet from 'helmet';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { z } from 'zod';
import { pool } from './db.js';
import {
    loadCurrentUser,
    login,
    registerCustomer,
    resendCustomerVerification,
    requireAuth,
    requireCsrf,
    requirePermission,
    requireRole,
    requireTenantAdmin,
    requireVerified,
    verifyCustomerEmail,
} from './auth.js';
import {
    ReservationError,
    createReservation,
    getCustomerReservation,
    getFieldAvailability,
    getFieldDetails,
    getGuestReservation,
} from './reservation-service.js';
import { createSessionId, createSessionStore } from './session-store.js';

const app = express();
const port = Number(process.env.NODE_PORT || 3001);
const sessionSecret = process.env.NODE_SESSION_SECRET
    || process.env.APP_KEY
    || (process.env.VERCEL ? 'arena-vercel-default-session-secret-key-2026' : '');
const currentDirectory = path.dirname(fileURLToPath(import.meta.url));

if (!sessionSecret || sessionSecret.length < 32) {
    throw new Error('NODE_SESSION_SECRET must be set to a random value of at least 32 characters.');
}

app.disable('x-powered-by');
app.set('trust proxy', (process.env.NODE_ENV === 'production' || process.env.VERCEL) ? 1 : false);
app.use(helmet({
    contentSecurityPolicy: process.env.NODE_ENV === 'production' ? undefined : false,
}));
app.use(express.json({ limit: '1mb' }));
app.use(session({
    name: 'sports_node_session',
    secret: sessionSecret,
    store: createSessionStore(pool),
    genid: createSessionId,
    resave: false,
    saveUninitialized: false,
    cookie: {
        httpOnly: true,
        maxAge: 2 * 60 * 60 * 1000,
        sameSite: 'lax',
        secure: process.env.NODE_ENV === 'production',
    },
}));
app.use(loadCurrentUser);
app.use('/storage', express.static(path.resolve(currentDirectory, '../storage/app/public')));

const loginLimiter = rateLimit({
    windowMs: 60 * 1000,
    limit: 5,
    standardHeaders: 'draft-8',
    legacyHeaders: false,
    message: { message: 'Terlalu banyak percobaan masuk. Coba kembali sebentar lagi.' },
});

const registrationLimiter = rateLimit({
    windowMs: 15 * 60 * 1000,
    limit: 5,
    standardHeaders: 'draft-8',
    legacyHeaders: false,
    message: { message: 'Terlalu banyak percobaan pendaftaran. Coba kembali beberapa saat lagi.' },
});

const verificationLimiter = rateLimit({
    windowMs: 15 * 60 * 1000,
    limit: 10,
    standardHeaders: 'draft-8',
    legacyHeaders: false,
    message: { message: 'Terlalu banyak percobaan verifikasi. Coba kembali beberapa saat lagi.' },
});

const resendVerificationLimiter = rateLimit({
    windowMs: 15 * 60 * 1000,
    limit: 3,
    standardHeaders: 'draft-8',
    legacyHeaders: false,
    message: { message: 'Terlalu banyak permintaan email verifikasi. Coba kembali nanti.' },
});

const bookingLimiter = rateLimit({
    windowMs: 15 * 60 * 1000,
    limit: 10,
    standardHeaders: 'draft-8',
    legacyHeaders: false,
    message: { message: 'Terlalu banyak permintaan reservasi. Coba kembali beberapa saat lagi.' },
});

const availabilityLimiter = rateLimit({
    windowMs: 60 * 1000,
    limit: 60,
    standardHeaders: 'draft-8',
    legacyHeaders: false,
    message: { message: 'Terlalu banyak permintaan ketersediaan. Coba kembali sebentar lagi.' },
});

const catalogLimiter = rateLimit({
    windowMs: 60 * 1000,
    limit: 60,
    standardHeaders: 'draft-8',
    legacyHeaders: false,
    message: { message: 'Terlalu banyak permintaan katalog. Coba kembali sebentar lagi.' },
});

app.get('/api/health', (_req, res) => {
    res.json({ status: 'ok' });
});

app.get('/api/auth/csrf', (req, res) => {
    req.session.csrfToken ??= randomBytes(32).toString('hex');
    res.json({ csrfToken: req.session.csrfToken });
});

app.post('/api/auth/login', requireCsrf, loginLimiter, login);
app.post('/api/auth/register', requireCsrf, registrationLimiter, registerCustomer);
app.post('/api/auth/verify-email', requireCsrf, verificationLimiter, verifyCustomerEmail);
app.post(
    '/api/auth/verification/resend',
    requireCsrf,
    requireAuth,
    requireRole('customer'),
    resendVerificationLimiter,
    resendCustomerVerification,
);

app.get('/api/auth/me', (req, res) => {
    res.json({ user: req.user || null });
});

app.post('/api/auth/logout', requireCsrf, requireAuth, async (req, res, next) => {
    try {
        await pool.execute(
            `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
             VALUES (?, ?, 'auth.logout', 'user', ?, ?, NOW(), NOW())`,
            [req.user.tenantId, req.user.id, req.user.id, req.ip],
        );
        await new Promise((resolve, reject) => {
            req.session.destroy((error) => (error ? reject(error) : resolve()));
        });
        res.clearCookie('sports_node_session', { httpOnly: true, sameSite: 'lax' });
        res.status(204).end();
    } catch (error) {
        next(error);
    }
});

app.get(
    '/api/customer/fields',
    catalogLimiter,
    async (req, res, next) => {
        const search = typeof req.query.q === 'string' ? req.query.q.trim() : '';
        const location = typeof req.query.location === 'string' ? req.query.location.trim() : '';
        const sport = typeof req.query.sport === 'string' ? req.query.sport.trim() : '';

        if (
            (req.query.q !== undefined && (typeof req.query.q !== 'string' || search.length > 100))
            || (req.query.location !== undefined && (typeof req.query.location !== 'string' || location.length > 100))
            || (req.query.sport !== undefined && (typeof req.query.sport !== 'string' || sport.length > 100))
        ) {
            res.status(400).json({ message: 'Filter katalog tidak valid.' });
            return;
        }

        try {
            const conditions = [
                "fields.status = 'available'",
                'fields.deleted_at IS NULL',
                "tenants.status = 'active'",
                "venues.status = 'active'",
                'sports.is_active = 1',
            ];
            const parameters = [];

            if (search) {
                conditions.push("LOCATE(LOWER(?), LOWER(CONCAT_WS(' ', fields.name, venues.name, venues.address, sports.name, tenants.name))) > 0");
                parameters.push(search);
            }
            if (location) {
                conditions.push("LOCATE(LOWER(?), LOWER(CONCAT_WS(' ', venues.address, venues.name))) > 0");
                parameters.push(location);
            }
            if (sport) {
                conditions.push('sports.slug = ?');
                parameters.push(sport);
            }

            const [fields] = await pool.execute(
                `SELECT fields.id, fields.name, fields.description, fields.surface_type, fields.capacity,
                        fields.dimensions, venues.name AS venue_name, venues.address,
                        sports.name AS sport_name, sports.slug AS sport_slug,
                        tenants.id AS tenant_id, tenants.name AS tenant_name, tenants.slug AS tenant_slug,
                        (SELECT COUNT(*)
                         FROM facility_field
                         INNER JOIN facilities ON facilities.id = facility_field.facility_id
                           AND facilities.tenant_id = facility_field.tenant_id
                         WHERE facility_field.tenant_id = fields.tenant_id
                           AND facility_field.field_id = fields.id
                           AND facilities.is_active = 1) AS facility_count,
                        (SELECT MIN(field_prices.price)
                         FROM field_prices
                         WHERE field_prices.tenant_id = fields.tenant_id
                           AND field_prices.field_id = fields.id
                           AND field_prices.is_active = 1) AS starting_price
                        ,(SELECT CONCAT('/storage/', field_photos.path)
                          FROM field_photos
                          WHERE field_photos.tenant_id = fields.tenant_id
                            AND field_photos.field_id = fields.id
                          ORDER BY field_photos.sort_order, field_photos.id
                          LIMIT 1) AS photo_url
                        ,(SELECT field_photos.alt_text
                          FROM field_photos
                          WHERE field_photos.tenant_id = fields.tenant_id
                            AND field_photos.field_id = fields.id
                          ORDER BY field_photos.sort_order, field_photos.id
                          LIMIT 1) AS photo_alt
                        ,(SELECT DATE_FORMAT(MIN(operating_hours.open_time), '%H:%i')
                          FROM operating_hours
                          WHERE operating_hours.tenant_id = fields.tenant_id
                            AND operating_hours.field_id = fields.id
                            AND operating_hours.is_closed = 0) AS opens_at
                        ,(SELECT DATE_FORMAT(MAX(operating_hours.close_time), '%H:%i')
                          FROM operating_hours
                          WHERE operating_hours.tenant_id = fields.tenant_id
                            AND operating_hours.field_id = fields.id
                            AND operating_hours.is_closed = 0) AS closes_at
                 FROM fields
                 INNER JOIN tenants ON tenants.id = fields.tenant_id
                 INNER JOIN venues ON venues.id = fields.venue_id AND venues.tenant_id = fields.tenant_id
                 INNER JOIN sports ON sports.id = fields.sport_id
                   AND (sports.tenant_id IS NULL OR sports.tenant_id = fields.tenant_id)
                 WHERE ${conditions.join('\n                   AND ')}
                 ORDER BY tenants.name, fields.name
                 LIMIT 100`,
                parameters,
            );
            const [sports] = await pool.execute(
                `SELECT DISTINCT sports.name, sports.slug
                 FROM sports
                 INNER JOIN fields ON fields.sport_id = sports.id
                 INNER JOIN tenants ON tenants.id = fields.tenant_id
                 INNER JOIN venues ON venues.id = fields.venue_id AND venues.tenant_id = fields.tenant_id
                 WHERE fields.status = 'available'
                   AND fields.deleted_at IS NULL
                   AND tenants.status = 'active'
                   AND venues.status = 'active'
                   AND sports.is_active = 1
                   AND (sports.tenant_id IS NULL OR sports.tenant_id = fields.tenant_id)
                 ORDER BY sports.name`,
            );
            const [locationRows] = await pool.execute(
                `SELECT DISTINCT TRIM(SUBSTRING_INDEX(venues.address, ',', -1)) AS city
                 FROM venues
                 INNER JOIN tenants ON tenants.id = venues.tenant_id
                 INNER JOIN fields ON fields.venue_id = venues.id AND fields.tenant_id = venues.tenant_id
                 WHERE fields.status = 'available'
                   AND fields.deleted_at IS NULL
                   AND tenants.status = 'active'
                   AND venues.status = 'active'
                   AND venues.address IS NOT NULL
                   AND TRIM(venues.address) <> ''
                 ORDER BY city`,
            );
            const locations = locationRows.map((row) => row.city).filter(Boolean);
            res.json({ fields, sports, locations });
        } catch (error) {
            next(error);
        }
    },
);

const customerReadMiddleware = [
    requireAuth,
    requireVerified,
    requireRole('customer'),
    requirePermission('customer.dashboard.view'),
];

function handleReservationError(error, res, next) {
    if (error instanceof ReservationError && error.status < 500) {
        res.status(error.status).json({ message: error.message });
        return;
    }
    next(error);
}

app.get('/api/customer/fields/:fieldId', catalogLimiter, async (req, res, next) => {
    const fieldId = /^\d+$/.test(req.params.fieldId) ? Number(req.params.fieldId) : 0;
    if (!Number.isSafeInteger(fieldId) || fieldId < 1) {
        res.status(400).json({ message: 'ID lapangan tidak valid.' });
        return;
    }

    try {
        res.json({ field: await getFieldDetails(fieldId) });
    } catch (error) {
        handleReservationError(error, res, next);
    }
});

app.get('/api/customer/fields/:fieldId/availability', availabilityLimiter, async (req, res, next) => {
    const fieldId = /^\d+$/.test(req.params.fieldId) ? Number(req.params.fieldId) : 0;
    if (!Number.isSafeInteger(fieldId) || fieldId < 1) {
        res.status(400).json({ message: 'ID lapangan tidak valid.' });
        return;
    }

    try {
        res.json(await getFieldAvailability(fieldId, req.query));
    } catch (error) {
        handleReservationError(error, res, next);
    }
});

const guestCheckoutSchema = z.object({
    guest_name: z.string().trim().min(2, 'Nama pemesan minimal 2 karakter.').max(150),
    guest_email: z.string().trim().email('Alamat email tidak valid.').max(150),
});

async function resolveOrCreateGuestCustomer(guestName, guestEmail) {
    const email = guestEmail.trim().toLowerCase();
    const [existingUsers] = await pool.execute(
        'SELECT id, tenant_id, status FROM users WHERE email = ? LIMIT 1',
        [email],
    );

    if (existingUsers.length > 0) {
        const existing = existingUsers[0];
        if (existing.tenant_id !== null || existing.status !== 'active') {
            throw new ReservationError('Email ini tidak dapat digunakan untuk pemesanan tamu.', 409);
        }
        const [roles] = await pool.execute(
            `SELECT roles.name
             FROM role_user
             INNER JOIN roles ON roles.id = role_user.role_id
             WHERE role_user.user_id = ?`,
            [existing.id],
        );
        if (roles.some((r) => r.name !== 'customer')) {
            throw new ReservationError('Email ini terdaftar sebagai pengelola. Gunakan email lain.', 409);
        }
        return Number(existing.id);
    }

    const [customerRoles] = await pool.execute(
        'SELECT id FROM roles WHERE name = ? LIMIT 1',
        ['customer'],
    );
    if (customerRoles.length === 0) {
        throw new ReservationError('Role pelanggan belum disiapkan.', 503);
    }

    const randomPasswordHash = await bcrypt.hash(randomBytes(32).toString('hex'), 10);
    const connection = await pool.getConnection();
    try {
        await connection.beginTransaction();
        const [userResult] = await connection.execute(
            `INSERT INTO users
                (tenant_id, name, email, email_verified_at, password, status, created_at, updated_at)
             VALUES (NULL, ?, ?, NULL, ?, 'active', NOW(), NOW())`,
            [guestName.trim(), email, randomPasswordHash],
        );
        const userId = Number(userResult.insertId);
        await connection.execute(
            `INSERT INTO role_user (tenant_id, user_id, role_id, assigned_at)
             VALUES (NULL, ?, ?, NOW())`,
            [userId, customerRoles[0].id],
        );
        await connection.commit();
        return userId;
    } catch (error) {
        await connection.rollback();
        if (error.code === 'ER_DUP_ENTRY') {
            const [retryRows] = await pool.execute('SELECT id FROM users WHERE email = ? LIMIT 1', [email]);
            if (retryRows.length > 0) return Number(retryRows[0].id);
        }
        throw error;
    } finally {
        connection.release();
    }
}

app.post(
    '/api/customer/fields/:fieldId/reservations',
    requireCsrf,
    bookingLimiter,
    async (req, res, next) => {
        const fieldId = /^\d+$/.test(req.params.fieldId) ? Number(req.params.fieldId) : 0;
        if (!Number.isSafeInteger(fieldId) || fieldId < 1) {
            res.status(400).json({ message: 'ID lapangan tidak valid.' });
            return;
        }

        try {
            let customerId;
            if (req.user) {
                const isCustomer = req.user.roles.some((r) => r.name === 'customer');
                if (!isCustomer) {
                    res.status(403).json({ message: 'Hanya akun pelanggan atau tamu yang dapat membuat reservasi.' });
                    return;
                }
                customerId = req.user.id;
            } else {
                const parsedGuest = guestCheckoutSchema.safeParse({
                    guest_name: req.body?.guest_name,
                    guest_email: req.body?.guest_email,
                });
                if (!parsedGuest.success) {
                    res.status(422).json({
                        message: parsedGuest.error.issues[0]?.message || 'Nama dan email pemesan wajib diisi.',
                    });
                    return;
                }
                customerId = await resolveOrCreateGuestCustomer(
                    parsedGuest.data.guest_name,
                    parsedGuest.data.guest_email,
                );
            }

            const bookingPayload = {
                date: req.body?.date,
                start_time: req.body?.start_time,
                duration_minutes: req.body?.duration_minutes,
                customer_note: req.body?.customer_note,
            };
            const result = await createReservation(customerId, fieldId, bookingPayload, req.ip);

            if (!req.user) {
                const existingIds = Array.isArray(req.session.guestReservationIds)
                    ? req.session.guestReservationIds
                    : [];
                req.session.guestReservationIds = [...existingIds, Number(result.reservation.id)];
                await new Promise((resolve, reject) => {
                    req.session.save((err) => (err ? reject(err) : resolve()));
                });
            }

            res.status(201).json(result);
        } catch (error) {
            handleReservationError(error, res, next);
        }
    },
);

app.get('/api/customer/reservations', ...customerReadMiddleware, async (req, res, next) => {
    try {
        const [rows] = await pool.execute(
            `SELECT reservations.id, reservations.reservation_code, reservations.status,
                    DATE_FORMAT(reservations.start_datetime, '%Y-%m-%d %H:%i:%s') AS start_datetime,
                    DATE_FORMAT(reservations.end_datetime, '%Y-%m-%d %H:%i:%s') AS end_datetime,
                    DATE_FORMAT(reservations.hold_expires_at, '%Y-%m-%d %H:%i:%s') AS hold_expires_at,
                    reservations.total_amount,
                    tenants.name AS tenant_name,
                    (SELECT fields.name
                     FROM reservation_details
                     INNER JOIN fields ON fields.id = reservation_details.field_id
                       AND fields.tenant_id = reservation_details.tenant_id
                     WHERE reservation_details.tenant_id = reservations.tenant_id
                       AND reservation_details.reservation_id = reservations.id
                     LIMIT 1) AS field_name,
                    (SELECT reservation_details.duration_minutes
                     FROM reservation_details
                     WHERE reservation_details.tenant_id = reservations.tenant_id
                       AND reservation_details.reservation_id = reservations.id
                     LIMIT 1) AS duration_minutes,
                    (SELECT payments.status
                     FROM payments
                     WHERE payments.tenant_id = reservations.tenant_id
                       AND payments.reservation_id = reservations.id
                     ORDER BY payments.id DESC
                     LIMIT 1) AS payment_status
             FROM reservations
             INNER JOIN tenants ON tenants.id = reservations.tenant_id
             WHERE reservations.customer_id = ?
             ORDER BY reservations.created_at DESC
             LIMIT 100`,
            [req.user.id],
        );
        res.json({ reservations: rows });
    } catch (error) {
        next(error);
    }
});

app.get('/api/customer/reservations/:reservationId', async (req, res, next) => {
    const reservationId = /^\d+$/.test(req.params.reservationId) ? Number(req.params.reservationId) : 0;
    if (!Number.isSafeInteger(reservationId) || reservationId < 1) {
        res.status(400).json({ message: 'ID reservasi tidak valid.' });
        return;
    }

    try {
        if (req.user && req.user.roles.some((r) => r.name === 'customer')) {
            res.json({ reservation: await getCustomerReservation(req.user.id, reservationId) });
            return;
        }
        const guestIds = Array.isArray(req.session?.guestReservationIds) ? req.session.guestReservationIds : [];
        if (guestIds.includes(reservationId)) {
            res.json({ reservation: await getGuestReservation(reservationId) });
            return;
        }
        res.status(401).json({ message: 'Silakan masuk terlebih dahulu.' });
    } catch (error) {
        handleReservationError(error, res, next);
    }
});

app.post(
    '/api/customer/reservations/:reservationId/payment',
    requireCsrf,
    async (req, res, next) => {
        const reservationId = /^\d+$/.test(req.params.reservationId) ? Number(req.params.reservationId) : 0;
        const paymentMethodId = Number(req.body?.payment_method_id);
        const reference = typeof req.body?.reference === 'string' ? req.body.reference.trim().slice(0, 150) : null;

        if (!Number.isSafeInteger(reservationId) || reservationId < 1 || !Number.isSafeInteger(paymentMethodId) || paymentMethodId < 1) {
            res.status(400).json({ message: 'Data pembayaran tidak valid.' });
            return;
        }

        const isCustomer = Boolean(req.user && req.user.roles.some((r) => r.name === 'customer'));
        const guestIds = Array.isArray(req.session?.guestReservationIds) ? req.session.guestReservationIds : [];
        const isGuestOwner = !req.user && guestIds.includes(reservationId);
        if (!isCustomer && !isGuestOwner) {
            res.status(401).json({ message: 'Silakan masuk atau buat reservasi dari sesi ini.' });
            return;
        }

        const connection = await pool.getConnection();
        let transactionStarted = false;
        try {
            await connection.beginTransaction();
            transactionStarted = true;

            const [resRows] = isCustomer
                ? await connection.execute(
                    'SELECT id, tenant_id, customer_id, status FROM reservations WHERE id = ? AND customer_id = ? LIMIT 1 FOR UPDATE',
                    [reservationId, req.user.id],
                )
                : await connection.execute(
                    'SELECT id, tenant_id, customer_id, status FROM reservations WHERE id = ? LIMIT 1 FOR UPDATE',
                    [reservationId],
                );
            const reservation = resRows[0];
            if (!reservation) {
                await connection.rollback();
                transactionStarted = false;
                res.status(404).json({ message: 'Reservasi tidak ditemukan.' });
                return;
            }
            if (reservation.status !== 'pending_payment') {
                await connection.rollback();
                transactionStarted = false;
                res.status(422).json({ message: 'Pembayaran hanya dapat diajukan untuk reservasi yang menunggu pembayaran.' });
                return;
            }

            const [methodRows] = await connection.execute(
                'SELECT id, display_name, method_type, details FROM payment_methods WHERE id = ? AND tenant_id = ? AND is_active = 1 LIMIT 1',
                [paymentMethodId, reservation.tenant_id],
            );
            const method = methodRows[0];
            if (!method) {
                await connection.rollback();
                transactionStarted = false;
                res.status(404).json({ message: 'Metode pembayaran tidak tersedia untuk venue ini.' });
                return;
            }

            await connection.execute(
                `UPDATE payments
                 SET payment_method_id = ?,
                     payment_method = ?,
                     status = 'waiting_verification',
                     reference = ?,
                     method_snapshot = ?,
                     updated_at = NOW()
                 WHERE reservation_id = ? AND tenant_id = ?`,
                [
                    method.id,
                    method.method_type,
                    reference || null,
                    JSON.stringify({
                        display_name: method.display_name,
                        method_type: method.method_type,
                        details: method.details,
                    }),
                    reservation.id,
                    reservation.tenant_id,
                ],
            );
            await connection.execute(
                `UPDATE reservations
                 SET status = 'pending_confirmation',
                     hold_expires_at = NULL,
                     updated_at = NOW()
                 WHERE id = ? AND tenant_id = ?`,
                [reservation.id, reservation.tenant_id],
            );
            await connection.execute(
                `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, metadata, ip_address, created_at, updated_at)
                 VALUES (?, ?, 'payment.submitted', 'reservation', ?, ?, ?, NOW(), NOW())`,
                [
                    reservation.tenant_id,
                    reservation.customer_id,
                    reservation.id,
                    JSON.stringify({ payment_method: method.method_type, reference: reference || null }),
                    req.ip,
                ],
            );

            await connection.commit();
            transactionStarted = false;
            res.json({
                status: 'pending_confirmation',
                payment_status: 'waiting_verification',
                payment_method: method.method_type,
                payment_reference: reference || null,
            });
        } catch (error) {
            if (transactionStarted) {
                await connection.rollback();
            }
            next(error);
        } finally {
            connection.release();
        }
    },
);

app.post(
    '/api/customer/reservations/:reservationId/cancel',
    requireCsrf,
    async (req, res, next) => {
        const reservationId = /^\d+$/.test(req.params.reservationId) ? Number(req.params.reservationId) : 0;
        if (!Number.isSafeInteger(reservationId) || reservationId < 1) {
            res.status(400).json({ message: 'ID reservasi tidak valid.' });
            return;
        }

        const isCustomer = Boolean(req.user && req.user.roles.some((r) => r.name === 'customer'));
        const guestIds = Array.isArray(req.session?.guestReservationIds) ? req.session.guestReservationIds : [];
        const isGuestOwner = !req.user && guestIds.includes(reservationId);
        if (!isCustomer && !isGuestOwner) {
            res.status(401).json({ message: 'Silakan masuk terlebih dahulu.' });
            return;
        }

        const connection = await pool.getConnection();
        let transactionStarted = false;
        try {
            await connection.beginTransaction();
            transactionStarted = true;

            const [rows] = isCustomer
                ? await connection.execute(
                    `SELECT id, tenant_id, customer_id, status
                     FROM reservations
                     WHERE id = ? AND customer_id = ?
                     LIMIT 1 FOR UPDATE`,
                    [reservationId, req.user.id],
                )
                : await connection.execute(
                    `SELECT id, tenant_id, customer_id, status
                     FROM reservations
                     WHERE id = ?
                     LIMIT 1 FOR UPDATE`,
                    [reservationId],
                );
            const reservation = rows[0];
            if (!reservation) {
                await connection.rollback();
                transactionStarted = false;
                res.status(404).json({ message: 'Reservasi tidak ditemukan.' });
                return;
            }
            if (reservation.status !== 'pending_payment') {
                await connection.rollback();
                transactionStarted = false;
                res.status(422).json({ message: 'Hanya reservasi yang menunggu pembayaran yang dapat dibatalkan.' });
                return;
            }

            await connection.execute(
                `UPDATE reservations
                 SET status = 'cancelled', updated_at = NOW()
                 WHERE id = ? AND tenant_id = ?`,
                [reservation.id, reservation.tenant_id],
            );
            await connection.execute(
                `UPDATE payments
                 SET status = 'expired', updated_at = NOW()
                 WHERE reservation_id = ? AND tenant_id = ? AND status = 'unpaid'`,
                [reservation.id, reservation.tenant_id],
            );
            await connection.execute(
                `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
                 VALUES (?, ?, 'reservation.cancelled_by_customer', 'reservation', ?, ?, NOW(), NOW())`,
                [reservation.tenant_id, reservation.customer_id, reservation.id, req.ip],
            );

            await connection.commit();
            transactionStarted = false;
            res.json({ id: reservationId, status: 'cancelled' });
        } catch (error) {
            if (transactionStarted) {
                await connection.rollback();
            }
            next(error);
        } finally {
            connection.release();
        }
    },
);

app.get(
    '/api/super-admin/dashboard',
    requireAuth,
    requireVerified,
    requireRole('super-admin'),
    requirePermission('system.activity.view'),
    async (_req, res, next) => {
        try {
            const [
                [tenantRows],
                [userRows],
                [fieldRows],
                [reservationRows],
                [paymentRows],
                [statusRows],
                [tenantPerfRows],
                [dailyRows],
                [monthlyRows],
                [sportRows],
                [pendingPayRows],
            ] = await Promise.all([
                pool.execute(
                    `SELECT COUNT(*) AS total,
                            COALESCE(SUM(status = 'active'), 0) AS active
                     FROM tenants`,
                ),
                pool.execute(
                    `SELECT COUNT(DISTINCT CASE WHEN roles.name = 'tenant-admin' THEN users.id END) AS tenant_admins,
                            COUNT(DISTINCT CASE WHEN roles.name = 'customer' THEN users.id END) AS customers
                     FROM users
                     INNER JOIN role_user ON role_user.user_id = users.id
                     INNER JOIN roles ON roles.id = role_user.role_id
                     WHERE users.status = 'active'`,
                ),
                pool.execute(
                    `SELECT COUNT(*) AS total,
                            COALESCE(SUM(status = 'available'), 0) AS available
                     FROM fields
                     WHERE deleted_at IS NULL`,
                ),
                pool.execute(
                    `SELECT COUNT(*) AS total,
                            COALESCE(SUM(status IN ('pending_payment', 'pending_confirmation')), 0) AS pending,
                            COALESCE(SUM(status = 'confirmed'), 0) AS confirmed
                     FROM reservations`,
                ),
                pool.execute(
                    `SELECT COALESCE(SUM(COALESCE(amount_paid, amount)), 0) AS verified_revenue,
                            COALESCE(SUM(status = 'verified'), 0) AS verified_count,
                            COUNT(*) AS total_payments
                     FROM payments`,
                ),
                pool.execute(
                    `SELECT status, COUNT(*) AS total
                     FROM reservations
                     GROUP BY status`,
                ),
                pool.execute(
                    `SELECT tenants.name,
                            COUNT(DISTINCT reservations.id) AS reservations,
                            COALESCE(SUM(CASE WHEN payments.status = 'verified' THEN COALESCE(payments.amount_paid, payments.amount) ELSE 0 END), 0) AS revenue
                     FROM tenants
                     LEFT JOIN reservations ON reservations.tenant_id = tenants.id
                     LEFT JOIN payments ON payments.tenant_id = tenants.id AND payments.reservation_id = reservations.id
                     GROUP BY tenants.id, tenants.name
                     ORDER BY reservations DESC, revenue DESC
                     LIMIT 8`,
                ),
                pool.execute(
                    `SELECT DATE_FORMAT(created_at, '%Y-%m-%d') AS day,
                            COUNT(*) AS reservations,
                            COALESCE(SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed,
                            COALESCE(SUM(CASE WHEN status IN ('pending_payment', 'pending_confirmation') THEN 1 ELSE 0 END), 0) AS pending,
                            COALESCE(SUM(total_amount), 0) AS amount
                     FROM reservations
                     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                     GROUP BY DATE_FORMAT(created_at, '%Y-%m-%d')
                     ORDER BY day ASC`,
                ),
                pool.execute(
                    `SELECT MONTH(created_at) AS month_num,
                            COALESCE(SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed,
                            COALESCE(SUM(CASE WHEN status IN ('pending_payment', 'pending_confirmation') THEN 1 ELSE 0 END), 0) AS pending,
                            COALESCE(SUM(CASE WHEN status IN ('cancelled', 'rejected', 'expired') THEN 1 ELSE 0 END), 0) AS cancelled
                     FROM reservations
                     WHERE YEAR(created_at) = YEAR(CURDATE())
                     GROUP BY MONTH(created_at)
                     ORDER BY month_num ASC`,
                ),
                pool.execute(
                    `SELECT sports.name,
                            COUNT(DISTINCT fields.id) AS field_count,
                            COUNT(DISTINCT reservation_details.reservation_id) AS reservation_count
                     FROM sports
                     LEFT JOIN fields ON fields.sport_id = sports.id AND fields.deleted_at IS NULL
                     LEFT JOIN reservation_details ON reservation_details.field_id = fields.id
                       AND reservation_details.tenant_id = fields.tenant_id
                     WHERE sports.is_active = 1
                     GROUP BY sports.id, sports.name
                     ORDER BY sports.id ASC
                     LIMIT 6`,
                ),
                pool.execute(
                    `SELECT COALESCE(SUM(amount), 0) AS pending_amount
                     FROM payments
                     WHERE status IN ('unpaid', 'waiting_verification', 'cash_due')`,
                ),
            ]);

            const asNumber = (value) => Number(value || 0);
            res.json({
                tenants: {
                    total: asNumber(tenantRows[0].total),
                    active: asNumber(tenantRows[0].active),
                },
                users: {
                    tenantAdmins: asNumber(userRows[0].tenant_admins),
                    customers: asNumber(userRows[0].customers),
                },
                fields: {
                    total: asNumber(fieldRows[0].total),
                    available: asNumber(fieldRows[0].available),
                },
                reservations: {
                    total: asNumber(reservationRows[0].total),
                    pending: asNumber(reservationRows[0].pending),
                    confirmed: asNumber(reservationRows[0].confirmed),
                },
                verifiedRevenue: asNumber(paymentRows[0].verified_revenue),
                pendingRevenue: asNumber(pendingPayRows[0].pending_amount),
                paymentsSummary: {
                    total: asNumber(paymentRows[0].total_payments),
                    verified: asNumber(paymentRows[0].verified_count),
                },
                charts: {
                    reservationByStatus: statusRows.map((r) => ({ status: r.status, total: asNumber(r.total) })),
                    tenantPerformance: tenantPerfRows.map((r) => ({
                        name: r.name,
                        reservations: asNumber(r.reservations),
                        revenue: asNumber(r.revenue),
                    })),
                    dailyTrend: dailyRows.map((r) => ({
                        day: r.day,
                        reservations: asNumber(r.reservations),
                        confirmed: asNumber(r.confirmed),
                        pending: asNumber(r.pending),
                        amount: asNumber(r.amount),
                    })),
                    monthlyTrend: monthlyRows.map((r) => ({
                        month: asNumber(r.month_num),
                        confirmed: asNumber(r.confirmed),
                        pending: asNumber(r.pending),
                        cancelled: asNumber(r.cancelled),
                    })),
                    sportSpread: sportRows.map((r) => ({
                        name: r.name,
                        fields: asNumber(r.field_count),
                        reservations: asNumber(r.reservation_count),
                    })),
                },
            });
        } catch (error) {
            next(error);
        }
    },
);

app.get(
    '/api/super-admin/tenants',
    requireAuth,
    requireVerified,
    requireRole('super-admin'),
    requirePermission('tenant.view.all'),
    async (_req, res, next) => {
        try {
            const [tenants] = await pool.execute(
                `SELECT tenants.id, tenants.name, tenants.slug, tenants.status,
                        DATE_FORMAT(tenants.created_at, '%Y-%m-%d') AS created_at,
                        (SELECT COUNT(*) FROM fields WHERE fields.tenant_id = tenants.id AND fields.deleted_at IS NULL) AS field_count,
                        (SELECT COUNT(DISTINCT role_user.user_id)
                         FROM role_user
                         INNER JOIN roles ON roles.id = role_user.role_id
                         WHERE role_user.tenant_id = tenants.id AND roles.name = 'tenant-admin') AS admin_count,
                        (SELECT COUNT(*) FROM reservations WHERE reservations.tenant_id = tenants.id) AS reservation_count
                 FROM tenants
                 ORDER BY tenants.created_at DESC, tenants.id DESC
                 LIMIT 200`,
            );
            res.json({ tenants });
        } catch (error) {
            next(error);
        }
    },
);

app.post(
    '/api/super-admin/tenants',
    requireCsrf,
    requireAuth,
    requireVerified,
    requireRole('super-admin'),
    requirePermission('tenant.manage_admins'),
    async (req, res, next) => {
        const name = typeof req.body?.name === 'string' ? req.body.name.trim() : '';
        const slug = typeof req.body?.slug === 'string' ? req.body.slug.trim().toLowerCase() : '';
        if (name.length < 2 || name.length > 150 || !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug) || slug.length > 100) {
            res.status(422).json({ message: 'Nama tenant (2–150 karakter) dan slug huruf kecil/angka/strip wajib valid.' });
            return;
        }

        try {
            const [result] = await pool.execute(
                `INSERT INTO tenants (name, slug, status, created_at, updated_at)
                 VALUES (?, ?, 'active', NOW(), NOW())`,
                [name, slug],
            );
            const tenantId = Number(result.insertId);
            await pool.execute(
                `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
                 VALUES (?, ?, 'tenant.created', 'tenant', ?, ?, NOW(), NOW())`,
                [tenantId, req.user.id, tenantId, req.ip],
            );
            res.status(201).json({
                tenant: {
                    id: tenantId,
                    name,
                    slug,
                    status: 'active',
                    field_count: 0,
                    admin_count: 0,
                    reservation_count: 0,
                },
            });
        } catch (error) {
            if (error.code === 'ER_DUP_ENTRY') {
                res.status(409).json({ message: 'Slug tenant sudah digunakan. Gunakan slug lain.' });
                return;
            }
            next(error);
        }
    },
);

app.patch(
    '/api/super-admin/tenants/:tenantId/status',
    requireCsrf,
    requireAuth,
    requireVerified,
    requireRole('super-admin'),
    requirePermission('tenant.manage_admins'),
    async (req, res, next) => {
        const tenantId = /^\d+$/.test(req.params.tenantId) ? Number(req.params.tenantId) : 0;
        const nextStatus = typeof req.body?.status === 'string' ? req.body.status.trim() : '';
        if (!Number.isSafeInteger(tenantId) || tenantId < 1 || !['active', 'inactive', 'suspended'].includes(nextStatus)) {
            res.status(400).json({ message: 'Permintaan perubahan status tenant tidak valid.' });
            return;
        }

        try {
            const [result] = await pool.execute(
                'UPDATE tenants SET status = ?, updated_at = NOW() WHERE id = ?',
                [nextStatus, tenantId],
            );
            if (result.affectedRows === 0) {
                res.status(404).json({ message: 'Tenant tidak ditemukan.' });
                return;
            }
            await pool.execute(
                `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
                 VALUES (?, ?, ?, 'tenant', ?, ?, NOW(), NOW())`,
                [tenantId, req.user.id, `tenant.status.${nextStatus}`, tenantId, req.ip],
            );
            res.json({ id: tenantId, status: nextStatus });
        } catch (error) {
            next(error);
        }
    },
);

app.get(
    '/api/super-admin/reservations',
    requireAuth,
    requireVerified,
    requireRole('super-admin'),
    requirePermission('system.activity.view'),
    async (req, res, next) => {
        const status = typeof req.query.status === 'string' ? req.query.status.trim() : '';
        const allowedStatuses = ['pending_payment', 'pending_confirmation', 'confirmed', 'cancelled', 'rejected', 'expired'];
        if (status && !allowedStatuses.includes(status)) {
            res.status(400).json({ message: 'Filter status tidak valid.' });
            return;
        }

        try {
            const whereClause = status ? 'WHERE reservations.status = ?' : '';
            const params = status ? [status] : [];
            const [reservations] = await pool.execute(
                `SELECT reservations.id, reservations.reservation_code, reservations.status,
                        DATE_FORMAT(reservations.start_datetime, '%Y-%m-%d %H:%i') AS start_datetime,
                        DATE_FORMAT(reservations.end_datetime, '%H:%i') AS end_time,
                        reservations.total_amount,
                        tenants.name AS tenant_name,
                        users.name AS customer_name,
                        (SELECT fields.name
                         FROM reservation_details
                         INNER JOIN fields ON fields.id = reservation_details.field_id
                           AND fields.tenant_id = reservation_details.tenant_id
                         WHERE reservation_details.tenant_id = reservations.tenant_id
                           AND reservation_details.reservation_id = reservations.id
                         LIMIT 1) AS field_name
                 FROM reservations
                 INNER JOIN tenants ON tenants.id = reservations.tenant_id
                 INNER JOIN users ON users.id = reservations.customer_id
                 ${whereClause}
                 ORDER BY reservations.created_at DESC
                 LIMIT 50`,
                params,
            );
            res.json({ reservations });
        } catch (error) {
            next(error);
        }
    },
);

app.use(
    '/api/tenant',
    requireAuth,
    requireVerified,
    requireTenantAdmin,
    requirePermission('tenant.dashboard.view'),
    requirePermission('tenant.data.view'),
);
app.get('/api/tenant/dashboard', async (req, res, next) => {
    const tenantId = req.tenantId;
    try {
        const [
            [tenantRows],
            [fieldRows],
            [reservationRows],
            [paymentRows],
            [customerRows],
            [adminRows],
            [statusRows],
            [fieldPerfRows],
            [dailyRows],
            [monthlyRows],
            [pendingPayRows],
        ] = await Promise.all([
            pool.execute(
                'SELECT id, name, status FROM tenants WHERE id = ? LIMIT 1',
                [tenantId],
            ),
            pool.execute(
                `SELECT COUNT(*) AS total,
                        COALESCE(SUM(status = 'available'), 0) AS available
                 FROM fields
                 WHERE tenant_id = ? AND deleted_at IS NULL`,
                [tenantId],
            ),
            pool.execute(
                `SELECT COUNT(*) AS total,
                        COALESCE(SUM(status IN ('pending_payment', 'pending_confirmation')), 0) AS pending,
                        COALESCE(SUM(status = 'confirmed'), 0) AS confirmed
                 FROM reservations
                 WHERE tenant_id = ?`,
                [tenantId],
            ),
            pool.execute(
                `SELECT COUNT(*) AS total,
                        COALESCE(SUM(status IN ('waiting_verification', 'cash_due')), 0) AS awaiting_review,
                        COALESCE(SUM(status = 'verified'), 0) AS verified_count,
                        COALESCE(SUM(CASE WHEN status = 'verified' THEN COALESCE(amount_paid, amount) ELSE 0 END), 0) AS verified_revenue
                 FROM payments
                 WHERE tenant_id = ?`,
                [tenantId],
            ),
            pool.execute(
                `SELECT COUNT(DISTINCT customer_tenants.user_id) AS total
                 FROM customer_tenants
                 INNER JOIN users ON users.id = customer_tenants.user_id
                 WHERE customer_tenants.tenant_id = ? AND users.status = 'active'`,
                [tenantId],
            ),
            pool.execute(
                `SELECT COUNT(DISTINCT role_user.user_id) AS total
                 FROM role_user
                 INNER JOIN roles ON roles.id = role_user.role_id
                 INNER JOIN users ON users.id = role_user.user_id
                 WHERE role_user.tenant_id = ?
                   AND roles.name = 'tenant-admin'
                   AND users.status = 'active'`,
                [tenantId],
            ),
            pool.execute(
                `SELECT status, COUNT(*) AS total
                 FROM reservations
                 WHERE tenant_id = ?
                 GROUP BY status`,
                [tenantId],
            ),
            pool.execute(
                `SELECT fields.name, COUNT(reservation_details.id) AS reservations
                 FROM fields
                 LEFT JOIN reservation_details ON reservation_details.tenant_id = fields.tenant_id
                   AND reservation_details.field_id = fields.id
                 WHERE fields.tenant_id = ? AND fields.deleted_at IS NULL
                 GROUP BY fields.id, fields.name
                 ORDER BY reservations DESC, fields.name ASC
                 LIMIT 8`,
                [tenantId],
            ),
            pool.execute(
                `SELECT DATE_FORMAT(created_at, '%Y-%m-%d') AS day,
                        COUNT(*) AS reservations,
                        COALESCE(SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed,
                        COALESCE(SUM(CASE WHEN status IN ('pending_payment', 'pending_confirmation') THEN 1 ELSE 0 END), 0) AS pending,
                        COALESCE(SUM(total_amount), 0) AS amount
                 FROM reservations
                 WHERE tenant_id = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                 GROUP BY DATE_FORMAT(created_at, '%Y-%m-%d')
                 ORDER BY day ASC`,
                [tenantId],
            ),
            pool.execute(
                `SELECT MONTH(created_at) AS month_num,
                        COALESCE(SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed,
                        COALESCE(SUM(CASE WHEN status IN ('pending_payment', 'pending_confirmation') THEN 1 ELSE 0 END), 0) AS pending,
                        COALESCE(SUM(CASE WHEN status IN ('cancelled', 'rejected', 'expired') THEN 1 ELSE 0 END), 0) AS cancelled
                 FROM reservations
                 WHERE tenant_id = ? AND YEAR(created_at) = YEAR(CURDATE())
                 GROUP BY MONTH(created_at)
                 ORDER BY month_num ASC`,
                [tenantId],
            ),
            pool.execute(
                `SELECT COALESCE(SUM(amount), 0) AS pending_amount
                 FROM payments
                 WHERE tenant_id = ? AND status IN ('unpaid', 'waiting_verification', 'cash_due')`,
                [tenantId],
            ),
        ]);

        if (tenantRows.length === 0) {
            res.status(404).json({ message: 'Tenant tidak ditemukan.' });
            return;
        }

        const asNumber = (value) => Number(value || 0);
        res.json({
            tenant: {
                name: tenantRows[0].name,
                status: tenantRows[0].status,
            },
            fields: {
                total: asNumber(fieldRows[0].total),
                available: asNumber(fieldRows[0].available),
            },
            reservations: {
                total: asNumber(reservationRows[0].total),
                pending: asNumber(reservationRows[0].pending),
                confirmed: asNumber(reservationRows[0].confirmed),
            },
            payments: {
                total: asNumber(paymentRows[0].total),
                awaitingReview: asNumber(paymentRows[0].awaiting_review),
                verifiedCount: asNumber(paymentRows[0].verified_count),
                verifiedRevenue: asNumber(paymentRows[0].verified_revenue),
                pendingRevenue: asNumber(pendingPayRows[0].pending_amount),
            },
            customers: asNumber(customerRows[0].total),
            tenantAdmins: asNumber(adminRows[0].total),
            charts: {
                reservationByStatus: statusRows.map((r) => ({ status: r.status, total: asNumber(r.total) })),
                fieldPerformance: fieldPerfRows.map((r) => ({ name: r.name, reservations: asNumber(r.reservations) })),
                dailyTrend: dailyRows.map((r) => ({
                    day: r.day,
                    reservations: asNumber(r.reservations),
                    confirmed: asNumber(r.confirmed),
                    pending: asNumber(r.pending),
                    amount: asNumber(r.amount),
                })),
                monthlyTrend: monthlyRows.map((r) => ({
                    month: asNumber(r.month_num),
                    confirmed: asNumber(r.confirmed),
                    pending: asNumber(r.pending),
                    cancelled: asNumber(r.cancelled),
                })),
            },
        });
    } catch (error) {
        next(error);
    }
});
app.get('/api/tenant/field-options', async (req, res, next) => {
    try {
        const [[venues], [sports]] = await Promise.all([
            pool.execute(
                "SELECT id, name FROM venues WHERE tenant_id = ? AND status = 'active' ORDER BY name",
                [req.tenantId],
            ),
            pool.execute(
                'SELECT id, name FROM sports WHERE is_active = 1 AND (tenant_id IS NULL OR tenant_id = ?) ORDER BY name',
                [req.tenantId],
            ),
        ]);
        res.json({ venues, sports });
    } catch (error) {
        next(error);
    }
});

app.get('/api/tenant/fields', async (req, res, next) => {
    try {
        const [fields] = await pool.execute(
            `SELECT fields.id, fields.name, fields.status, fields.surface_type, fields.capacity,
                    fields.venue_id, fields.sport_id,
                    venues.name AS venue_name, sports.name AS sport_name,
                    (SELECT MIN(field_prices.price)
                     FROM field_prices
                     WHERE field_prices.tenant_id = fields.tenant_id
                       AND field_prices.field_id = fields.id
                       AND field_prices.is_active = 1) AS starting_price
             FROM fields
             INNER JOIN venues ON venues.id = fields.venue_id AND venues.tenant_id = fields.tenant_id
             INNER JOIN sports ON sports.id = fields.sport_id
             WHERE fields.tenant_id = ? AND fields.deleted_at IS NULL
             ORDER BY fields.id DESC`,
            [req.tenantId],
        );
        res.json({ fields });
    } catch (error) {
        next(error);
    }
});

const fieldCreateSchema = z.object({
    venue_id: z.coerce.number().int().positive(),
    sport_id: z.coerce.number().int().positive(),
    name: z.string().trim().min(2).max(150),
    surface_type: z.string().trim().max(100).optional().or(z.literal('')),
    capacity: z.coerce.number().int().min(1).max(200).optional().nullable(),
    price: z.coerce.number().min(0).max(50000000),
});

app.post('/api/tenant/fields', requireCsrf, async (req, res, next) => {
    const parsed = fieldCreateSchema.safeParse(req.body);
    if (!parsed.success) {
        res.status(422).json({ message: 'Data lapangan tidak valid. Pastikan nama, venue, olahraga, dan tarif terisi.' });
        return;
    }

    const { venue_id: venueId, sport_id: sportId, name, surface_type: surfaceType, capacity, price } = parsed.data;
    const connection = await pool.getConnection();
    let transactionStarted = false;
    try {
        await connection.beginTransaction();
        transactionStarted = true;

        const [venueRows] = await connection.execute(
            "SELECT id, name FROM venues WHERE id = ? AND tenant_id = ? AND status = 'active' LIMIT 1",
            [venueId, req.tenantId],
        );
        if (venueRows.length === 0) {
            await connection.rollback();
            transactionStarted = false;
            res.status(404).json({ message: 'Venue tidak ditemukan.' });
            return;
        }
        const [sportRows] = await connection.execute(
            'SELECT id, name FROM sports WHERE id = ? AND is_active = 1 AND (tenant_id IS NULL OR tenant_id = ?) LIMIT 1',
            [sportId, req.tenantId],
        );
        if (sportRows.length === 0) {
            await connection.rollback();
            transactionStarted = false;
            res.status(404).json({ message: 'Cabang olahraga tidak ditemukan.' });
            return;
        }

        const [fieldRes] = await connection.execute(
            `INSERT INTO fields (tenant_id, venue_id, sport_id, name, surface_type, capacity, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 'available', NOW(), NOW())`,
            [req.tenantId, venueId, sportId, name, surfaceType || null, capacity || null],
        );
        const fieldId = Number(fieldRes.insertId);

        for (let day = 0; day <= 6; day += 1) {
            await connection.execute(
                `INSERT INTO operating_hours (tenant_id, field_id, day_of_week, open_time, close_time, is_closed, created_at, updated_at)
                 VALUES (?, ?, ?, '07:00:00', '22:00:00', 0, NOW(), NOW())`,
                [req.tenantId, fieldId, day],
            );
        }
        await connection.execute(
            `INSERT INTO field_prices (tenant_id, field_id, pricing_type, day_of_week, start_time, end_time, price, is_active, created_at, updated_at)
             VALUES (?, ?, 'hourly', NULL, '07:00:00', '22:00:00', ?, 1, NOW(), NOW())`,
            [req.tenantId, fieldId, price],
        );
        await connection.execute(
            `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
             VALUES (?, ?, 'field.created', 'field', ?, ?, NOW(), NOW())`,
            [req.tenantId, req.user.id, fieldId, req.ip],
        );

        await connection.commit();
        transactionStarted = false;
        res.status(201).json({
            field: {
                id: fieldId,
                name,
                status: 'available',
                surface_type: surfaceType || null,
                capacity: capacity || null,
                venue_id: venueId,
                sport_id: sportId,
                venue_name: venueRows[0].name,
                sport_name: sportRows[0].name,
                starting_price: price,
            },
        });
    } catch (error) {
        if (transactionStarted) await connection.rollback();
        next(error);
    } finally {
        connection.release();
    }
});

app.patch('/api/tenant/fields/:fieldId', requireCsrf, async (req, res, next) => {
    const fieldId = /^\d+$/.test(req.params.fieldId) ? Number(req.params.fieldId) : 0;
    const status = typeof req.body?.status === 'string' ? req.body.status.trim() : '';
    const name = typeof req.body?.name === 'string' ? req.body.name.trim() : '';
    if (!Number.isSafeInteger(fieldId) || fieldId < 1) {
        res.status(400).json({ message: 'ID lapangan tidak valid.' });
        return;
    }
    if (status && !['available', 'maintenance', 'inactive'].includes(status)) {
        res.status(400).json({ message: 'Status lapangan tidak valid.' });
        return;
    }
    if (name && (name.length < 2 || name.length > 150)) {
        res.status(400).json({ message: 'Nama lapangan minimal 2 karakter.' });
        return;
    }

    try {
        const updates = [];
        const params = [];
        if (status) {
            updates.push('status = ?');
            params.push(status);
        }
        if (name) {
            updates.push('name = ?');
            params.push(name);
        }
        if (updates.length === 0) {
            res.status(400).json({ message: 'Tidak ada perubahan yang dikirim.' });
            return;
        }
        updates.push('updated_at = NOW()');
        params.push(fieldId, req.tenantId);

        const [result] = await pool.execute(
            `UPDATE fields SET ${updates.join(', ')} WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL`,
            params,
        );
        if (result.affectedRows === 0) {
            res.status(404).json({ message: 'Lapangan tidak ditemukan.' });
            return;
        }
        await pool.execute(
            `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
             VALUES (?, ?, 'field.updated', 'field', ?, ?, NOW(), NOW())`,
            [req.tenantId, req.user.id, fieldId, req.ip],
        );
        res.json({ id: fieldId, status: status || undefined, name: name || undefined });
    } catch (error) {
        next(error);
    }
});

app.delete('/api/tenant/fields/:fieldId', requireCsrf, async (req, res, next) => {
    const fieldId = /^\d+$/.test(req.params.fieldId) ? Number(req.params.fieldId) : 0;
    if (!Number.isSafeInteger(fieldId) || fieldId < 1) {
        res.status(400).json({ message: 'ID lapangan tidak valid.' });
        return;
    }

    try {
        const [result] = await pool.execute(
            "UPDATE fields SET deleted_at = NOW(), status = 'inactive', updated_at = NOW() WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL",
            [fieldId, req.tenantId],
        );
        if (result.affectedRows === 0) {
            res.status(404).json({ message: 'Lapangan tidak ditemukan.' });
            return;
        }
        await pool.execute(
            `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
             VALUES (?, ?, 'field.deleted', 'field', ?, ?, NOW(), NOW())`,
            [req.tenantId, req.user.id, fieldId, req.ip],
        );
        res.json({ id: fieldId, deleted: true });
    } catch (error) {
        next(error);
    }
});

app.get('/api/tenant/reservations', async (req, res, next) => {
    const status = typeof req.query.status === 'string' ? req.query.status.trim() : '';
    const allowedStatuses = ['pending_payment', 'pending_confirmation', 'confirmed', 'cancelled', 'rejected', 'expired'];
    if (status && !allowedStatuses.includes(status)) {
        res.status(400).json({ message: 'Filter status tidak valid.' });
        return;
    }

    try {
        const whereStatus = status ? 'AND reservations.status = ?' : '';
        const params = status ? [req.tenantId, status] : [req.tenantId];
        const [reservations] = await pool.execute(
            `SELECT reservations.id, reservations.reservation_code, reservations.status,
                    DATE_FORMAT(reservations.start_datetime, '%Y-%m-%d %H:%i') AS start_datetime,
                    DATE_FORMAT(reservations.end_datetime, '%H:%i') AS end_time,
                    reservations.total_amount, reservations.customer_note,
                    users.name AS customer_name, users.email AS customer_email,
                    (SELECT fields.name
                     FROM reservation_details
                     INNER JOIN fields ON fields.id = reservation_details.field_id
                       AND fields.tenant_id = reservation_details.tenant_id
                     WHERE reservation_details.tenant_id = reservations.tenant_id
                       AND reservation_details.reservation_id = reservations.id
                     LIMIT 1) AS field_name,
                    (SELECT payments.status
                     FROM payments
                     WHERE payments.tenant_id = reservations.tenant_id
                       AND payments.reservation_id = reservations.id
                     ORDER BY payments.id DESC
                     LIMIT 1) AS payment_status
             FROM reservations
             INNER JOIN users ON users.id = reservations.customer_id
             WHERE reservations.tenant_id = ? ${whereStatus}
             ORDER BY reservations.created_at DESC
             LIMIT 100`,
            params,
        );
        res.json({ reservations });
    } catch (error) {
        next(error);
    }
});

app.patch('/api/tenant/reservations/:reservationId/status', requireCsrf, async (req, res, next) => {
    const reservationId = /^\d+$/.test(req.params.reservationId) ? Number(req.params.reservationId) : 0;
    const nextStatus = typeof req.body?.status === 'string' ? req.body.status.trim() : '';
    if (!Number.isSafeInteger(reservationId) || reservationId < 1 || !['confirmed', 'rejected'].includes(nextStatus)) {
        res.status(400).json({ message: 'Permintaan pembaruan status reservasi tidak valid.' });
        return;
    }

    try {
        const [result] = await pool.execute(
            `UPDATE reservations
             SET status = ?, updated_at = NOW()
             WHERE id = ? AND tenant_id = ? AND status IN ('pending_payment', 'pending_confirmation')`,
            [nextStatus, reservationId, req.tenantId],
        );
        if (result.affectedRows === 0) {
            res.status(404).json({ message: 'Reservasi tidak ditemukan atau status sudah final.' });
            return;
        }
        await pool.execute(
            `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
             VALUES (?, ?, ?, 'reservation', ?, ?, NOW(), NOW())`,
            [req.tenantId, req.user.id, `reservation.status.${nextStatus}`, reservationId, req.ip],
        );
        res.json({ id: reservationId, status: nextStatus });
    } catch (error) {
        next(error);
    }
});

app.get('/api/tenant/payments', async (req, res, next) => {
    try {
        const [payments] = await pool.execute(
            `SELECT payments.id, payments.transaction_code, payments.status,
                    payments.payment_method, payments.reference,
                    payments.amount, payments.amount_paid,
                    DATE_FORMAT(payments.created_at, '%Y-%m-%d %H:%i') AS created_at,
                    reservations.reservation_code,
                    users.name AS customer_name
             FROM payments
             INNER JOIN reservations ON reservations.id = payments.reservation_id
               AND reservations.tenant_id = payments.tenant_id
             LEFT JOIN users ON users.id = payments.customer_id
             WHERE payments.tenant_id = ?
             ORDER BY payments.created_at DESC
             LIMIT 100`,
            [req.tenantId],
        );
        res.json({ payments });
    } catch (error) {
        next(error);
    }
});

app.patch('/api/tenant/payments/:paymentId/status', requireCsrf, async (req, res, next) => {
    const paymentId = /^\d+$/.test(req.params.paymentId) ? Number(req.params.paymentId) : 0;
    const nextStatus = typeof req.body?.status === 'string' ? req.body.status.trim() : '';
    if (!Number.isSafeInteger(paymentId) || paymentId < 1 || !['verified', 'rejected'].includes(nextStatus)) {
        res.status(400).json({ message: 'Permintaan pembaruan status pembayaran tidak valid.' });
        return;
    }

    try {
        const [result] = nextStatus === 'verified'
            ? await pool.execute(
                `UPDATE payments
                 SET status = 'verified',
                     amount_paid = COALESCE(amount_paid, amount),
                     verified_by = ?,
                     verified_at = NOW(),
                     paid_at = COALESCE(paid_at, NOW()),
                     updated_at = NOW()
                 WHERE id = ? AND tenant_id = ? AND status IN ('unpaid', 'waiting_verification', 'cash_due')`,
                [req.user.id, paymentId, req.tenantId],
            )
            : await pool.execute(
                `UPDATE payments
                 SET status = 'rejected',
                     verified_by = ?,
                     verified_at = NOW(),
                     updated_at = NOW()
                 WHERE id = ? AND tenant_id = ? AND status IN ('unpaid', 'waiting_verification', 'cash_due')`,
                [req.user.id, paymentId, req.tenantId],
            );

        if (result.affectedRows === 0) {
            res.status(404).json({ message: 'Pembayaran tidak ditemukan atau status sudah final.' });
            return;
        }
        await pool.execute(
            `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
             VALUES (?, ?, ?, 'payment', ?, ?, NOW(), NOW())`,
            [req.tenantId, req.user.id, `payment.status.${nextStatus}`, paymentId, req.ip],
        );
        res.json({ id: paymentId, status: nextStatus });
    } catch (error) {
        next(error);
    }
});

app.get('/api/tenant/profile', async (req, res, next) => {
    try {
        const [rows] = await pool.execute(
            "SELECT id, name, slug, status, DATE_FORMAT(created_at, '%Y-%m-%d') AS created_at FROM tenants WHERE id = ? LIMIT 1",
            [req.tenantId],
        );
        if (rows.length === 0) {
            res.status(404).json({ message: 'Tenant tidak ditemukan.' });
            return;
        }
        res.json({ tenant: rows[0] });
    } catch (error) {
        next(error);
    }
});

if (process.env.NODE_ENV === 'production' && !process.env.VERCEL) {
    const frontendBuild = path.resolve(currentDirectory, '../frontend/dist');
    app.use(express.static(frontendBuild));
    app.get('/{*path}', (_req, res) => res.sendFile(path.join(frontendBuild, 'index.html')));
}

app.use((error, _req, res, _next) => {
    console.error(error);
    if (res.headersSent) {
        return;
    }

    res.status(500).json({ message: 'Terjadi kesalahan pada server.' });
});

if (!process.env.VERCEL) {
    app.listen(port, () => {
        console.log(`JavaScript API listening on port ${port}`);
    });
}

export { app };
export default app;
