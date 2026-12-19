process.env.DB_CONNECTION = 'sqlite';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const dbFile = path.resolve(currentDir, '../database/arena.sqlite');
if (fs.existsSync(dbFile)) {
    fs.unlinkSync(dbFile);
}

const { pool } = await import('./db.js');
const db = pool._rawDb;

db.exec(`
CREATE TABLE tenants (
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

CREATE TABLE roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    display_name TEXT NOT NULL,
    scope TEXT NOT NULL DEFAULT 'tenant',
    created_at TEXT NULL,
    updated_at TEXT NULL
);

CREATE TABLE permissions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    display_name TEXT NOT NULL,
    group_name TEXT NOT NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL
);

CREATE TABLE role_permission (
    role_id INTEGER NOT NULL,
    permission_id INTEGER NOT NULL,
    PRIMARY KEY (role_id, permission_id)
);

CREATE TABLE users (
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

CREATE TABLE role_user (
    tenant_id INTEGER NULL,
    user_id INTEGER NOT NULL,
    role_id INTEGER NOT NULL,
    assigned_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, role_id)
);

CREATE TABLE customer_tenants (
    tenant_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL,
    PRIMARY KEY (tenant_id, user_id)
);

CREATE TABLE sessions (
    id TEXT PRIMARY KEY,
    user_id INTEGER NULL,
    ip_address TEXT NULL,
    user_agent TEXT NULL,
    payload TEXT NOT NULL,
    last_activity INTEGER NOT NULL
);

CREATE TABLE audit_logs (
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

CREATE TABLE email_verification_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL UNIQUE,
    token_hash TEXT NOT NULL,
    expires_at TEXT NOT NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL
);

CREATE TABLE sports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant_id INTEGER NULL,
    name TEXT NOT NULL UNIQUE,
    slug TEXT NOT NULL UNIQUE,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NULL,
    updated_at TEXT NULL
);

CREATE TABLE venues (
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

CREATE TABLE fields (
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

CREATE TABLE field_photos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant_id INTEGER NOT NULL,
    field_id INTEGER NOT NULL,
    path TEXT NOT NULL,
    alt_text TEXT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NULL,
    updated_at TEXT NULL
);

CREATE TABLE field_prices (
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

CREATE TABLE operating_hours (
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

CREATE TABLE schedule_blocks (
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

CREATE TABLE schedule_block_fields (
    tenant_id INTEGER NOT NULL,
    schedule_block_id INTEGER NOT NULL,
    field_id INTEGER NOT NULL,
    PRIMARY KEY (schedule_block_id, field_id)
);

CREATE TABLE facilities (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    description TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NULL,
    updated_at TEXT NULL,
    UNIQUE (tenant_id, name)
);

CREATE TABLE facility_field (
    tenant_id INTEGER NOT NULL,
    facility_id INTEGER NOT NULL,
    field_id INTEGER NOT NULL,
    PRIMARY KEY (facility_id, field_id)
);

CREATE TABLE payment_methods (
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

CREATE TABLE reservations (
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

CREATE TABLE reservation_details (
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

CREATE TABLE payments (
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

CREATE VIEW v_reservation_summary AS
SELECT
    r.id AS reservation_id,
    r.tenant_id,
    t.name AS tenant_name,
    r.reservation_code,
    r.status AS reservation_status,
    r.start_datetime,
    r.end_datetime,
    r.total_amount,
    u.id AS customer_id,
    u.name AS customer_name,
    u.email AS customer_email,
    f.id AS field_id,
    f.name AS field_name,
    s.name AS sport_name,
    p.id AS payment_id,
    p.transaction_code,
    p.payment_method,
    p.status AS payment_status,
    p.amount_paid
FROM reservations r
INNER JOIN tenants t ON t.id = r.tenant_id
INNER JOIN users u ON u.id = r.customer_id
LEFT JOIN reservation_details rd ON rd.tenant_id = r.tenant_id AND rd.reservation_id = r.id
LEFT JOIN fields f ON f.tenant_id = rd.tenant_id AND f.id = rd.field_id
LEFT JOIN sports s ON s.id = f.sport_id
LEFT JOIN payments p ON p.tenant_id = r.tenant_id AND p.reservation_id = r.id;

CREATE TRIGGER trg_after_payment_status_update
AFTER UPDATE ON payments
FOR EACH ROW
WHEN NEW.status = 'verified' AND OLD.status <> 'verified'
BEGIN
    UPDATE reservations
    SET status = 'confirmed',
        hold_expires_at = NULL,
        updated_at = NOW()
    WHERE id = NEW.reservation_id
      AND tenant_id = NEW.tenant_id
      AND status IN ('pending_payment', 'pending_confirmation');
END;
`);

console.log('SQLite schema created at:', dbFile);
await pool.end();
