import 'dotenv/config';
import { pool } from './db.js';
import { migrations } from './migrations/index.js';
import { runMigrations } from './migration-runner.js';

try {
    const completed = await runMigrations({ pool, migrations });
    if (completed.length === 0) {
        console.log('Database sudah menggunakan skema JavaScript terbaru.');
    } else {
        console.log(`Migrasi selesai: ${completed.join(', ')}`);
    }
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
} finally {
    await pool.end();
}
