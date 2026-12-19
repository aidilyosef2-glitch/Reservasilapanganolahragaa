import { DatabaseSync } from 'node:sqlite';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { bootstrapSqliteDatabase } from './sqlite-bootstrap.js';

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const bundledDbPath = path.resolve(currentDir, '../database/arena.sqlite');

function resolveDbPath() {
    if (process.env.VERCEL) {
        const tmpPath = '/tmp/arena.sqlite';
        if (!fs.existsSync(tmpPath) && fs.existsSync(bundledDbPath)) {
            fs.copyFileSync(bundledDbPath, tmpPath);
        }
        return tmpPath;
    }
    return process.env.SQLITE_PATH
        ? path.resolve(process.env.SQLITE_PATH)
        : bundledDbPath;
}

function nowJakarta() {
    const d = new Date(Date.now() + 7 * 60 * 60 * 1000);
    return d.toISOString().slice(0, 19).replace('T', ' ');
}

function registerFunctions(db) {
    db.function('NOW', () => nowJakarta());
    db.function('CURDATE', () => nowJakarta().slice(0, 10));
    db.function('MONTH', (val) => {
        if (!val) return null;
        return Number(String(val).slice(5, 7));
    });
    db.function('YEAR', (val) => {
        if (!val) return null;
        return Number(String(val).slice(0, 4));
    });
    db.function('LOCATE', (substr, str) => {
        if (substr === null || str === null) return 0;
        const idx = String(str).indexOf(String(substr));
        return idx === -1 ? 0 : idx + 1;
    });
    db.function('CONCAT', (...args) => {
        if (args.some((a) => a === null || a === undefined)) return null;
        return args.map(String).join('');
    });
    db.function('CONCAT_WS', (sep, ...args) => {
        const s = sep === null || sep === undefined ? '' : String(sep);
        return args.filter((a) => a !== null && a !== undefined).map(String).join(s);
    });
    db.function('FIELD', (val, ...list) => {
        const idx = list.indexOf(val);
        return idx === -1 ? 0 : idx + 1;
    });
    db.function('SUBSTRING_INDEX', (str, delim, count) => {
        if (str === null || str === undefined) return null;
        const s = String(str);
        const d = String(delim);
        const n = Number(count);
        const parts = s.split(d);
        if (n >= 0) return parts.slice(0, n).join(d);
        return parts.slice(n).join(d);
    });
    db.function('DATE_FORMAT', (val, fmt) => {
        if (!val) return null;
        const s = String(val).replace('T', ' ');
        const y = s.slice(0, 4);
        const m = s.slice(5, 7);
        const d = s.slice(8, 10);
        const h = s.slice(11, 13) || '00';
        const i = s.slice(14, 16) || '00';
        const sec = s.slice(17, 19) || '00';
        return String(fmt)
            .replace('%Y', y)
            .replace('%m', m)
            .replace('%d', d)
            .replace('%H', h)
            .replace('%i', i)
            .replace('%s', sec);
    });
}

function translateSql(rawSql) {
    let sql = rawSql
        .replace(/\bFOR UPDATE\b/gi, '')
        .replace(/\bINSERT IGNORE INTO\b/gi, 'INSERT OR IGNORE INTO')
        .replace(/DATE_ADD\(NOW\(\),\s*INTERVAL\s*\?\s*MINUTE\)/gi, "datetime(NOW(), '+' || ? || ' minutes')")
        .replace(/DATE_ADD\(NOW\(\),\s*INTERVAL\s*24\s*HOUR\)/gi, "datetime(NOW(), '+24 hours')")
        .replace(/DATE_SUB\(CURDATE\(\),\s*INTERVAL\s*6\s*DAY\)/gi, "date(CURDATE(), '-6 days')")
        .replace(/DATE_ADD\(CURDATE\(\),\s*INTERVAL\s*1\s*DAY\)/gi, "date(CURDATE(), '+1 day')");

    if (/ON DUPLICATE KEY UPDATE/i.test(sql)) {
        if (/INTO\s+customer_tenants\b/i.test(sql)) {
            sql = sql.replace(
                /ON DUPLICATE KEY UPDATE\s+updated_at\s*=\s*VALUES\(updated_at\)/i,
                'ON CONFLICT(tenant_id, user_id) DO UPDATE SET updated_at = excluded.updated_at',
            );
        } else if (/INTO\s+email_verification_tokens\b/i.test(sql)) {
            sql = sql.replace(
                /ON DUPLICATE KEY UPDATE[\s\S]*/i,
                'ON CONFLICT(user_id) DO UPDATE SET token_hash = excluded.token_hash, expires_at = excluded.expires_at, updated_at = excluded.updated_at',
            );
        } else if (/INTO\s+sessions\b/i.test(sql)) {
            sql = sql.replace(
                /ON DUPLICATE KEY UPDATE[\s\S]*/i,
                'ON CONFLICT(id) DO UPDATE SET user_id = excluded.user_id, ip_address = excluded.ip_address, user_agent = excluded.user_agent, payload = excluded.payload, last_activity = excluded.last_activity',
            );
        } else if (/INTO\s+permissions\b/i.test(sql)) {
            sql = sql.replace(
                /ON DUPLICATE KEY UPDATE[\s\S]*/i,
                'ON CONFLICT(name) DO UPDATE SET display_name = excluded.display_name, group_name = excluded.group_name, updated_at = excluded.updated_at',
            );
        } else if (/INTO\s+roles\b/i.test(sql)) {
            sql = sql.replace(
                /ON DUPLICATE KEY UPDATE[\s\S]*/i,
                'ON CONFLICT(name) DO UPDATE SET display_name = excluded.display_name, scope = excluded.scope, updated_at = excluded.updated_at',
            );
        } else {
            sql = sql.replace(/ON DUPLICATE KEY UPDATE[\s\S]*/i, '');
        }
    }

    return sql;
}

function normalizeParams(params = []) {
    return params.map((p) => {
        if (p === undefined) return null;
        if (typeof p === 'boolean') return p ? 1 : 0;
        if (p instanceof Date) return p.toISOString().slice(0, 19).replace('T', ' ');
        return p;
    });
}

function runStatement(db, rawSql, params = []) {
    const sql = translateSql(rawSql).trim();
    const bound = normalizeParams(params);
    const stmt = db.prepare(sql);
    const isSelect = /^(SELECT|PRAGMA|WITH)\b/i.test(sql);
    if (isSelect) {
        const rows = stmt.all(...bound);
        return [rows];
    }
    const info = stmt.run(...bound);
    return [{
        insertId: Number(info.lastInsertRowid || 0),
        affectedRows: Number(info.changes || 0),
    }];
}

export function createSqlitePool() {
    const dbPath = resolveDbPath();
    fs.mkdirSync(path.dirname(dbPath), { recursive: true });
    const db = new DatabaseSync(dbPath);
    db.exec('PRAGMA foreign_keys = ON;');
    registerFunctions(db);

    const hasFields = db.prepare("SELECT name FROM sqlite_master WHERE type='table' AND name='fields'").get();
    if (!hasFields) {
        bootstrapSqliteDatabase(db);
    }

    const connectionWrapper = {
        execute: async (sql, params) => runStatement(db, sql, params),
        query: async (sql, params) => runStatement(db, sql, params),
        beginTransaction: async () => {
            db.exec('BEGIN IMMEDIATE');
        },
        commit: async () => {
            db.exec('COMMIT');
        },
        rollback: async () => {
            try {
                db.exec('ROLLBACK');
            } catch {
                // ignore if no active transaction
            }
        },
        release: () => {},
    };

    return {
        execute: async (sql, params) => runStatement(db, sql, params),
        query: async (sql, params) => runStatement(db, sql, params),
        getConnection: async () => connectionWrapper,
        end: async () => {
            db.close();
        },
        _rawDb: db,
    };
}
