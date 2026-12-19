import mysql from 'mysql2/promise';
import { createSqlitePool } from './sqlite-pool.js';

const useSqlite = process.env.DB_CONNECTION === 'sqlite'
    || (Boolean(process.env.VERCEL) && (!process.env.DB_HOST || process.env.DB_HOST === 'hostname-mysql-online-anda'));

let poolInstance;
if (useSqlite) {
    poolInstance = createSqlitePool();
} else {
    const requiredVariables = ['DB_HOST', 'DB_DATABASE', 'DB_USERNAME'];
    const missingVariables = requiredVariables.filter((name) => !process.env[name]);

    if (missingVariables.length > 0) {
        throw new Error(`Missing database configuration: ${missingVariables.join(', ')}`);
    }

    poolInstance = mysql.createPool({
        host: process.env.DB_HOST,
        port: Number(process.env.DB_PORT || 3306),
        database: process.env.DB_DATABASE,
        user: process.env.DB_USERNAME,
        password: process.env.DB_PASSWORD || '',
        waitForConnections: true,
        connectionLimit: Number(process.env.DB_CONNECTION_LIMIT || 10),
        queueLimit: 0,
        decimalNumbers: false,
        ...(process.env.DB_SSL === 'true' ? { ssl: { rejectUnauthorized: false } } : {}),
    });
}

export const pool = poolInstance;
