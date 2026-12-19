const MIGRATION_LOCK = 'sports-reservation-js-migrations';
const CORE_MIGRATION = '0001_01_01_000000_create_users_table';

async function ensureMigrationTable(connection) {
    const [existingMigrationTable] = await connection.execute(
        `SELECT COUNT(*) AS table_count
         FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = 'migrations'`,
    );

    if (Number(existingMigrationTable[0].table_count) === 0) {
        const [existingTables] = await connection.execute(
            `SELECT table_name
             FROM information_schema.tables
             WHERE table_schema = DATABASE()`,
        );

        if (existingTables.length > 0) {
            throw new Error(
                'Database sudah berisi tabel tetapi belum memiliki tabel migrations. '
                + 'Migrasi otomatis dihentikan agar skema atau data lama tidak tertimpa.',
            );
        }

        await connection.execute(
            `CREATE TABLE migrations (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(255) NOT NULL,
                batch INT NOT NULL
            ) ENGINE=InnoDB`,
        );
    }
}

export async function runMigrations({ pool, migrations }) {
    const names = migrations.map((migration) => migration?.name);
    if (
        names.some((name) => typeof name !== 'string' || name.length === 0)
        || migrations.some((migration) => typeof migration.up !== 'function')
    ) {
        throw new Error('Migrasi harus memiliki nama dan fungsi up.');
    }
    if (new Set(names).size !== names.length) {
        throw new Error('Daftar migrasi JavaScript berisi nama yang duplikat.');
    }

    const connection = await pool.getConnection();
    let hasLock = false;

    try {
        const [lockRows] = await connection.execute(
            'SELECT GET_LOCK(?, 10) AS acquired',
            [MIGRATION_LOCK],
        );
        hasLock = Number(lockRows[0].acquired) === 1;
        if (!hasLock) {
            throw new Error('Tidak dapat memperoleh lock migrasi database.');
        }

        await ensureMigrationTable(connection);
        const [appliedRows] = await connection.execute(
            'SELECT migration FROM migrations',
        );
        const appliedNames = new Set(appliedRows.map((row) => row.migration));
        if (!appliedNames.has(CORE_MIGRATION)) {
            const [existingCoreTables] = await connection.execute(
                `SELECT table_name
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name IN ('tenants', 'roles', 'permissions', 'users', 'role_user', 'sessions')`,
            );
            if (existingCoreTables.length > 0) {
                throw new Error(
                    'Skema identitas sudah ada tetapi migrasi intinya belum tercatat. '
                    + 'Periksa riwayat database sebelum melanjutkan.',
                );
            }
        }

        const pending = migrations.filter((migration) => !appliedNames.has(migration.name));
        if (pending.length === 0) {
            return [];
        }

        const [batchRows] = await connection.execute(
            'SELECT COALESCE(MAX(batch), 0) + 1 AS next_batch FROM migrations',
        );
        const batch = Number(batchRows[0].next_batch);
        const completed = [];

        for (const migration of pending) {
            try {
                await migration.up(connection);
                await connection.execute(
                    'INSERT INTO migrations (migration, batch) VALUES (?, ?)',
                    [migration.name, batch],
                );
                completed.push(migration.name);
            } catch (error) {
                throw new Error(`Migrasi ${migration.name} gagal: ${error.message}`, { cause: error });
            }
        }

        return completed;
    } finally {
        try {
            if (hasLock) {
                await connection.execute('SELECT RELEASE_LOCK(?)', [MIGRATION_LOCK]);
            }
        } finally {
            connection.release();
        }
    }
}
