import assert from 'node:assert/strict';
import test from 'node:test';

process.env.DB_HOST ??= '127.0.0.1';
process.env.DB_DATABASE ??= 'test';
process.env.DB_USERNAME ??= 'test';
const {
    quoteReservation,
    validateAvailabilityInput,
    validateBookingInput,
} = await import('../reservation-service.js');

test('booking input accepts the supported duration and rejects client tenant data', () => {
    assert.equal(
        validateAvailabilityInput({ date: '2026-12-19', duration_minutes: '10' }).success,
        true,
    );
    assert.equal(
        validateAvailabilityInput({ date: '2026-02-30', duration_minutes: '10' }).success,
        false,
    );
    assert.equal(
        validateBookingInput({
            date: '2026-12-19',
            start_time: '10:00',
            duration_minutes: 10,
            tenant_id: 44,
        }).success,
        false,
    );
});

test('price quote splits a booking at the applicable rule boundary', () => {
    const quote = quoteReservation([
        {
            id: 1,
            pricing_type: 'hourly',
            day_of_week: null,
            start_time: '09:00:00',
            end_time: '10:00:00',
            price: '60000.00',
        },
        {
            id: 2,
            pricing_type: 'specific_time',
            day_of_week: null,
            start_time: '09:15:00',
            end_time: '09:20:00',
            price: '90000.00',
        },
    ], '2026-12-19', '09:10', 10);

    assert.equal(quote.total, '12500.00');
    assert.equal(quote.lines.length, 2);
    assert.deepEqual(quote.lines.map((line) => line.amount), ['5000.00', '7500.00']);
});

test('price quote rejects uncovered time and conflicting rules at equal priority', () => {
    assert.throws(
        () => quoteReservation([], '2026-12-19', '09:00', 10),
        /belum memiliki aturan harga aktif/,
    );
    assert.throws(
        () => quoteReservation([
            {
                id: 1,
                pricing_type: 'hourly',
                day_of_week: null,
                start_time: '09:00:00',
                end_time: '10:00:00',
                price: '60000.00',
            },
            {
                id: 2,
                pricing_type: 'hourly',
                day_of_week: null,
                start_time: '09:00:00',
                end_time: '10:00:00',
                price: '70000.00',
            },
        ], '2026-12-19', '09:00', 10),
        /tumpang tindih/,
    );
});

test('price quote handles a reservation ending at midnight', () => {
    const quote = quoteReservation([{
        id: 1,
        pricing_type: 'hourly',
        day_of_week: null,
        start_time: '23:00:00',
        end_time: '24:00:00',
        price: '60000.00',
    }], '2026-12-19', '23:50', 10);

    assert.equal(quote.ends_at, '2026-12-20 00:00:00');
});

test('price quote rejects negative stored tariffs', () => {
    assert.throws(
        () => quoteReservation([{
            id: 1,
            pricing_type: 'hourly',
            day_of_week: null,
            start_time: '09:00:00',
            end_time: '10:00:00',
            price: '-1.00',
        }], '2026-12-19', '09:00', 10),
        /Harga lapangan tidak valid/,
    );
});
