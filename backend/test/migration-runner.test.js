import assert from 'node:assert/strict';
import test from 'node:test';
import { runMigrations } from '../migration-runner.js';

function createFakePool({ migrationTableExists = false, existingTables = [] } = {}) {
    const calls = [];
    const migrationRows = [];
    let hasMigrationTable = migrationTableExists;
    let released = false;

    const connection = {
        async execute(sql, parameters = []) {
            calls.push({ sql, parameters });

            if (sql.includes('GET_LOCK')) {
                return [[{ acquired: 1 }], []];
            }
            if (sql.includes('information_schema.tables') && sql.includes("table_name = 'migrations'")) {
                return [[{ table_count: Number(hasMigrationTable) }], []];
            }
            if (sql.includes('FROM information_schema.tables')) {
                return [existingTables.map((table_name) => ({ table_name })), []];
            }
            if (sql.startsWith('CREATE TABLE migrations')) {
                hasMigrationTable = true;
                return [[], []];
            }
            if (sql === 'SELECT migration FROM migrations') {
                return [migrationRows.map((migration) => ({ migration })), []];
            }
            if (sql.includes('MAX(batch)')) {
                return [[{ next_batch: 1 }], []];
            }
            if (sql.startsWith('INSERT INTO migrations')) {
                migrationRows.push(parameters[0]);
                return [[], []];
            }
            if (sql.includes('RELEASE_LOCK')) {
                return [[{ released: 1 }], []];
            }

            throw new Error(`Unexpected SQL in migration test: ${sql}`);
        },
        release() {
            released = true;
        },
    };

    return {
        pool: { getConnection: async () => connection },
        calls,
        migrationRows,
        get released() {
            return released;
        },
    };
}

test('migration runner applies and records each migration once', async () => {
    const fake = createFakePool();
    let runs = 0;
    const migrations = [{ name: '001_core', up: async () => { runs += 1; } }];

    assert.deepEqual(await runMigrations({ pool: fake.pool, migrations }), ['001_core']);
    assert.deepEqual(await runMigrations({ pool: fake.pool, migrations }), []);
    assert.equal(runs, 1);
    assert.deepEqual(fake.migrationRows, ['001_core']);
    assert.equal(fake.released, true);
});

test('migration runner refuses an untracked non-empty database', async () => {
    const fake = createFakePool({ existingTables: ['users'] });

    await assert.rejects(
        runMigrations({
            pool: fake.pool,
            migrations: [{ name: '001_core', up: async () => assert.fail('Migration must not run') }],
        }),
        /belum memiliki tabel migrations/,
    );
    assert.equal(fake.released, true);
});

test('migration runner refuses core tables missing their migration record', async () => {
    const fake = createFakePool({ migrationTableExists: true, existingTables: ['users'] });

    await assert.rejects(
        runMigrations({
            pool: fake.pool,
            migrations: [{ name: '001_core', up: async () => assert.fail('Migration must not run') }],
        }),
        /migrasi intinya belum tercatat/,
    );
    assert.equal(fake.released, true);
});

test('migration runner rejects duplicate migration names before connecting', async () => {
    let connected = false;
    const pool = {
        async getConnection() {
            connected = true;
            throw new Error('Must not connect');
        },
    };
    const migration = { name: '001_core', up: async () => {} };

    await assert.rejects(
        runMigrations({ pool, migrations: [migration, migration] }),
        /nama yang duplikat/,
    );
    assert.equal(connected, false);
});
