import 'dotenv/config';
import { pool } from './db.js';

const permissions = [
    ['tenant.view.all', 'Melihat seluruh tenant', 'tenant'],
    ['tenant.manage_admins', 'Mengelola admin tenant', 'tenant'],
    ['system.activity.view', 'Memantau aktivitas sistem', 'system'],
    ['tenant.dashboard.view', 'Mengakses dashboard tenant', 'tenant'],
    ['tenant.data.view', 'Melihat data tenant sendiri', 'tenant'],
    ['customer.dashboard.view', 'Mengakses halaman pelanggan', 'customer'],
    ['customer.reservation.create', 'Membuat reservasi lapangan', 'customer'],
    ['profile.view', 'Melihat profil sendiri', 'profile'],
    ['profile.update', 'Mengubah profil sendiri', 'profile'],
];

const roles = [
    ['super-admin', 'Super Admin', 'global', [
        'tenant.view.all',
        'tenant.manage_admins',
        'system.activity.view',
    ]],
    ['tenant-admin', 'Admin Tenant', 'tenant', [
        'tenant.dashboard.view',
        'tenant.data.view',
        'profile.view',
        'profile.update',
    ]],
    ['customer', 'Pelanggan', 'tenant', [
        'customer.dashboard.view',
        'customer.reservation.create',
        'profile.view',
        'profile.update',
    ]],
];

const sports = [
    ['Futsal', 'futsal'],
    ['Badminton', 'badminton'],
    ['Basket', 'basket'],
    ['Voli', 'voli'],
    ['Tenis', 'tenis'],
    ['Mini Soccer', 'mini-soccer'],
    ['Olahraga Lainnya', 'olahraga-lainnya'],
];

const connection = await pool.getConnection();
try {
    await connection.beginTransaction();

    const permissionIds = new Map();
    for (const [name, displayName, groupName] of permissions) {
        await connection.execute(
            `INSERT INTO permissions (name, display_name, group_name, created_at, updated_at)
             VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE
                display_name = VALUES(display_name),
                group_name = VALUES(group_name),
                updated_at = VALUES(updated_at)`,
            [name, displayName, groupName],
        );
        const [rows] = await connection.execute(
            'SELECT id FROM permissions WHERE name = ?',
            [name],
        );
        permissionIds.set(name, rows[0].id);
    }

    for (const [name, displayName, scope, rolePermissions] of roles) {
        await connection.execute(
            `INSERT INTO roles (name, display_name, scope, created_at, updated_at)
             VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE
                display_name = VALUES(display_name),
                scope = VALUES(scope),
                updated_at = VALUES(updated_at)`,
            [name, displayName, scope],
        );
        const [rows] = await connection.execute('SELECT id FROM roles WHERE name = ?', [name]);
        const roleId = rows[0].id;

        await connection.execute('DELETE FROM role_permission WHERE role_id = ?', [roleId]);
        for (const permissionName of rolePermissions) {
            await connection.execute(
                'INSERT INTO role_permission (role_id, permission_id) VALUES (?, ?)',
                [roleId, permissionIds.get(permissionName)],
            );
        }
    }

    for (const [name, slug] of sports) {
        await connection.execute(
            `INSERT IGNORE INTO sports (name, slug, tenant_id, is_active, created_at, updated_at)
             VALUES (?, ?, NULL, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)`,
            [name, slug],
        );
    }

    await connection.commit();
    console.log('Role, permission, dan kategori olahraga berhasil disiapkan.');
} catch (error) {
    await connection.rollback();
    throw error;
} finally {
    connection.release();
    await pool.end();
}
