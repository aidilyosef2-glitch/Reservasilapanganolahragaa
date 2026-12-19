import 'dotenv/config';
import bcrypt from 'bcryptjs';
import { pool } from './db.js';

const connection = await pool.getConnection();

async function ensureRoleId(roleName) {
    const [rows] = await connection.execute('SELECT id FROM roles WHERE name = ? LIMIT 1', [roleName]);
    if (rows.length === 0) {
        throw new Error(`Role "${roleName}" belum tersedia. Jalankan "npm run db:seed" terlebih dahulu.`);
    }
    return Number(rows[0].id);
}

async function ensureSportId(slug) {
    const [rows] = await connection.execute('SELECT id FROM sports WHERE slug = ? LIMIT 1', [slug]);
    if (rows.length === 0) {
        throw new Error(`Olahraga "${slug}" belum tersedia. Jalankan "npm run db:seed" terlebih dahulu.`);
    }
    return Number(rows[0].id);
}

async function upsertTenant({ name, slug, email, address, phone }) {
    const [existing] = await connection.execute('SELECT id FROM tenants WHERE slug = ? LIMIT 1', [slug]);
    if (existing.length > 0) {
        return Number(existing[0].id);
    }
    const [res] = await connection.execute(
        `INSERT INTO tenants (name, slug, email, address, phone, status, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, 'active', NOW(), NOW())`,
        [name, slug, email, address, phone],
    );
    return Number(res.insertId);
}

async function upsertUser({ tenantId, name, email, passwordHash, roleId, roleTenantId }) {
    const [existing] = await connection.execute('SELECT id FROM users WHERE email = ? LIMIT 1', [email]);
    let userId;
    if (existing.length > 0) {
        userId = Number(existing[0].id);
    } else {
        const [res] = await connection.execute(
            `INSERT INTO users (tenant_id, name, email, email_verified_at, password, status, created_at, updated_at)
             VALUES (?, ?, ?, NOW(), ?, 'active', NOW(), NOW())`,
            [tenantId, name, email, passwordHash],
        );
        userId = Number(res.insertId);
    }

    await connection.execute(
        `INSERT IGNORE INTO role_user (tenant_id, user_id, role_id, assigned_at)
         VALUES (?, ?, ?, NOW())`,
        [roleTenantId, userId, roleId],
    );
    return userId;
}

async function upsertVenue({ tenantId, name, slug, address, phone, email, description }) {
    const [existing] = await connection.execute(
        'SELECT id FROM venues WHERE tenant_id = ? AND slug = ? LIMIT 1',
        [tenantId, slug],
    );
    if (existing.length > 0) {
        return Number(existing[0].id);
    }
    const [res] = await connection.execute(
        `INSERT INTO venues (tenant_id, name, slug, address, phone, email, description, status, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW(), NOW())`,
        [tenantId, name, slug, address, phone, email, description],
    );
    return Number(res.insertId);
}

async function upsertField({ tenantId, venueId, sportId, name, description, surfaceType, capacity, dimensions, price, photoPath, photoAlt }) {
    const [existing] = await connection.execute(
        'SELECT id FROM fields WHERE tenant_id = ? AND venue_id = ? AND name = ? LIMIT 1',
        [tenantId, venueId, name],
    );
    let fieldId;
    if (existing.length > 0) {
        fieldId = Number(existing[0].id);
    } else {
        const [res] = await connection.execute(
            `INSERT INTO fields (tenant_id, venue_id, sport_id, name, description, surface_type, capacity, dimensions, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'available', NOW(), NOW())`,
            [tenantId, venueId, sportId, name, description, surfaceType, capacity, dimensions],
        );
        fieldId = Number(res.insertId);
    }

    for (let day = 0; day <= 6; day += 1) {
        await connection.execute(
            `INSERT IGNORE INTO operating_hours (tenant_id, field_id, day_of_week, open_time, close_time, is_closed, created_at, updated_at)
             VALUES (?, ?, ?, '07:00:00', '22:00:00', 0, NOW(), NOW())`,
            [tenantId, fieldId, day],
        );
    }

    const [existingPrices] = await connection.execute(
        'SELECT id FROM field_prices WHERE tenant_id = ? AND field_id = ? LIMIT 1',
        [tenantId, fieldId],
    );
    if (existingPrices.length === 0) {
        await connection.execute(
            `INSERT INTO field_prices (tenant_id, field_id, pricing_type, day_of_week, start_time, end_time, price, is_active, created_at, updated_at)
             VALUES (?, ?, 'hourly', NULL, '07:00:00', '22:00:00', ?, 1, NOW(), NOW())`,
            [tenantId, fieldId, price],
        );
    }

    if (photoPath) {
        const [existingPhotos] = await connection.execute(
            'SELECT id FROM field_photos WHERE tenant_id = ? AND field_id = ? LIMIT 1',
            [tenantId, fieldId],
        );
        if (existingPhotos.length === 0) {
            await connection.execute(
                `INSERT INTO field_photos (tenant_id, field_id, path, alt_text, sort_order, created_at, updated_at)
                 VALUES (?, ?, ?, ?, 1, NOW(), NOW())`,
                [tenantId, fieldId, photoPath, photoAlt || name],
            );
        }
    }

    return fieldId;
}

async function ensureFacilities(tenantId, fieldIds, facilityNames) {
    for (const name of facilityNames) {
        const [existing] = await connection.execute(
            'SELECT id FROM facilities WHERE tenant_id = ? AND name = ? LIMIT 1',
            [tenantId, name],
        );
        let facilityId;
        if (existing.length > 0) {
            facilityId = Number(existing[0].id);
        } else {
            const [res] = await connection.execute(
                `INSERT INTO facilities (tenant_id, name, is_active, created_at, updated_at)
                 VALUES (?, ?, 1, NOW(), NOW())`,
                [tenantId, name],
            );
            facilityId = Number(res.insertId);
        }
        for (const fieldId of fieldIds) {
            await connection.execute(
                `INSERT IGNORE INTO facility_field (tenant_id, facility_id, field_id)
                 VALUES (?, ?, ?)`,
                [tenantId, facilityId, fieldId],
            );
        }
    }
}

async function ensurePaymentMethods(tenantId, tenantName) {
    const methods = [
        {
            displayName: 'QRIS',
            methodType: 'qris',
            instructions: 'Pindai kode QRIS menggunakan aplikasi mobile banking atau e-wallet (GoPay, OVO, DANA, ShopeePay, BCA Mobile, Livin).',
            details: {
                merchant_name: tenantName,
                nmid: `ID1026000${String(tenantId).padStart(6, '0')}`,
            },
        },
        {
            displayName: 'E-Wallet (GoPay / OVO / DANA)',
            methodType: 'ewallet',
            instructions: 'Kirim sesuai total tagihan ke nomor E-Wallet pengelola di bawah ini, lalu masukkan nama pengirim atau nomor referensi.',
            details: {
                provider: 'GoPay / OVO / DANA / ShopeePay',
                account_number: `0812-8800-0${String(tenantId).padStart(3, '0')}`,
                account_name: tenantName,
            },
        },
        {
            displayName: 'Transfer Bank (BCA / Mandiri)',
            methodType: 'bank_transfer',
            instructions: 'Transfer tepat sesuai nominal tagihan ke rekening resmi pengelola venue, lalu konfirmasi pembayaran.',
            details: {
                bank_name: tenantId === 1 ? 'Bank BCA' : 'Bank Mandiri',
                account_number: tenantId === 1 ? '5210-8899-12' : '1300-0991-2281',
                account_name: tenantName,
            },
        },
    ];

    for (const method of methods) {
        const [existing] = await connection.execute(
            'SELECT id FROM payment_methods WHERE tenant_id = ? AND display_name = ? LIMIT 1',
            [tenantId, method.displayName],
        );
        if (existing.length === 0) {
            await connection.execute(
                `INSERT INTO payment_methods (tenant_id, display_name, method_type, instructions, details, is_active, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 1, NOW(), NOW())`,
                [tenantId, method.displayName, method.methodType, method.instructions, JSON.stringify(method.details)],
            );
        }
    }
}

try {
    await connection.beginTransaction();

    const superAdminRoleId = await ensureRoleId('super-admin');
    const tenantAdminRoleId = await ensureRoleId('tenant-admin');
    const customerRoleId = await ensureRoleId('customer');

    const futsalId = await ensureSportId('futsal');
    const badmintonId = await ensureSportId('badminton');
    const miniSoccerId = await ensureSportId('mini-soccer');
    const basketId = await ensureSportId('basket');
    const tenisId = await ensureSportId('tenis');

    const superAdminHash = await bcrypt.hash('ArenaSuperAdmin123!', 12);
    const adminHash = await bcrypt.hash('ArenaAdmin123!', 12);
    const customerHash = await bcrypt.hash('ArenaCustomer123!', 12);

    await upsertUser({
        tenantId: null,
        name: 'Super Admin ARENA',
        email: 'superadmin@arena.id',
        passwordHash: superAdminHash,
        roleId: superAdminRoleId,
        roleTenantId: null,
    });

    const customerId = await upsertUser({
        tenantId: null,
        name: 'Budi Santoso',
        email: 'pelanggan@arena.id',
        passwordHash: customerHash,
        roleId: customerRoleId,
        roleTenantId: null,
    });

    // Tenant 1: Gelora Nusantara
    const t1Id = await upsertTenant({
        name: 'Gelora Nusantara Sport Center',
        slug: 'gelora-nusantara',
        email: 'info@geloranusantara.id',
        address: 'Jl. Jenderal Sudirman No. 45, Jakarta Pusat',
        phone: '021-5550101',
    });
    const t1AdminId = await upsertUser({
        tenantId: t1Id,
        name: 'Andi Wijaya',
        email: 'admin@geloranusantara.id',
        passwordHash: adminHash,
        roleId: tenantAdminRoleId,
        roleTenantId: t1Id,
    });
    const v1Id = await upsertVenue({
        tenantId: t1Id,
        name: 'Gelora Nusantara Arena',
        slug: 'gelora-nusantara-arena',
        address: 'Jl. Jenderal Sudirman No. 45, Jakarta Pusat',
        phone: '021-5550101',
        email: 'info@geloranusantara.id',
        description: 'Kompleks olahraga indoor berstandar nasional di pusat kota Jakarta.',
    });
    const f1Id = await upsertField({
        tenantId: t1Id,
        venueId: v1Id,
        sportId: futsalId,
        name: 'Lapangan Futsal Utama A',
        description: 'Lapangan futsal indoor dengan rumput sintetis berstandar FIFA dan pencahayaan LED merata.',
        surfaceType: 'Rumput Sintetis',
        capacity: 14,
        dimensions: '30m x 18m',
        price: 150000,
        photoPath: 'fields/futsal.jpg',
        photoAlt: 'Lapangan Futsal Utama A Gelora Nusantara',
    });
    const f2Id = await upsertField({
        tenantId: t1Id,
        venueId: v1Id,
        sportId: badmintonId,
        name: 'Lapangan Badminton Hall 1',
        description: 'Lapangan bulu tangkis indoor berkarpet vinyl anti-slip dengan sirkulasi udara sejuk.',
        surfaceType: 'Karpet Vinyl',
        capacity: 4,
        dimensions: '13.4m x 6.1m',
        price: 85000,
        photoPath: 'fields/badminton.jpg',
        photoAlt: 'Lapangan Badminton Hall 1 Gelora Nusantara',
    });
    await ensureFacilities(t1Id, [f1Id, f2Id], ['Parkir Luas', 'Ruang Ganti & Shower', 'Pencahayaan LED', 'Kantin']);
    await ensurePaymentMethods(t1Id, 'Gelora Nusantara Sport Center');

    // Tenant 2: Sentra Olahraga Mandiri
    const t2Id = await upsertTenant({
        name: 'Sentra Olahraga Mandiri',
        slug: 'sentra-mandiri',
        email: 'halo@sentramandiri.id',
        address: 'Jl. Asia Afrika No. 112, Bandung',
        phone: '022-4208899',
    });
    await upsertUser({
        tenantId: t2Id,
        name: 'Rina Kusuma',
        email: 'admin@sentramandiri.id',
        passwordHash: adminHash,
        roleId: tenantAdminRoleId,
        roleTenantId: t2Id,
    });
    const v2Id = await upsertVenue({
        tenantId: t2Id,
        name: 'Sentra Mandiri Complex',
        slug: 'sentra-mandiri-complex',
        address: 'Jl. Asia Afrika No. 112, Bandung',
        phone: '022-4208899',
        email: 'halo@sentramandiri.id',
        description: 'Fasilitas olahraga terpadu dengan area terbuka dan gedung serbaguna.',
    });
    const f3Id = await upsertField({
        tenantId: t2Id,
        venueId: v2Id,
        sportId: miniSoccerId,
        name: 'Lapangan Mini Soccer A',
        description: 'Lapangan mini soccer outdoor dengan rumput sintetis premium dan tribun penonton.',
        surfaceType: 'Rumput Sintetis FIFA',
        capacity: 18,
        dimensions: '50m x 30m',
        price: 350000,
        photoPath: 'fields/mini-soccer.jpg',
        photoAlt: 'Lapangan Mini Soccer A Sentra Mandiri',
    });
    const f4Id = await upsertField({
        tenantId: t2Id,
        venueId: v2Id,
        sportId: basketId,
        name: 'Lapangan Basket Indoor',
        description: 'Lapangan basket indoor berlantai kayu parket maple dan papan pantul akrilik.',
        surfaceType: 'Kayu Parket',
        capacity: 10,
        dimensions: '28m x 15m',
        price: 200000,
        photoPath: 'fields/basket.jpg',
        photoAlt: 'Lapangan Basket Indoor Sentra Mandiri',
    });
    const f5Id = await upsertField({
        tenantId: t2Id,
        venueId: v2Id,
        sportId: tenisId,
        name: 'Lapangan Tenis Hardcourt',
        description: 'Lapangan tenis outdoor dengan permukaan acrylic hardcourt yang terawat.',
        surfaceType: 'Hard Court',
        capacity: 4,
        dimensions: '23.7m x 10.9m',
        price: 120000,
        photoPath: 'fields/tenis.jpg',
        photoAlt: 'Lapangan Tenis Hardcourt Sentra Mandiri',
    });
    await ensureFacilities(t2Id, [f3Id, f4Id, f5Id], ['Parkir Mobil & Motor', 'Loker', 'Mushola', 'Toilet Bersih']);
    await ensurePaymentMethods(t2Id, 'Sentra Olahraga Mandiri');

    // Customer membership & sample reservation + payment
    await connection.execute(
        'INSERT IGNORE INTO customer_tenants (tenant_id, user_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())',
        [t1Id, customerId],
    );
    await connection.execute(
        'INSERT IGNORE INTO customer_tenants (tenant_id, user_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())',
        [t2Id, customerId],
    );

    const [existingRes] = await connection.execute(
        "SELECT id FROM reservations WHERE tenant_id = ? AND reservation_code = 'RSV-DEMO-001' LIMIT 1",
        [t1Id],
    );
    if (existingRes.length === 0) {
        const [r1] = await connection.execute(
            `INSERT INTO reservations (tenant_id, customer_id, reservation_code, status, start_datetime, end_datetime, hold_expires_at, total_amount, created_at, updated_at)
             VALUES (?, ?, 'RSV-DEMO-001', 'confirmed', DATE_ADD(CURDATE(), INTERVAL 1 DAY) + INTERVAL 16 HOUR, DATE_ADD(CURDATE(), INTERVAL 1 DAY) + INTERVAL 16 HOUR + INTERVAL 15 MINUTE, NULL, 37500, NOW(), NOW())`,
            [t1Id, customerId],
        );
        const r1Id = Number(r1.insertId);
        await connection.execute(
            `INSERT INTO reservation_details (tenant_id, reservation_id, field_id, start_datetime, end_datetime, unit_price, subtotal, duration_minutes, created_at, updated_at)
             VALUES (?, ?, ?, DATE_ADD(CURDATE(), INTERVAL 1 DAY) + INTERVAL 16 HOUR, DATE_ADD(CURDATE(), INTERVAL 1 DAY) + INTERVAL 16 HOUR + INTERVAL 15 MINUTE, 150000, 37500, 15, NOW(), NOW())`,
            [t1Id, r1Id, f1Id],
        );
        await connection.execute(
            `INSERT INTO payments (tenant_id, reservation_id, payment_method, status, amount, amount_paid, transaction_code, customer_id, verified_by, verified_at, paid_at, created_at, updated_at)
             VALUES (?, ?, 'transfer', 'verified', 37500, 37500, 'PAY-DEMO-001', ?, ?, NOW(), NOW(), NOW(), NOW())`,
            [t1Id, r1Id, customerId, t1AdminId],
        );
    }

    await connection.commit();
    console.log('Data demo venue, lapangan, akun, dan reservasi berhasil disiapkan.');
} catch (error) {
    await connection.rollback();
    throw error;
} finally {
    connection.release();
    await pool.end();
}
