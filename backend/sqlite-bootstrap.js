export function bootstrapSqliteDatabase(db) {
    db.exec(`
    CREATE TABLE IF NOT EXISTS tenants (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        slug TEXT NOT NULL UNIQUE,
        email TEXT NULL,
        address TEXT NULL,
        phone TEXT NULL,
        logo_url TEXT NULL,
        status TEXT NOT NULL DEFAULT 'active',
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS roles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        display_name TEXT NOT NULL,
        scope TEXT NOT NULL DEFAULT 'tenant',
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS permissions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        display_name TEXT NOT NULL,
        group_name TEXT NOT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS role_permission (
        role_id INTEGER NOT NULL,
        permission_id INTEGER NOT NULL,
        PRIMARY KEY (role_id, permission_id)
    );
    CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NULL,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        email_verified_at TEXT NULL,
        password TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'active',
        remember_token TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS role_user (
        tenant_id INTEGER NULL,
        user_id INTEGER NOT NULL,
        role_id INTEGER NOT NULL,
        assigned_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, role_id)
    );
    CREATE TABLE IF NOT EXISTS customer_tenants (
        tenant_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        PRIMARY KEY (tenant_id, user_id)
    );
    CREATE TABLE IF NOT EXISTS sessions (
        id TEXT PRIMARY KEY,
        user_id INTEGER NULL,
        ip_address TEXT NULL,
        user_agent TEXT NULL,
        payload TEXT NOT NULL,
        last_activity INTEGER NOT NULL
    );
    CREATE TABLE IF NOT EXISTS audit_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NULL,
        user_id INTEGER NULL,
        action TEXT NOT NULL,
        entity_type TEXT NULL,
        entity_id INTEGER NULL,
        metadata TEXT NULL,
        ip_address TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS email_verification_tokens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL UNIQUE,
        token_hash TEXT NOT NULL,
        expires_at TEXT NOT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS sports (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NULL,
        name TEXT NOT NULL UNIQUE,
        slug TEXT NOT NULL UNIQUE,
        is_active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS venues (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        slug TEXT NOT NULL,
        address TEXT NOT NULL,
        phone TEXT NULL,
        email TEXT NULL,
        logo_url TEXT NULL,
        description TEXT NULL,
        status TEXT NOT NULL DEFAULT 'active',
        created_at TEXT NULL,
        updated_at TEXT NULL,
        UNIQUE (tenant_id, slug)
    );
    CREATE TABLE IF NOT EXISTS fields (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        venue_id INTEGER NOT NULL,
        sport_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        description TEXT NULL,
        surface_type TEXT NULL,
        capacity INTEGER NULL,
        dimensions TEXT NULL,
        status TEXT NOT NULL DEFAULT 'available',
        deleted_at TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS field_photos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        field_id INTEGER NOT NULL,
        path TEXT NOT NULL,
        alt_text TEXT NULL,
        sort_order INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS field_prices (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        field_id INTEGER NOT NULL,
        pricing_type TEXT NOT NULL DEFAULT 'hourly',
        day_of_week INTEGER NULL,
        start_time TEXT NOT NULL,
        end_time TEXT NOT NULL,
        price REAL NOT NULL,
        valid_from TEXT NULL,
        valid_until TEXT NULL,
        is_active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS operating_hours (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        field_id INTEGER NOT NULL,
        day_of_week INTEGER NOT NULL,
        open_time TEXT NOT NULL,
        close_time TEXT NOT NULL,
        is_closed INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        UNIQUE (tenant_id, field_id, day_of_week)
    );
    CREATE TABLE IF NOT EXISTS schedule_blocks (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        block_type TEXT NOT NULL,
        title TEXT NULL,
        start_datetime TEXT NOT NULL,
        end_datetime TEXT NOT NULL,
        applies_to_all_fields INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS schedule_block_fields (
        tenant_id INTEGER NOT NULL,
        schedule_block_id INTEGER NOT NULL,
        field_id INTEGER NOT NULL,
        PRIMARY KEY (schedule_block_id, field_id)
    );
    CREATE TABLE IF NOT EXISTS facilities (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        description TEXT NULL,
        is_active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        UNIQUE (tenant_id, name)
    );
    CREATE TABLE IF NOT EXISTS facility_field (
        tenant_id INTEGER NOT NULL,
        facility_id INTEGER NOT NULL,
        field_id INTEGER NOT NULL,
        PRIMARY KEY (facility_id, field_id)
    );
    CREATE TABLE IF NOT EXISTS payment_methods (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        display_name TEXT NOT NULL,
        method_type TEXT NOT NULL,
        instructions TEXT NULL,
        details TEXT NULL,
        qris_image_path TEXT NULL,
        is_active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        UNIQUE (tenant_id, display_name)
    );
    CREATE TABLE IF NOT EXISTS reservations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        customer_id INTEGER NOT NULL,
        reservation_code TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'pending_payment',
        start_datetime TEXT NOT NULL,
        end_datetime TEXT NOT NULL,
        hold_expires_at TEXT NULL,
        total_amount REAL NOT NULL DEFAULT 0,
        customer_note TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        UNIQUE (tenant_id, reservation_code)
    );
    CREATE TABLE IF NOT EXISTS reservation_details (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        reservation_id INTEGER NOT NULL,
        field_id INTEGER NOT NULL,
        start_datetime TEXT NOT NULL,
        end_datetime TEXT NOT NULL,
        duration_minutes INTEGER NULL,
        unit_price REAL NOT NULL,
        subtotal REAL NOT NULL,
        pricing_snapshot TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE IF NOT EXISTS payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        reservation_id INTEGER NOT NULL,
        payment_method_id INTEGER NULL,
        payment_method TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'unpaid',
        amount REAL NOT NULL,
        amount_paid REAL NULL,
        transaction_code TEXT NULL UNIQUE,
        customer_id INTEGER NULL,
        reference TEXT NULL,
        proof_path TEXT NULL,
        method_snapshot TEXT NULL,
        paid_at TEXT NULL,
        notes TEXT NULL,
        rejection_reason TEXT NULL,
        verified_by INTEGER NULL,
        verified_at TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );

    INSERT OR IGNORE INTO permissions (id, name, display_name, group_name, created_at, updated_at) VALUES
        (1, 'tenant.view.all', 'Melihat seluruh tenant', 'tenant', NOW(), NOW()),
        (2, 'tenant.manage_admins', 'Mengelola admin tenant', 'tenant', NOW(), NOW()),
        (3, 'system.activity.view', 'Memantau aktivitas sistem', 'system', NOW(), NOW()),
        (4, 'tenant.dashboard.view', 'Mengakses dashboard tenant', 'tenant', NOW(), NOW()),
        (5, 'tenant.data.view', 'Melihat data tenant sendiri', 'tenant', NOW(), NOW()),
        (6, 'customer.dashboard.view', 'Mengakses halaman pelanggan', 'customer', NOW(), NOW()),
        (7, 'customer.reservation.create', 'Membuat reservasi lapangan', 'customer', NOW(), NOW()),
        (8, 'profile.view', 'Melihat profil sendiri', 'profile', NOW(), NOW()),
        (9, 'profile.update', 'Mengubah profil sendiri', 'profile', NOW(), NOW());

    INSERT OR IGNORE INTO roles (id, name, display_name, scope, created_at, updated_at) VALUES
        (1, 'super-admin', 'Super Admin', 'global', NOW(), NOW()),
        (2, 'tenant-admin', 'Admin Tenant', 'tenant', NOW(), NOW()),
        (3, 'customer', 'Pelanggan', 'tenant', NOW(), NOW());

    INSERT OR IGNORE INTO role_permission (role_id, permission_id) VALUES
        (1,1),(1,2),(1,3),
        (2,4),(2,5),(2,8),(2,9),
        (3,6),(3,7),(3,8),(3,9);

    INSERT OR IGNORE INTO sports (id, tenant_id, name, slug, is_active, created_at, updated_at) VALUES
        (1, NULL, 'Futsal', 'futsal', 1, NOW(), NOW()),
        (2, NULL, 'Badminton', 'badminton', 1, NOW(), NOW()),
        (3, NULL, 'Basket', 'basket', 1, NOW(), NOW()),
        (4, NULL, 'Voli', 'voli', 1, NOW(), NOW()),
        (5, NULL, 'Tenis', 'tenis', 1, NOW(), NOW()),
        (6, NULL, 'Mini Soccer', 'mini-soccer', 1, NOW(), NOW());

    INSERT OR IGNORE INTO tenants (id, name, slug, email, address, phone, status, created_at, updated_at) VALUES
        (1, 'Gelora Nusantara Sport Center', 'gelora-nusantara', 'info@geloranusantara.id', 'Jl. Jenderal Sudirman No. 45, Jakarta Pusat', '021-5550101', 'active', NOW(), NOW()),
        (2, 'Sentra Olahraga Mandiri', 'sentra-mandiri', 'halo@sentramandiri.id', 'Jl. Asia Afrika No. 112, Bandung', '022-4208899', 'active', NOW(), NOW());

    INSERT OR IGNORE INTO users (id, tenant_id, name, email, email_verified_at, password, status, created_at, updated_at) VALUES
        (1, NULL, 'Super Admin ARENA', 'superadmin@arena.id', NOW(), '$2b$10$1vekcIQrADpsbsCnUIcZ.OrPF51R0W7C0efV12O4AkLHx93y7gV7W', 'active', NOW(), NOW()),
        (2, 1, 'Andi Wijaya', 'admin@geloranusantara.id', NOW(), '$2b$10$PrKimfrVUI1UplkvnY9sNu0GtSE7LekNvnwhhJeVBxD3a5xQv2w/G', 'active', NOW(), NOW()),
        (3, 2, 'Rina Kusuma', 'admin@sentramandiri.id', NOW(), '$2b$10$PrKimfrVUI1UplkvnY9sNu0GtSE7LekNvnwhhJeVBxD3a5xQv2w/G', 'active', NOW(), NOW()),
        (4, NULL, 'Budi Santoso', 'pelanggan@arena.id', NOW(), '$2b$10$mDqxMcMSCbMZ/hyBIa4ydeRm5NEReGgEgySpd5DEXdcbyXCX1fDXK', 'active', NOW(), NOW());

    INSERT OR IGNORE INTO role_user (tenant_id, user_id, role_id, assigned_at) VALUES
        (NULL, 1, 1, NOW()),
        (1, 2, 2, NOW()),
        (2, 3, 2, NOW()),
        (NULL, 4, 3, NOW());

    INSERT OR IGNORE INTO venues (id, tenant_id, name, slug, address, phone, email, description, status, created_at, updated_at) VALUES
        (1, 1, 'Gelora Nusantara Arena', 'gelora-nusantara-arena', 'Jl. Jenderal Sudirman No. 45, Jakarta Pusat', '021-5550101', 'info@geloranusantara.id', 'Kompleks olahraga indoor berstandar nasional di pusat kota Jakarta.', 'active', NOW(), NOW()),
        (2, 2, 'Sentra Mandiri Complex', 'sentra-mandiri-complex', 'Jl. Asia Afrika No. 112, Bandung', '022-4208899', 'halo@sentramandiri.id', 'Fasilitas olahraga terpadu dengan area terbuka dan gedung serbaguna.', 'active', NOW(), NOW());

    INSERT OR IGNORE INTO fields (id, tenant_id, venue_id, sport_id, name, description, surface_type, capacity, dimensions, status, created_at, updated_at) VALUES
        (1, 1, 1, 1, 'Lapangan Futsal Utama A', 'Lapangan futsal indoor dengan rumput sintetis berstandar FIFA dan pencahayaan LED merata.', 'Rumput Sintetis', 14, '30m x 18m', 'available', NOW(), NOW()),
        (2, 1, 1, 2, 'Lapangan Badminton Hall 1', 'Lapangan bulu tangkis indoor berkarpet vinyl anti-slip dengan sirkulasi udara sejuk.', 'Karpet Vinyl', 4, '13.4m x 6.1m', 'available', NOW(), NOW()),
        (3, 2, 2, 6, 'Lapangan Mini Soccer A', 'Lapangan mini soccer outdoor dengan rumput sintetis premium dan tribun penonton.', 'Rumput Sintetis FIFA', 18, '50m x 30m', 'available', NOW(), NOW()),
        (4, 2, 2, 3, 'Lapangan Basket Indoor', 'Lapangan basket indoor berlantai kayu parket maple dan papan pantul akrilik.', 'Kayu Parket', 10, '28m x 15m', 'available', NOW(), NOW()),
        (5, 2, 2, 5, 'Lapangan Tenis Hardcourt', 'Lapangan tenis outdoor dengan permukaan acrylic hardcourt yang terawat.', 'Hard Court', 4, '23.7m x 10.9m', 'available', NOW(), NOW());

    INSERT OR IGNORE INTO field_photos (id, tenant_id, field_id, path, alt_text, sort_order, created_at, updated_at) VALUES
        (1, 1, 1, 'fields/futsal.jpg', 'Lapangan Futsal Utama A', 1, NOW(), NOW()),
        (2, 1, 2, 'fields/badminton.jpg', 'Lapangan Badminton Hall 1', 1, NOW(), NOW()),
        (3, 2, 3, 'fields/mini-soccer.jpg', 'Lapangan Mini Soccer A', 1, NOW(), NOW()),
        (4, 2, 4, 'fields/basket.jpg', 'Lapangan Basket Indoor', 1, NOW(), NOW()),
        (5, 2, 5, 'fields/tenis.jpg', 'Lapangan Tenis Hardcourt', 1, NOW(), NOW());

    INSERT OR IGNORE INTO field_prices (id, tenant_id, field_id, pricing_type, day_of_week, start_time, end_time, price, is_active, created_at, updated_at) VALUES
        (1, 1, 1, 'hourly', NULL, '07:00:00', '22:00:00', 150000, 1, NOW(), NOW()),
        (2, 1, 2, 'hourly', NULL, '07:00:00', '22:00:00', 85000, 1, NOW(), NOW()),
        (3, 2, 3, 'hourly', NULL, '07:00:00', '22:00:00', 350000, 1, NOW(), NOW()),
        (4, 2, 4, 'hourly', NULL, '07:00:00', '22:00:00', 200000, 1, NOW(), NOW()),
        (5, 2, 5, 'hourly', NULL, '07:00:00', '22:00:00', 120000, 1, NOW(), NOW());

    INSERT OR IGNORE INTO facilities (id, tenant_id, name, is_active, created_at, updated_at) VALUES
        (1, 1, 'Parkir Luas', 1, NOW(), NOW()),
        (2, 1, 'Ruang Ganti & Shower', 1, NOW(), NOW()),
        (3, 1, 'Pencahayaan LED', 1, NOW(), NOW()),
        (4, 2, 'Parkir Mobil & Motor', 1, NOW(), NOW()),
        (5, 2, 'Loker & Mushola', 1, NOW(), NOW());

    INSERT OR IGNORE INTO facility_field (tenant_id, facility_id, field_id) VALUES
        (1,1,1),(1,2,1),(1,3,1),(1,1,2),(1,2,2),(1,3,2),
        (2,4,3),(2,5,3),(2,4,4),(2,5,4),(2,4,5),(2,5,5);

    INSERT OR IGNORE INTO payment_methods (id, tenant_id, display_name, method_type, instructions, details, is_active, created_at, updated_at) VALUES
        (1, 1, 'QRIS', 'qris', 'Pindai kode QRIS menggunakan mobile banking atau e-wallet.', '{"merchant_name":"Gelora Nusantara Sport Center","nmid":"ID1026000000001"}', 1, NOW(), NOW()),
        (2, 1, 'E-Wallet (GoPay / OVO / DANA)', 'ewallet', 'Kirim sesuai total tagihan ke nomor E-Wallet pengelola.', '{"provider":"GoPay / OVO / DANA / ShopeePay","account_number":"0812-8800-0001","account_name":"Gelora Nusantara Sport Center"}', 1, NOW(), NOW()),
        (3, 1, 'Transfer Bank (BCA)', 'bank_transfer', 'Transfer tepat sesuai nominal tagihan ke rekening resmi.', '{"bank_name":"Bank BCA","account_number":"5210-8899-12","account_name":"Gelora Nusantara Sport Center"}', 1, NOW(), NOW()),
        (4, 2, 'QRIS', 'qris', 'Pindai kode QRIS menggunakan mobile banking atau e-wallet.', '{"merchant_name":"Sentra Olahraga Mandiri","nmid":"ID1026000000002"}', 1, NOW(), NOW()),
        (5, 2, 'E-Wallet (GoPay / OVO / DANA)', 'ewallet', 'Kirim sesuai total tagihan ke nomor E-Wallet pengelola.', '{"provider":"GoPay / OVO / DANA / ShopeePay","account_number":"0812-8800-0002","account_name":"Sentra Olahraga Mandiri"}', 1, NOW(), NOW()),
        (6, 2, 'Transfer Bank (Mandiri)', 'bank_transfer', 'Transfer tepat sesuai nominal tagihan ke rekening resmi.', '{"bank_name":"Bank Mandiri","account_number":"1300-0991-2281","account_name":"Sentra Olahraga Mandiri"}', 1, NOW(), NOW());

    INSERT OR IGNORE INTO customer_tenants (tenant_id, user_id, created_at, updated_at) VALUES
        (1, 4, NOW(), NOW()),
        (2, 4, NOW(), NOW());

    INSERT OR IGNORE INTO reservations (id, tenant_id, customer_id, reservation_code, status, start_datetime, end_datetime, hold_expires_at, total_amount, created_at, updated_at) VALUES
        (1, 1, 4, 'RSV-DEMO-001', 'confirmed', date(CURDATE(), '+1 day') || ' 16:00:00', date(CURDATE(), '+1 day') || ' 16:15:00', NULL, 37500, NOW(), NOW());

    INSERT OR IGNORE INTO reservation_details (id, tenant_id, reservation_id, field_id, start_datetime, end_datetime, duration_minutes, unit_price, subtotal, created_at, updated_at) VALUES
        (1, 1, 1, 1, date(CURDATE(), '+1 day') || ' 16:00:00', date(CURDATE(), '+1 day') || ' 16:15:00', 15, 150000, 37500, NOW(), NOW());

    INSERT OR IGNORE INTO payments (id, tenant_id, reservation_id, payment_method, status, amount, amount_paid, transaction_code, customer_id, verified_by, verified_at, paid_at, created_at, updated_at) VALUES
        (1, 1, 1, 'bank_transfer', 'verified', 37500, 37500, 'PAY-DEMO-001', 4, 2, NOW(), NOW(), NOW(), NOW());
    `);

    const insertHour = db.prepare(
        `INSERT OR IGNORE INTO operating_hours (tenant_id, field_id, day_of_week, open_time, close_time, is_closed, created_at, updated_at)
         VALUES (?, ?, ?, '07:00:00', '22:00:00', 0, NOW(), NOW())`,
    );
    const fieldTenantMap = [
        [1, 1],
        [1, 2],
        [2, 3],
        [2, 4],
        [2, 5],
    ];
    for (const [tId, fId] of fieldTenantMap) {
        for (let day = 0; day <= 6; day += 1) {
            insertHour.run(tId, fId, day);
        }
    }
}
