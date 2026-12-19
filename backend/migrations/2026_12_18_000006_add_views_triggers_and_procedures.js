export default {
    name: '2026_12_18_000006_add_views_triggers_and_procedures',
    async up(connection) {
        await connection.query(`
            CREATE OR REPLACE VIEW v_reservation_summary AS
            SELECT
                r.id AS reservation_id,
                r.tenant_id,
                t.name AS tenant_name,
                r.reservation_code,
                r.status AS reservation_status,
                r.start_datetime,
                r.end_datetime,
                r.total_amount,
                u.id AS customer_id,
                u.name AS customer_name,
                u.email AS customer_email,
                f.id AS field_id,
                f.name AS field_name,
                s.name AS sport_name,
                p.id AS payment_id,
                p.transaction_code,
                p.payment_method,
                p.status AS payment_status,
                p.amount_paid
            FROM reservations r
            INNER JOIN tenants t ON t.id = r.tenant_id
            INNER JOIN users u ON u.id = r.customer_id
            LEFT JOIN reservation_details rd
                ON rd.tenant_id = r.tenant_id AND rd.reservation_id = r.id
            LEFT JOIN fields f
                ON f.tenant_id = rd.tenant_id AND f.id = rd.field_id
            LEFT JOIN sports s ON s.id = f.sport_id
            LEFT JOIN payments p
                ON p.tenant_id = r.tenant_id AND p.reservation_id = r.id
        `);

        await connection.query('DROP TRIGGER IF EXISTS trg_after_payment_status_update');
        await connection.query(`
            CREATE TRIGGER trg_after_payment_status_update
            AFTER UPDATE ON payments
            FOR EACH ROW
            BEGIN
                IF NEW.status = 'verified' AND OLD.status <> 'verified' THEN
                    UPDATE reservations
                    SET status = 'confirmed',
                        hold_expires_at = NULL,
                        updated_at = NOW()
                    WHERE id = NEW.reservation_id
                      AND tenant_id = NEW.tenant_id
                      AND status IN ('pending_payment', 'pending_confirmation');
                ELSEIF NEW.status = 'rejected' AND OLD.status <> 'rejected' THEN
                    UPDATE reservations
                    SET status = 'rejected',
                        updated_at = NOW()
                    WHERE id = NEW.reservation_id
                      AND tenant_id = NEW.tenant_id
                      AND status IN ('pending_payment', 'pending_confirmation');
                END IF;
            END
        `);

        await connection.query('DROP PROCEDURE IF EXISTS sp_get_tenant_monthly_report');
        await connection.query(`
            CREATE PROCEDURE sp_get_tenant_monthly_report(
                IN p_tenant_id BIGINT UNSIGNED,
                IN p_year INT
            )
            BEGIN
                SELECT
                    MONTH(r.created_at) AS month_number,
                    COUNT(DISTINCT r.id) AS total_reservations,
                    COALESCE(SUM(CASE WHEN r.status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed_reservations,
                    COALESCE(SUM(CASE WHEN p.status = 'verified' THEN COALESCE(p.amount_paid, p.amount) ELSE 0 END), 0) AS verified_revenue
                FROM reservations r
                LEFT JOIN payments p
                    ON p.tenant_id = r.tenant_id AND p.reservation_id = r.id
                WHERE r.tenant_id = p_tenant_id
                  AND YEAR(r.created_at) = p_year
                GROUP BY MONTH(r.created_at)
                ORDER BY month_number ASC;
            END
        `);
    },
};
