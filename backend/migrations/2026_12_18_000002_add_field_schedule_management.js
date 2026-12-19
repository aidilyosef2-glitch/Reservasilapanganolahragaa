const statements = [
    `CREATE TABLE schedule_blocks (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tenant_id BIGINT UNSIGNED NOT NULL,
        type VARCHAR(20) NOT NULL,
        reason TEXT NOT NULL,
        starts_at DATETIME NOT NULL,
        ends_at DATETIME NOT NULL,
        created_by BIGINT UNSIGNED NULL,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        UNIQUE KEY schedule_blocks_tenant_id_id_unique (tenant_id, id),
        KEY schedule_blocks_tenant_type_start_end_index (tenant_id, type, starts_at, ends_at),
        CONSTRAINT schedule_blocks_tenant_id_foreign
            FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE RESTRICT,
        CONSTRAINT schedule_blocks_created_by_foreign
            FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
    `CREATE TABLE schedule_block_fields (
        tenant_id BIGINT UNSIGNED NOT NULL,
        schedule_block_id BIGINT UNSIGNED NOT NULL,
        field_id BIGINT UNSIGNED NOT NULL,
        created_at TIMESTAMP NULL,
        updated_at TIMESTAMP NULL,
        PRIMARY KEY (tenant_id, schedule_block_id, field_id),
        CONSTRAINT schedule_block_fields_tenant_block_foreign
            FOREIGN KEY (tenant_id, schedule_block_id) REFERENCES schedule_blocks (tenant_id, id) ON DELETE RESTRICT,
        CONSTRAINT schedule_block_fields_tenant_field_foreign
            FOREIGN KEY (tenant_id, field_id) REFERENCES fields (tenant_id, id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
];

export default {
    name: '2026_12_18_000002_add_field_schedule_management',
    async up(connection) {
        await connection.execute(
            'ALTER TABLE operating_hours DROP INDEX operating_hours_tenant_id_field_id_day_of_week_unique, ADD KEY operating_hours_tenant_field_day_index (tenant_id, field_id, day_of_week)',
        );
        for (const statement of statements) {
            await connection.execute(statement);
        }
    },
};
