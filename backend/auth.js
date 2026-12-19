import bcrypt from 'bcryptjs';
import { createHash, randomBytes, timingSafeEqual } from 'node:crypto';
import { z } from 'zod';
import { pool } from './db.js';
import { isEmailDeliveryConfigured, sendVerificationEmail } from './mailer.js';

const loginSchema = z.object({
    email: z.string().email().max(150),
    password: z.string().min(1).max(200),
    tenant_slug: z.string().trim().max(150).optional().or(z.literal('')),
});

const registrationSchema = z.object({
    name: z.string().trim().min(2).max(150),
    email: z.string().trim().email().max(150),
    password: z.string().min(12).max(200),
    password_confirmation: z.string().min(1).max(200),
}).strict().refine((data) => data.password === data.password_confirmation, {
    message: 'Konfirmasi kata sandi tidak cocok.',
    path: ['password_confirmation'],
});

const verificationSchema = z.object({
    token: z.string().regex(/^[a-f\d]{64}$/i),
});

function hashVerificationToken(token) {
    return createHash('sha256').update(token).digest('hex');
}

export function requireCsrf(req, res, next) {
    const expected = req.session?.csrfToken;
    const received = req.get('x-csrf-token');

    if (
        typeof expected !== 'string'
        || typeof received !== 'string'
        || expected.length !== received.length
        || !timingSafeEqual(Buffer.from(expected), Buffer.from(received))
    ) {
        res.status(403).json({ message: 'Token keamanan tidak valid. Muat ulang halaman lalu coba kembali.' });
        return;
    }

    next();
}

export async function loadCurrentUser(req, res, next) {
    try {
        if (!req.session?.userId) {
            next();
            return;
        }

        const [users] = await pool.execute(
            'SELECT id, tenant_id, name, email, email_verified_at, status FROM users WHERE id = ? LIMIT 1',
            [req.session.userId],
        );
        const user = users[0];

        if (!user || user.status !== 'active') {
            req.session.destroy((error) => {
                if (error) {
                    next(error);
                    return;
                }

                next();
            });
            return;
        }

        const [roles] = await pool.execute(
            `SELECT roles.name, role_user.tenant_id
             FROM role_user
             INNER JOIN roles ON roles.id = role_user.role_id
             WHERE role_user.user_id = ?`,
            [user.id],
        );
        const [permissions] = await pool.execute(
            `SELECT DISTINCT permissions.name
             FROM role_user
             INNER JOIN role_permission ON role_permission.role_id = role_user.role_id
             INNER JOIN permissions ON permissions.id = role_permission.permission_id
             WHERE role_user.user_id = ?`,
            [user.id],
        );

        req.user = {
            id: Number(user.id),
            tenantId: user.tenant_id === null ? null : Number(user.tenant_id),
            name: user.name,
            email: user.email,
            emailVerifiedAt: user.email_verified_at,
            status: user.status,
            roles: roles.map((role) => ({
                name: role.name,
                tenantId: role.tenant_id === null ? null : Number(role.tenant_id),
            })),
            permissions: permissions.map((permission) => permission.name),
        };
        req.currentTenantId = req.session.tenantId ?? req.user.tenantId;
        next();
    } catch (error) {
        next(error);
    }
}

export function requireAuth(req, res, next) {
    if (!req.user) {
        res.status(401).json({ message: 'Silakan masuk terlebih dahulu.' });
        return;
    }

    next();
}

export function requireVerified(req, res, next) {
    if (!req.user?.emailVerifiedAt) {
        res.status(403).json({ message: 'Verifikasi email diperlukan untuk menggunakan fitur ini.' });
        return;
    }

    next();
}

export function requireRole(...allowedRoles) {
    return (req, res, next) => {
        if (!req.user || !req.user.roles.some((role) => allowedRoles.includes(role.name))) {
            res.status(403).json({ message: 'Anda tidak memiliki akses ke fitur ini.' });
            return;
        }

        next();
    };
}

export function requirePermission(permission) {
    return (req, res, next) => {
        if (!req.user?.permissions.includes(permission)) {
            res.status(403).json({ message: 'Akun ini tidak memiliki izin untuk tindakan tersebut.' });
            return;
        }

        next();
    };
}

export function requireTenantAdmin(req, res, next) {
    const role = req.user?.roles.find((candidate) => candidate.name === 'tenant-admin');
    if (!role || role.tenantId === null || role.tenantId !== req.user.tenantId) {
        res.status(403).json({ message: 'Akses Admin Tenant diperlukan.' });
        return;
    }

    req.tenantId = req.user.tenantId;
    next();
}

export async function registerCustomer(req, res, next) {
    const parsed = registrationSchema.safeParse(req.body);
    if (!parsed.success) {
        res.status(422).json({
            message: 'Data pendaftaran tidak valid.',
            errors: parsed.error.flatten().fieldErrors,
        });
        return;
    }

    if (!isEmailDeliveryConfigured()) {
        res.status(503).json({ message: 'Pendaftaran sementara tidak tersedia karena email verifikasi belum dikonfigurasi.' });
        return;
    }

    const { name, password } = parsed.data;
    const email = parsed.data.email.toLowerCase();
    const passwordHash = await bcrypt.hash(password, 12);
    const token = randomBytes(32).toString('hex');
    const tokenHash = hashVerificationToken(token);
    const connection = await pool.getConnection();
    let transactionStarted = false;

    try {
        await connection.beginTransaction();
        transactionStarted = true;

        const [existingUsers] = await connection.execute(
            'SELECT id FROM users WHERE email = ? LIMIT 1',
            [email],
        );
        if (existingUsers.length > 0) {
            await connection.rollback();
            transactionStarted = false;
            res.status(409).json({ message: 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.' });
            return;
        }

        const [customerRoles] = await connection.execute(
            'SELECT id FROM roles WHERE name = ? LIMIT 1',
            ['customer'],
        );
        if (customerRoles.length === 0) {
            await connection.rollback();
            transactionStarted = false;
            res.status(503).json({ message: 'Pendaftaran belum siap. Role pelanggan belum disiapkan.' });
            return;
        }

        const [userResult] = await connection.execute(
            `INSERT INTO users
                (tenant_id, name, email, email_verified_at, password, status, created_at, updated_at)
             VALUES (NULL, ?, ?, NULL, ?, 'active', NOW(), NOW())`,
            [name, email, passwordHash],
        );
        const userId = Number(userResult.insertId);

        await connection.execute(
            `INSERT INTO role_user (tenant_id, user_id, role_id, assigned_at)
             VALUES (NULL, ?, ?, NOW())`,
            [userId, customerRoles[0].id],
        );
        await connection.execute(
            `INSERT INTO email_verification_tokens (user_id, token_hash, expires_at, created_at, updated_at)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW(), NOW())`,
            [userId, tokenHash],
        );
        await connection.execute(
            `INSERT INTO audit_logs
                (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
             VALUES (NULL, ?, 'auth.register', 'user', ?, ?, NOW(), NOW())`,
            [userId, userId, req.ip],
        );

        try {
            await sendVerificationEmail({ email, name, token });
        } catch (mailError) {
            await connection.rollback();
            transactionStarted = false;
            console.error('Registration verification email failed:', mailError);
            res.status(503).json({ message: 'Email verifikasi gagal dikirim. Akun belum dibuat; coba kembali.' });
            return;
        }

        await connection.commit();
        transactionStarted = false;
        res.status(201).json({
            message: 'Pendaftaran berhasil. Periksa email untuk memverifikasi akun sebelum masuk.',
            email,
        });
    } catch (error) {
        if (transactionStarted) {
            await connection.rollback();
        }
        if (error.code === 'ER_DUP_ENTRY') {
            res.status(409).json({ message: 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.' });
            return;
        }
        next(error);
    } finally {
        connection.release();
    }
}

export async function verifyCustomerEmail(req, res, next) {
    const parsed = verificationSchema.safeParse(req.body);
    if (!parsed.success) {
        res.status(422).json({ message: 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.' });
        return;
    }

    const connection = await pool.getConnection();
    let transactionStarted = false;
    try {
        await connection.beginTransaction();
        transactionStarted = true;

        const [tokens] = await connection.execute(
            `SELECT user_id FROM email_verification_tokens
             WHERE token_hash = ? AND expires_at > NOW()
             LIMIT 1 FOR UPDATE`,
            [hashVerificationToken(parsed.data.token)],
        );
        if (tokens.length === 0) {
            await connection.rollback();
            transactionStarted = false;
            res.status(422).json({ message: 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.' });
            return;
        }

        const userId = tokens[0].user_id;
        await connection.execute(
            'UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()), updated_at = NOW() WHERE id = ?',
            [userId],
        );
        await connection.execute(
            'DELETE FROM email_verification_tokens WHERE user_id = ?',
            [userId],
        );
        await connection.execute(
            `INSERT INTO audit_logs
                (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
             VALUES (NULL, ?, 'auth.email_verified', 'user', ?, ?, NOW(), NOW())`,
            [userId, userId, req.ip],
        );

        await connection.commit();
        transactionStarted = false;
        res.json({ message: 'Email berhasil diverifikasi. Silakan masuk.' });
    } catch (error) {
        if (transactionStarted) {
            await connection.rollback();
        }
        next(error);
    } finally {
        connection.release();
    }
}

export async function resendCustomerVerification(req, res, next) {
    if (req.user.emailVerifiedAt) {
        res.status(409).json({ message: 'Email akun ini sudah diverifikasi.' });
        return;
    }
    if (!isEmailDeliveryConfigured()) {
        res.status(503).json({ message: 'Pengiriman email verifikasi belum dikonfigurasi.' });
        return;
    }

    const token = randomBytes(32).toString('hex');
    const connection = await pool.getConnection();
    let transactionStarted = false;
    try {
        await connection.beginTransaction();
        transactionStarted = true;

        await connection.execute(
            `INSERT INTO email_verification_tokens (user_id, token_hash, expires_at, created_at, updated_at)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                token_hash = VALUES(token_hash),
                expires_at = VALUES(expires_at),
                updated_at = VALUES(updated_at)`,
            [req.user.id, hashVerificationToken(token)],
        );
        try {
            await sendVerificationEmail({
                email: req.user.email,
                name: req.user.name,
                token,
            });
        } catch (mailError) {
            await connection.rollback();
            transactionStarted = false;
            console.error('Resent verification email failed:', mailError);
            res.status(503).json({ message: 'Email verifikasi gagal dikirim. Coba kembali beberapa saat lagi.' });
            return;
        }

        await connection.commit();
        transactionStarted = false;
        res.json({ message: 'Tautan verifikasi baru telah dikirim ke email akun Anda.' });
    } catch (error) {
        if (transactionStarted) {
            await connection.rollback();
        }
        next(error);
    } finally {
        connection.release();
    }
}

export async function login(req, res, next) {
    try {
        const parsed = loginSchema.safeParse(req.body);
        if (!parsed.success) {
            res.status(422).json({
                message: 'Data login tidak valid.',
                errors: parsed.error.flatten().fieldErrors,
            });
            return;
        }

        const email = parsed.data.email.trim().toLowerCase();
        const tenantSlug = parsed.data.tenant_slug?.trim().toLowerCase();
        let tenant = null;

        if (tenantSlug) {
            const [tenants] = await pool.execute(
                'SELECT id, status FROM tenants WHERE slug = ? LIMIT 1',
                [tenantSlug],
            );
            tenant = tenants[0] ?? null;
            if (!tenant || tenant.status !== 'active') {
                res.status(422).json({ message: 'Email, password, atau tenant tidak cocok.' });
                return;
            }
        }

        const [users] = await pool.execute(
            'SELECT id, tenant_id, name, email, password, email_verified_at, status FROM users WHERE email = ? LIMIT 1',
            [email],
        );
        const user = users[0];

        if (
            !user
            || user.status !== 'active'
            || !(await bcrypt.compare(parsed.data.password, user.password))
        ) {
            res.status(422).json({ message: 'Email, password, atau tenant tidak cocok.' });
            return;
        }

        const [roleRows] = await pool.execute(
            `SELECT roles.name, role_user.tenant_id
             FROM role_user
             INNER JOIN roles ON roles.id = role_user.role_id
             WHERE role_user.user_id = ?`,
            [user.id],
        );
        const roles = roleRows.map((role) => ({
            name: role.name,
            tenantId: role.tenant_id === null ? null : Number(role.tenant_id),
        }));
        const roleNames = roles.map((role) => role.name);
        const isSuperAdmin = roleNames.includes('super-admin');
        const tenantAdminRole = roles.find((role) => role.name === 'tenant-admin');
        const isCustomer = roleNames.includes('customer');

        if (!tenant && tenantAdminRole?.tenantId !== null && tenantAdminRole?.tenantId !== undefined) {
            const [tenants] = await pool.execute(
                'SELECT id, status FROM tenants WHERE id = ? LIMIT 1',
                [tenantAdminRole.tenantId],
            );
            tenant = tenants[0] ?? null;
        }

        if (
            !(isSuperAdmin || tenantAdminRole || isCustomer)
            || (tenantAdminRole && (
                !tenant
                || tenant.status !== 'active'
                || Number(user.tenant_id) !== Number(tenant.id)
                || Number(tenantAdminRole.tenantId) !== Number(tenant.id)
            ))
            || (isCustomer && user.tenant_id !== null)
        ) {
            res.status(422).json({ message: 'Email, password, atau tenant tidak cocok.' });
            return;
        }

        if (isCustomer && tenant) {
            await pool.execute(
                `INSERT IGNORE INTO customer_tenants (tenant_id, user_id, created_at, updated_at)
                 VALUES (?, ?, NOW(), NOW())`,
                [tenant.id, user.id],
            );
        }

        const csrfToken = req.session.csrfToken;
        await new Promise((resolve, reject) => {
            req.session.regenerate((error) => (error ? reject(error) : resolve()));
        });
        req.session.csrfToken = csrfToken;
        req.session.userId = Number(user.id);
        req.session.tenantId = tenant ? Number(tenant.id) : null;

        await new Promise((resolve, reject) => {
            req.session.save((error) => (error ? reject(error) : resolve()));
        });

        await pool.execute(
            `INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, ip_address, created_at, updated_at)
             VALUES (?, ?, 'auth.login', 'user', ?, ?, NOW(), NOW())`,
            [tenant?.id ?? user.tenant_id, user.id, user.id, req.ip],
        );

        res.json({
            user: {
                id: Number(user.id),
                name: user.name,
                email: user.email,
                emailVerifiedAt: user.email_verified_at,
                roles,
                tenantId: tenant ? Number(tenant.id) : (user.tenant_id === null ? null : Number(user.tenant_id)),
            },
        });
    } catch (error) {
        next(error);
    }
}
