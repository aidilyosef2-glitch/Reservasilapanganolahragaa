export default {
    name: '2026_12_18_000003_add_reservation_booking_details',
    async up(connection) {
        await connection.execute(
            'ALTER TABLE reservations ADD COLUMN customer_note TEXT NULL, ADD KEY reservations_customer_created_at_index (customer_id, created_at)',
        );
        await connection.execute(
            'ALTER TABLE reservation_details ADD COLUMN duration_minutes SMALLINT UNSIGNED NULL, ADD COLUMN pricing_snapshot JSON NULL',
        );
    },
};
