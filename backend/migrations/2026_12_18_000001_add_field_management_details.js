const statements = [
    `CREATE TABLE facilities (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        name VARCHAR(100) NOT NULL,
        description TEXT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        UNIQUE KEY facilities_tenant_id_id_unique (tenant_id, id),
        UNIQUE KEY facilities_tenant_id_name_unique (tenant_id, name),
        KEY facilities_tenant_id_is_active_index (tenant_id, is_active),
        CONSTRAINT facilities_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE facility_field (
        tenant_id BIGINT UNSIGNED NOT NULL,
        field_id BIGINT UNSIGNED NOT NULL,
        facility_id BIGINT UNSIGNED NOT NULL,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        PRIMARY KEY (tenant_id, field_id, facility_id),
        CONSTRAINT facility_field_tenant_field_foreign
            FOREIGN KEY (tenant_id, field_id) REFERENCES fields (tenant_id, id) ON DELETE RESTRICT,
        CONSTRAINT facility_field_tenant_facility_foreign
            FOREIGN KEY (tenant_id, facility_id) REFERENCES facilities (tenant_id, id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE field_photos (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        field_id BIGINT UNSIGNED NOT NULL,
        path VARCHAR(255) NOT NULL UNIQUE,
        alt_text VARCHAR(150) NULL,
        sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        UNIQUE KEY field_photos_tenant_id_id_unique (tenant_id, id),
        KEY field_photos_tenant_field_sort_index (tenant_id, field_id, sort_order),
        CONSTRAINT field_photos_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT,
        CONSTRAINT field_photos_tenant_field_foreign
            FOREIGN KEY (tenant_id, field_id) REFERENCES fields (tenant_id, id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
];

export default {
    name: '2026_12_18_000001_add_field_management_details',
    async up(connection) {
        await connection.execute(
            'ALTER TABLE sports ADD COLUMN tenant_id BIGINT UNSIGNED NULL, ADD KEY sports_tenant_id_is_active_index (tenant_id, is_active), ADD CONSTRAINT sports_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT',
        );
        await connection.execute(
            'ALTER TABLE fields ADD COLUMN surface_type VARCHAR(100) NULL, ADD COLUMN capacity SMALLINT UNSIGNED NULL, ADD COLUMN dimensions VARCHAR(100) NULL, ADD COLUMN deleted_at TIMESTAMP NULL',
        );
        await connection.execute(
            "UPDATE fields SET status = 'available' WHERE status = 'active'",
        );
        await connection.execute(
            "ALTER TABLE fields MODIFY status VARCHAR(255) NOT NULL DEFAULT 'available'",
        );
        for (const statement of statements) {
            await connection.execute(statement);
        }
    },
};
