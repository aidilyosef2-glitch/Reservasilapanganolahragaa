export default {
    name: '2026_12_18_000005_add_email_verification_tokens',
    async up(connection) {
        await connection.execute(
            `CREATE TABLE IF NOT EXISTS email_verification_tokens (
                user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                token_hash CHAR(64) NOT NULL UNIQUE,
                expires_at DATETIME NOT NULL,
                created_at TIMESTAMP NULL,
                updated_at TIMESTAMP NULL,
                CONSTRAINT email_verification_tokens_user_id_foreign
                    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`,
        );
    },
};
