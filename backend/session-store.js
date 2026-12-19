import { randomBytes } from 'node:crypto';
import session from 'express-session';

const SESSION_ID_PREFIX = 'js_';

export function createSessionStore(pool) {
    const store = new session.Store();

    store.get = (sessionId, callback) => {
        pool.execute(
            'SELECT payload FROM sessions WHERE id = ? AND id LIKE ? LIMIT 1',
            [sessionId, `${SESSION_ID_PREFIX}%`],
        ).then(([rows]) => {
            if (!rows.length) {
                callback(null, null);
                return;
            }

            try {
                callback(null, JSON.parse(rows[0].payload));
            } catch (error) {
                callback(error);
            }
        }).catch(callback);
    };

    store.set = (sessionId, value, callback = () => {}) => {
        const payload = JSON.stringify(value);
        const userId = value.userId ?? null;
        const lastActivity = Math.floor(Date.now() / 1000);

        pool.execute(
            `INSERT INTO sessions (id, user_id, ip_address, user_agent, payload, last_activity)
             VALUES (?, ?, NULL, NULL, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), payload = VALUES(payload), last_activity = VALUES(last_activity)`,
            [sessionId, userId, payload, lastActivity],
        ).then(() => callback()).catch(callback);
    };

    store.destroy = (sessionId, callback = () => {}) => {
        pool.execute('DELETE FROM sessions WHERE id = ? AND id LIKE ?', [
            sessionId,
            `${SESSION_ID_PREFIX}%`,
        ]).then(() => callback()).catch(callback);
    };

    store.touch = (sessionId, value, callback = () => {}) => {
        pool.execute(
            'UPDATE sessions SET user_id = ?, last_activity = ? WHERE id = ? AND id LIKE ?',
            [value.userId ?? null, Math.floor(Date.now() / 1000), sessionId, `${SESSION_ID_PREFIX}%`],
        ).then(() => callback()).catch(callback);
    };

    return store;
}

export function createSessionId() {
    return `${SESSION_ID_PREFIX}${randomBytes(24).toString('hex')}`;
}
