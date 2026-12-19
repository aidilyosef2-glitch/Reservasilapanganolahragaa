const statements = [
    `CREATE TABLE IF NOT EXISTS customer_tenants (
        tenant_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        PRIMARY KEY (tenant_id, user_id),
        KEY customer_tenants_user_id_tenant_id_index (user_id, tenant_id),
        CONSTRAINT customer_tenants_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT,
        CONSTRAINT customer_tenants_user_id_foreign
            FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS sports (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL UNIQUE,
        slug VARCHAR(255) NOT NULL UNIQUE,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS venues (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        name VARCHAR(255) NOT NULL,
        slug VARCHAR(255) NOT NULL,
        address TEXT NOT NULL,
        phone VARCHAR(30) NULL,
        email VARCHAR(255) NULL,
        logo_url VARCHAR(255) NULL,
        description TEXT NULL,
        status VARCHAR(255) NOT NULL DEFAULT 'active',
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        UNIQUE KEY venues_tenant_id_slug_unique (tenant_id, slug),
        UNIQUE KEY venues_tenant_id_id_unique (tenant_id, id),
        KEY venues_tenant_id_status_index (tenant_id, status),
        CONSTRAINT venues_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS fields (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        venue_id BIGINT UNSIGNED NOT NULL,
        sport_id BIGINT UNSIGNED NOT NULL,
        name VARCHAR(255) NOT NULL,
        description TEXT NULL,
        status VARCHAR(255) NOT NULL DEFAULT 'active',
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        UNIQUE KEY fields_tenant_id_id_unique (tenant_id, id),
        KEY fields_tenant_id_venue_id_status_index (tenant_id, venue_id, status),
        CONSTRAINT fields_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT,
        CONSTRAINT fields_sport_id_foreign
            FOREIGN KEY (sport_id) REFERENCES sports (id) ON DELETE RESTRICT,
        CONSTRAINT fields_tenant_venue_foreign
            FOREIGN KEY (tenant_id, venue_id) REFERENCES venues (tenant_id, id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS field_prices (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        field_id BIGINT UNSIGNED NOT NULL,
        pricing_type VARCHAR(30) NOT NULL DEFAULT 'hourly',
        day_of_week TINYINT UNSIGNED NULL,
        start_time TIME NOT NULL,
        end_time TIME NOT NULL,
        price DECIMAL(14, 2) NOT NULL,
        valid_from DATE NULL,
        valid_until DATE NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        KEY field_prices_tenant_id_field_id_day_of_week_index (tenant_id, field_id, day_of_week),
        CONSTRAINT field_prices_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT,
        CONSTRAINT field_prices_tenant_field_foreign
            FOREIGN KEY (tenant_id, field_id) REFERENCES fields (tenant_id, id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS operating_hours (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        field_id BIGINT UNSIGNED NOT NULL,
        day_of_week TINYINT UNSIGNED NOT NULL,
        open_time TIME NOT NULL,
        close_time TIME NOT NULL,
        is_closed TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        UNIQUE KEY operating_hours_tenant_id_field_id_day_of_week_unique (tenant_id, field_id, day_of_week),
        CONSTRAINT operating_hours_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT,
        CONSTRAINT operating_hours_tenant_field_foreign
            FOREIGN KEY (tenant_id, field_id) REFERENCES fields (tenant_id, id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS payment_methods (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        display_name VARCHAR(100) NOT NULL,
        method_type VARCHAR(30) NOT NULL,
        instructions TEXT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        UNIQUE KEY payment_methods_tenant_id_display_name_unique (tenant_id, display_name),
        UNIQUE KEY payment_methods_tenant_id_id_unique (tenant_id, id),
        KEY payment_methods_tenant_id_is_active_index (tenant_id, is_active),
        CONSTRAINT payment_methods_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS reservations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        customer_id BIGINT UNSIGNED NOT NULL,
        reservation_code VARCHAR(40) NOT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'pending_payment',
        start_datetime DATETIME NOT NULL,
        end_datetime DATETIME NOT NULL,
        hold_expires_at DATETIME NULL,
        total_amount DECIMAL(14, 2) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        UNIQUE KEY reservations_tenant_id_id_unique (tenant_id, id),
        UNIQUE KEY reservations_tenant_id_reservation_code_unique (tenant_id, reservation_code),
        KEY reservations_tenant_id_status_start_datetime_index (tenant_id, status, start_datetime),
        KEY reservations_tenant_id_customer_id_created_at_index (tenant_id, customer_id, created_at),
        CONSTRAINT reservations_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT,
        CONSTRAINT reservations_tenant_customer_foreign
            FOREIGN KEY (tenant_id, customer_id) REFERENCES customer_tenants (tenant_id, user_id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS reservation_details (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        reservation_id BIGINT UNSIGNED NOT NULL,
        field_id BIGINT UNSIGNED NOT NULL,
        start_datetime DATETIME NOT NULL,
        end_datetime DATETIME NOT NULL,
        unit_price DECIMAL(14, 2) NOT NULL,
        subtotal DECIMAL(14, 2) NOT NULL,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        KEY reservation_details_tenant_field_time_index (tenant_id, field_id, start_datetime, end_datetime),
        CONSTRAINT reservation_details_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT,
        CONSTRAINT reservation_details_tenant_reservation_foreign
            FOREIGN KEY (tenant_id, reservation_id) REFERENCES reservations (tenant_id, id) ON DELETE RESTRICT,
        CONSTRAINT reservation_details_tenant_field_foreign
            FOREIGN KEY (tenant_id, field_id) REFERENCES fields (tenant_id, id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS payments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        reservation_id BIGINT UNSIGNED NOT NULL,
        payment_method_id BIGINT UNSIGNED NULL,
        payment_method VARCHAR(30) NOT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'unpaid',
        amount DECIMAL(14, 2) NOT NULL,
        reference VARCHAR(255) NULL,
        proof_path VARCHAR(255) NULL,
        verified_by BIGINT UNSIGNED NULL,
        verified_at DATETIME NULL,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        KEY payments_tenant_id_status_created_at_index (tenant_id, status, created_at),
        CONSTRAINT payments_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT,
        CONSTRAINT payments_tenant_reservation_foreign
            FOREIGN KEY (tenant_id, reservation_id) REFERENCES reservations (tenant_id, id) ON DELETE RESTRICT,
        CONSTRAINT payments_tenant_method_foreign
            FOREIGN KEY (tenant_id, payment_method_id) REFERENCES payment_methods (tenant_id, id) ON DELETE RESTRICT,
        CONSTRAINT payments_verified_by_foreign
            FOREIGN KEY (verified_by) REFERENCES users (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS reviews (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        reservation_id BIGINT UNSIGNED NOT NULL,
        customer_id BIGINT UNSIGNED NOT NULL,
        rating TINYINT UNSIGNED NOT NULL,
        comment TEXT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'visible',
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        UNIQUE KEY reviews_tenant_id_reservation_id_unique (tenant_id, reservation_id),
        KEY reviews_tenant_id_status_created_at_index (tenant_id, status, created_at),
        CONSTRAINT reviews_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT,
        CONSTRAINT reviews_tenant_reservation_foreign
            FOREIGN KEY (tenant_id, reservation_id) REFERENCES reservations (tenant_id, id) ON DELETE RESTRICT,
        CONSTRAINT reviews_tenant_customer_foreign
            FOREIGN KEY (tenant_id, customer_id) REFERENCES customer_tenants (tenant_id, user_id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE IF NOT EXISTS notifications (
        id CHAR(36) NOT NULL PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NULL,
        type VARCHAR(255) NOT NULL,
        notifiable_type VARCHAR(255) NOT NULL,
        notifiable_id BIGINT UNSIGNED NOT NULL,
        data TEXT NOT NULL,
        read_at TIMESTAMP NULL,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        KEY notifications_notifiable_type_notifiable_id_index (notifiable_type, notifiable_id),
        KEY notifications_tenant_recipient_index (tenant_id, notifiable_type, notifiable_id, read_at),
        CONSTRAINT notifications_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
];

export default {
    name: '2026_12_18_000000_expand_shared_customer_and_tenant_domain',
    async up(connection) {
        const [duplicateEmails] = await connection.execute(
            `SELECT LOWER(email) AS normalized_email
             FROM users
             GROUP BY LOWER(email)
             HAVING COUNT(*) > 1
             LIMIT 1`,
        );
        if (duplicateEmails.length > 0) {
            throw new Error('Ditemukan email akun duplikat; rekonsiliasi data sebelum migrasi tenant.');
        }

        const [customerRoles] = await connection.execute(
            'SELECT id FROM roles WHERE name = ? LIMIT 1',
            ['customer'],
        );
        if (customerRoles.length > 0) {
            const [mixedRoleCustomers] = await connection.execute(
                `SELECT customer_pivot.user_id
                 FROM role_user AS customer_pivot
                 INNER JOIN roles AS customer_role ON customer_role.id = customer_pivot.role_id
                 INNER JOIN role_user AS other_pivot ON other_pivot.user_id = customer_pivot.user_id
                 INNER JOIN roles AS other_role ON other_role.id = other_pivot.role_id
                 WHERE customer_role.name = 'customer' AND other_role.name <> 'customer'
                 LIMIT 1`,
            );
            if (mixedRoleCustomers.length > 0) {
                throw new Error('Akun pelanggan memiliki role lain; pisahkan atau rekonsiliasi akun sebelum migrasi.');
            }
        }

        const [tenantColumns] = await connection.execute(
            `SELECT COLUMN_NAME FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'tenants'`,
        );
        const existingTenantColumns = new Set(tenantColumns.map((column) => column.COLUMN_NAME));
        if (!existingTenantColumns.has('address')) {
            await connection.execute('ALTER TABLE tenants ADD COLUMN address TEXT NULL');
        }
        if (!existingTenantColumns.has('phone')) {
            await connection.execute('ALTER TABLE tenants ADD COLUMN phone VARCHAR(30) NULL');
        }
        if (!existingTenantColumns.has('logo_url')) {
            await connection.execute('ALTER TABLE tenants ADD COLUMN logo_url VARCHAR(255) NULL');
        }
        await connection.execute(statements[0]);

        if (customerRoles.length > 0) {
            await connection.execute(
                `INSERT IGNORE INTO customer_tenants (tenant_id, user_id, created_at, updated_at)
                 SELECT users.tenant_id, users.id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                 FROM users
                 INNER JOIN role_user ON role_user.user_id = users.id
                 WHERE role_user.role_id = ? AND users.tenant_id IS NOT NULL`,
                [customerRoles[0].id],
            );
            await connection.execute(
                `UPDATE role_user
                 INNER JOIN users ON users.id = role_user.user_id
                 SET role_user.tenant_id = NULL
                 WHERE role_user.role_id = ? AND users.tenant_id IS NOT NULL`,
                [customerRoles[0].id],
            );
            await connection.execute(
                `UPDATE users
                 INNER JOIN role_user ON role_user.user_id = users.id
                 SET users.tenant_id = NULL
                 WHERE role_user.role_id = ? AND users.tenant_id IS NOT NULL`,
                [customerRoles[0].id],
            );
        }

        for (const statement of statements.slice(1)) {
            await connection.execute(statement);
        }

        const [userIndexes] = await connection.execute(
            `SELECT DISTINCT INDEX_NAME FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'users'
               AND index_name IN ('users_tenant_id_email_unique', 'users_email_unique')`,
        );
        const indexNames = new Set(userIndexes.map((index) => index.INDEX_NAME));
        if (indexNames.has('users_tenant_id_email_unique')) {
            await connection.execute('ALTER TABLE users DROP INDEX users_tenant_id_email_unique');
        }
        if (!indexNames.has('users_email_unique')) {
            await connection.execute('ALTER TABLE users ADD UNIQUE KEY users_email_unique (email)');
        }

        const [userForeignKeys] = await connection.execute(
            `SELECT CONSTRAINT_NAME, DELETE_RULE
             FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = 'users'
               AND CONSTRAINT_NAME = 'users_tenant_id_foreign'`,
        );
        if (userForeignKeys.length > 0 && userForeignKeys[0].DELETE_RULE !== 'RESTRICT') {
            await connection.execute('ALTER TABLE users DROP FOREIGN KEY users_tenant_id_foreign');
            userForeignKeys.length = 0;
        }
        if (userForeignKeys.length === 0) {
            await connection.execute(
                `ALTER TABLE users
                 ADD CONSTRAINT users_tenant_id_foreign
                     FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT`,
            );
        }
    },
};
