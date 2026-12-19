import { randomBytes } from 'node:crypto';

export default {
    name: '2026_12_18_000004_add_payment_workflow_details',
    async up(connection) {
        await connection.execute(
            'ALTER TABLE payment_methods ADD COLUMN details JSON NULL, ADD COLUMN qris_image_path VARCHAR(255) NULL',
        );
        await connection.execute(
            `ALTER TABLE payments
             ADD COLUMN transaction_code VARCHAR(40) NULL,
             ADD COLUMN customer_id BIGINT UNSIGNED NULL,
             ADD COLUMN amount_paid DECIMAL(14, 2) NULL,
             ADD COLUMN method_snapshot JSON NULL,
             ADD COLUMN paid_at DATETIME NULL,
             ADD COLUMN notes TEXT NULL,
             ADD COLUMN rejection_reason TEXT NULL`,
        );

        const [payments] = await connection.execute(
            `SELECT payments.id, payments.tenant_id, payments.reservation_id,
                    payments.status, payments.amount, payments.verified_at,
                    reservations.customer_id
             FROM payments
             LEFT JOIN reservations
               ON reservations.tenant_id = payments.tenant_id
              AND reservations.id = payments.reservation_id
             ORDER BY payments.id`,
        );
        for (const payment of payments) {
            const transactionCode = `PAY-${randomBytes(12).toString('hex').toUpperCase()}`;
            const isVerified = payment.status === 'verified';
            await connection.execute(
                `UPDATE payments
                 SET transaction_code = ?, customer_id = ?, amount_paid = ?, paid_at = ?
                 WHERE id = ?`,
                [
                    transactionCode,
                    payment.customer_id,
                    isVerified ? payment.amount : null,
                    isVerified ? payment.verified_at : null,
                    payment.id,
                ],
            );
        }

        await connection.execute(
            `ALTER TABLE payments
             ADD UNIQUE KEY payments_transaction_code_unique (transaction_code),
             ADD KEY payments_tenant_customer_created_index (tenant_id, customer_id, created_at),
             ADD CONSTRAINT payments_tenant_customer_foreign
                 FOREIGN KEY (tenant_id, customer_id)
                 REFERENCES customer_tenants (tenant_id, user_id) ON DELETE RESTRICT`,
        );
    },
};
