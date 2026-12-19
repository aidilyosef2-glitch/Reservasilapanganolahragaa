import { randomBytes } from 'node:crypto';
import { z } from 'zod';
import { pool } from './db.js';

export const bookingRules = {
    minimumDurationMinutes: 5,
    maximumDurationMinutes: 20,
    durationStepMinutes: 5,
    paymentHoldMinutes: 15,
};

const timezone = process.env.APP_TIMEZONE || 'Asia/Jakarta';
const dayLabels = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
const nonBlockingStatuses = ['cancelled', 'canceled', 'cancelled_by_customer', 'cancelled_by_admin', 'rejected', 'expired'];

export class ReservationError extends Error {
    constructor(message, status = 422, code = 'INVALID') {
        super(message);
        this.name = 'ReservationError';
        this.status = status;
        this.code = code;
    }
}

function isValidDate(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return false;
    }
    const date = new Date(`${value}T00:00:00.000Z`);
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

export function appDateTime(date = new Date()) {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(date);
    const part = (type) => parts.find((item) => item.type === type)?.value;
    return {
        date: `${part('year')}-${part('month')}-${part('day')}`,
        minuteOfDay: (Number(part('hour')) * 60) + Number(part('minute')),
    };
}

function clockMinutes(value) {
    if (/^24:00(?::00)?$/.test(String(value))) return 1440;
    const match = /^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/.exec(String(value));
    if (!match) {
        return null;
    }
    return (Number(match[1]) * 60) + Number(match[2]);
}

function dateDayOfWeek(date) {
    const [year, month, day] = date.split('-').map(Number);
    return new Date(Date.UTC(year, month - 1, day)).getUTCDay();
}

function nextDate(date) {
    const [year, month, day] = date.split('-').map(Number);
    return new Date(Date.UTC(year, month - 1, day + 1)).toISOString().slice(0, 10);
}

const selectionSchema = z.object({
    date: z.string().refine(isValidDate, 'Tanggal tidak valid.'),
    duration_minutes: z.coerce.number()
        .int()
        .min(bookingRules.minimumDurationMinutes)
        .max(bookingRules.maximumDurationMinutes)
        .refine((value) => value % bookingRules.durationStepMinutes === 0, 'Durasi harus menggunakan kelipatan 5 menit.'),
}).strict();

const bookingSchema = selectionSchema.extend({
    start_time: z.string().regex(/^([01]\d|2[0-3]):[0-5]\d$/, 'Jam mulai tidak valid.'),
    customer_note: z.string().trim().max(1000).optional().nullable(),
}).strict();

export function validateAvailabilityInput(input) {
    return selectionSchema.safeParse(input);
}

export function validateBookingInput(input) {
    return bookingSchema.safeParse(input);
}

function assertFutureDate(date) {
    if (!isValidDate(date) || date < appDateTime().date) {
        throw new ReservationError('Tanggal reservasi harus hari ini atau setelahnya.');
    }
}

function dateTime(date, time) {
    return `${date} ${time.length === 5 ? `${time}:00` : time}`;
}

function dateTimeAtMinute(date, minute) {
    if (minute === 1440) return `${nextDate(date)} 00:00:00`;
    return dateTime(date, `${String(Math.floor(minute / 60)).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`);
}

function decimalToCents(value) {
    const [whole, fraction = ''] = String(value).split('.');
    const cents = (Number(whole) * 100) + Number(fraction.padEnd(2, '0').slice(0, 2));
    if (!Number.isSafeInteger(cents) || cents < 0) {
        throw new ReservationError('Harga lapangan tidak valid.', 500, 'PRICE_CONFIG');
    }
    return cents;
}

function centsToDecimal(value) {
    return `${Math.floor(value / 100)}.${String(value % 100).padStart(2, '0')}`;
}

function pricePriority(rule) {
    const priority = {
        hourly: 1,
        weekday: 2,
        weekend: 2,
        specific_time: 3,
    }[rule.pricing_type] || 0;
    return (priority * 10) + (rule.day_of_week === null ? 0 : 1);
}

function ruleMatchesDate(rule, date, day) {
    if (
        (rule.valid_from && date < String(rule.valid_from).slice(0, 10))
        || (rule.valid_until && date > String(rule.valid_until).slice(0, 10))
        || (rule.day_of_week !== null && Number(rule.day_of_week) !== day)
    ) {
        return false;
    }
    if (rule.pricing_type === 'weekday') {
        return day >= 1 && day <= 5;
    }
    if (rule.pricing_type === 'weekend') {
        return day === 0 || day === 6;
    }
    return ['hourly', 'specific_time'].includes(rule.pricing_type);
}

export function quoteReservation(rules, date, startTime, durationMinutes) {
    const start = clockMinutes(startTime);
    const end = start === null ? null : start + durationMinutes;
    if (start === null || durationMinutes <= 0 || end > 1440) {
        throw new ReservationError('Reservasi harus berada dalam satu hari operasional.');
    }

    const day = dateDayOfWeek(date);
    const matchingRules = rules
        .filter((rule) => ruleMatchesDate(rule, date, day))
        .map((rule) => ({
            ...rule,
            startMinute: clockMinutes(rule.start_time),
            endMinute: clockMinutes(rule.end_time),
        }))
        .filter((rule) => rule.startMinute !== null && rule.endMinute !== null && rule.endMinute > rule.startMinute);

    if (matchingRules.length === 0) {
        throw new ReservationError('Lapangan belum memiliki aturan harga aktif untuk tanggal tersebut.', 422, 'NO_PRICE');
    }

    const boundaries = new Set([start, end]);
    for (const rule of matchingRules) {
        if (rule.startMinute > start && rule.startMinute < end) boundaries.add(rule.startMinute);
        if (rule.endMinute > start && rule.endMinute < end) boundaries.add(rule.endMinute);
    }

    const segments = [...boundaries].sort((a, b) => a - b);
    const lines = [];
    let subtotalCents = 0;
    for (let index = 0; index < segments.length - 1; index += 1) {
        const segmentStart = segments[index];
        const segmentEnd = segments[index + 1];
        const selected = matchingRules.filter((rule) => (
            rule.startMinute <= segmentStart && rule.endMinute >= segmentEnd
        ));
        if (selected.length === 0) {
            throw new ReservationError('Tidak ada harga aktif yang mencakup seluruh waktu pemesanan.', 422, 'PRICE_GAP');
        }

        const priority = Math.max(...selected.map(pricePriority));
        const highest = selected.filter((rule) => pricePriority(rule) === priority);
        const prices = [...new Set(highest.map((rule) => decimalToCents(rule.price)))];
        if (prices.length > 1) {
            throw new ReservationError('Aturan harga lapangan tumpang tindih dan memiliki tarif berbeda.', 422, 'PRICE_CONFLICT');
        }

        const unitCents = prices[0];
        const minutes = segmentEnd - segmentStart;
        const lineCents = Math.floor(((unitCents * minutes) + 30) / 60);
        subtotalCents += lineCents;
        lines.push({
            starts_at: dateTimeAtMinute(date, segmentStart),
            ends_at: dateTimeAtMinute(date, segmentEnd),
            duration_minutes: minutes,
            pricing_rule_id: highest[0].id,
            pricing_type: highest[0].pricing_type,
            unit_price_per_hour: centsToDecimal(unitCents),
            amount: centsToDecimal(lineCents),
        });
    }

    const averageUnitPriceCents = Math.floor(((subtotalCents * 60) + Math.floor(durationMinutes / 2)) / durationMinutes);
    return {
        currency: 'IDR',
        timezone,
        date,
        starts_at: dateTime(date, startTime),
        ends_at: dateTimeAtMinute(date, end),
        duration_minutes: durationMinutes,
        lines,
        unit_price: centsToDecimal(averageUnitPriceCents),
        subtotal: centsToDecimal(subtotalCents),
        discount: '0.00',
        total: centsToDecimal(subtotalCents),
        subtotal_cents: subtotalCents,
        total_cents: subtotalCents,
    };
}

function overlaps(startA, endA, startB, endB) {
    return startA < endB && endA > startB;
}

function fitsOperatingHours(hours, startMinute, durationMinutes) {
    let coveredUntil = startMinute;
    const requiredUntil = startMinute + durationMinutes;
    if (requiredUntil > 1440) return false;

    for (const hour of hours) {
        const open = clockMinutes(hour.open_time);
        const close = clockMinutes(hour.close_time);
        if (open === null || close === null || hour.is_closed || close <= coveredUntil) continue;
        if (open > coveredUntil) break;
        coveredUntil = Math.max(coveredUntil, close);
        if (coveredUntil >= requiredUntil) return true;
    }
    return false;
}

function queryRows(connection, sql, parameters) {
    return connection.execute(sql, parameters).then(([rows]) => rows);
}

async function findPublicField(connection, fieldId, lock = false) {
    const rows = await queryRows(
        connection,
        `SELECT fields.id, fields.tenant_id, fields.venue_id, fields.name, fields.description,
                fields.surface_type, fields.capacity, fields.dimensions,
                venues.name AS venue_name, venues.address, venues.phone,
                sports.name AS sport_name, tenants.name AS tenant_name
         FROM fields
         INNER JOIN tenants ON tenants.id = fields.tenant_id AND tenants.status = 'active'
         INNER JOIN venues ON venues.id = fields.venue_id
           AND venues.tenant_id = fields.tenant_id AND venues.status = 'active'
         INNER JOIN sports ON sports.id = fields.sport_id AND sports.is_active = 1
           AND (sports.tenant_id IS NULL OR sports.tenant_id = fields.tenant_id)
         WHERE fields.id = ? AND fields.status = 'available' AND fields.deleted_at IS NULL
         LIMIT 1 ${lock ? 'FOR UPDATE' : ''}`,
        [fieldId],
    );
    if (!rows[0]) {
        throw new ReservationError('Lapangan tidak tersedia atau sudah tidak aktif.', 404);
    }
    return rows[0];
}

async function loadDayData(connection, field, date, durationMinutes) {
    const day = dateDayOfWeek(date);
    const [hours, blocks, reservations, priceRules] = await Promise.all([
        queryRows(
            connection,
            `SELECT open_time, close_time, is_closed
             FROM operating_hours
             WHERE tenant_id = ? AND field_id = ? AND day_of_week = ? AND is_closed = 0
             ORDER BY open_time`,
            [field.tenant_id, field.id, day],
        ),
        queryRows(
            connection,
            `SELECT DATE_FORMAT(schedule_blocks.starts_at, '%Y-%m-%d %H:%i:%s') AS starts_at,
                    DATE_FORMAT(schedule_blocks.ends_at, '%Y-%m-%d %H:%i:%s') AS ends_at
             FROM schedule_blocks
             WHERE schedule_blocks.tenant_id = ?
               AND schedule_blocks.starts_at < ?
               AND schedule_blocks.ends_at > ?
               AND (
                    NOT EXISTS (
                        SELECT 1 FROM schedule_block_fields scoped_fields
                        WHERE scoped_fields.tenant_id = schedule_blocks.tenant_id
                          AND scoped_fields.schedule_block_id = schedule_blocks.id
                    )
                    OR EXISTS (
                        SELECT 1 FROM schedule_block_fields matching_field
                        WHERE matching_field.tenant_id = schedule_blocks.tenant_id
                          AND matching_field.schedule_block_id = schedule_blocks.id
                          AND matching_field.field_id = ?
                    )
               )`,
            [field.tenant_id, `${nextDate(date)} 00:00:00`, `${date} 00:00:00`, field.id],
        ),
        queryRows(
            connection,
            `SELECT DATE_FORMAT(reservation_details.start_datetime, '%Y-%m-%d %H:%i:%s') AS starts_at,
                    DATE_FORMAT(reservation_details.end_datetime, '%Y-%m-%d %H:%i:%s') AS ends_at
             FROM reservation_details
             INNER JOIN reservations
               ON reservations.tenant_id = reservation_details.tenant_id
              AND reservations.id = reservation_details.reservation_id
             WHERE reservation_details.tenant_id = ?
               AND reservation_details.field_id = ?
               AND reservation_details.start_datetime < ?
               AND reservation_details.end_datetime > ?
               AND reservations.status NOT IN (${nonBlockingStatuses.map(() => '?').join(', ')})
               AND (
                    reservations.status <> 'pending_payment'
                    OR reservations.hold_expires_at IS NULL
                    OR reservations.hold_expires_at > NOW()
               )`,
            [
                field.tenant_id,
                field.id,
                `${nextDate(date)} 00:00:00`,
                `${date} 00:00:00`,
                ...nonBlockingStatuses,
            ],
        ),
        queryRows(
            connection,
            `SELECT id, pricing_type, day_of_week, start_time, end_time, price,
                    DATE_FORMAT(valid_from, '%Y-%m-%d') AS valid_from,
                    DATE_FORMAT(valid_until, '%Y-%m-%d') AS valid_until
             FROM field_prices
             WHERE tenant_id = ? AND field_id = ? AND is_active = 1
               AND (valid_from IS NULL OR valid_from <= ?)
               AND (valid_until IS NULL OR valid_until >= ?)`,
            [field.tenant_id, field.id, date, date],
        ),
    ]);

    const appNow = appDateTime();
    const nowTime = appNow.date === date ? appNow.minuteOfDay : -1;
    const slots = [];
    const step = bookingRules.durationStepMinutes;

    for (const hour of hours) {
        const opening = clockMinutes(hour.open_time);
        const closing = clockMinutes(hour.close_time);
        if (opening === null || closing === null || closing <= opening) continue;

        for (let start = opening; start + durationMinutes <= closing; start += step) {
            if (start <= nowTime || !fitsOperatingHours(hours, start, durationMinutes)) continue;
            const end = start + durationMinutes;
            const startDateTime = dateTime(date, `${String(Math.floor(start / 60)).padStart(2, '0')}:${String(start % 60).padStart(2, '0')}`);
            const endDateTime = dateTimeAtMinute(date, end);
            const hasBlock = blocks.some((block) => overlaps(
                startDateTime,
                endDateTime,
                block.starts_at,
                block.ends_at,
            ));
            const hasReservation = reservations.some((reservation) => overlaps(
                startDateTime,
                endDateTime,
                reservation.starts_at,
                reservation.ends_at,
            ));
            if (hasBlock || hasReservation) continue;

            const startTime = `${String(Math.floor(start / 60)).padStart(2, '0')}:${String(start % 60).padStart(2, '0')}`;
            try {
                const quote = quoteReservation(priceRules, date, startTime, durationMinutes);
                slots.push({ start_time: startTime, end_time: endDateTime.slice(11, 16), total: quote.total });
            } catch (error) {
                if (
                    !(error instanceof ReservationError)
                    || !['NO_PRICE', 'PRICE_GAP'].includes(error.code)
                ) {
                    throw error;
                }
            }
        }
    }

    return [...new Map(slots.map((slot) => [slot.start_time, slot])).values()];
}

export async function getFieldDetails(fieldId) {
    const field = await findPublicField(pool, fieldId);
    const [photos, facilities, prices, operatingHours] = await Promise.all([
        queryRows(
            pool,
            `SELECT path, alt_text FROM field_photos
             WHERE tenant_id = ? AND field_id = ?
             ORDER BY sort_order, id`,
            [field.tenant_id, field.id],
        ),
        queryRows(
            pool,
            `SELECT facilities.name
             FROM facilities
             INNER JOIN facility_field ON facility_field.facility_id = facilities.id
               AND facility_field.tenant_id = facilities.tenant_id
             WHERE facility_field.tenant_id = ? AND facility_field.field_id = ?
               AND facilities.is_active = 1
             ORDER BY facilities.name`,
            [field.tenant_id, field.id],
        ),
        queryRows(
            pool,
            `SELECT pricing_type, day_of_week, start_time, end_time, price,
                    DATE_FORMAT(valid_from, '%Y-%m-%d') AS valid_from,
                    DATE_FORMAT(valid_until, '%Y-%m-%d') AS valid_until
             FROM field_prices
             WHERE tenant_id = ? AND field_id = ? AND is_active = 1
             ORDER BY price`,
            [field.tenant_id, field.id],
        ),
        queryRows(
            pool,
            `SELECT day_of_week, open_time, close_time, is_closed
             FROM operating_hours
             WHERE tenant_id = ? AND field_id = ?
             ORDER BY day_of_week, open_time`,
            [field.tenant_id, field.id],
        ),
    ]);

    return {
        ...field,
        photos: photos.map((photo) => ({
            url: `/storage/${photo.path}`,
            alt: photo.alt_text || field.name,
        })),
        facilities: facilities.map((facility) => facility.name),
        prices: prices.map((price) => ({
            ...price,
            start_time: String(price.start_time).slice(0, 5),
            end_time: String(price.end_time).slice(0, 5),
        })),
        operating_hours: operatingHours.map((hour) => ({
            ...hour,
            day_name: dayLabels[Number(hour.day_of_week)],
            open_time: String(hour.open_time).slice(0, 5),
            close_time: String(hour.close_time).slice(0, 5),
        })),
        booking: bookingRules,
    };
}

export async function getFieldAvailability(fieldId, input) {
    const parsed = validateAvailabilityInput(input);
    if (!parsed.success) {
        throw new ReservationError(parsed.error.issues[0]?.message || 'Pilihan jadwal tidak valid.');
    }
    const { date, duration_minutes: durationMinutes } = parsed.data;
    assertFutureDate(date);
    const field = await findPublicField(pool, fieldId);
    const times = await loadDayData(pool, field, date, durationMinutes);
    return { date, duration_minutes: durationMinutes, times };
}

export async function createReservation(customerId, fieldId, input, ipAddress = null) {
    const parsed = validateBookingInput(input);
    if (!parsed.success) {
        throw new ReservationError(parsed.error.issues[0]?.message || 'Data reservasi tidak valid.');
    }

    const { date, start_time: startTime, duration_minutes: durationMinutes } = parsed.data;
    assertFutureDate(date);
    const startsAtMinute = clockMinutes(startTime);
    if (startsAtMinute === null || startsAtMinute + durationMinutes > 1440) {
        throw new ReservationError('Reservasi harus berada dalam satu hari operasional.');
    }
    const current = appDateTime();
    if (date === current.date && startsAtMinute <= current.minuteOfDay) {
        throw new ReservationError('Waktu mulai harus berada di masa depan.');
    }

    const connection = await pool.getConnection();
    let transactionStarted = false;
    try {
        await connection.beginTransaction();
        transactionStarted = true;
        const field = await findPublicField(connection, fieldId, true);
        const slots = await loadDayData(connection, field, date, durationMinutes);
        if (!slots.some((slot) => slot.start_time === startTime)) {
            throw new ReservationError('Slot tersebut sudah tidak tersedia. Pilih waktu lain.', 409);
        }

        const priceRules = await queryRows(
            connection,
            `SELECT id, pricing_type, day_of_week, start_time, end_time, price,
                    DATE_FORMAT(valid_from, '%Y-%m-%d') AS valid_from,
                    DATE_FORMAT(valid_until, '%Y-%m-%d') AS valid_until
             FROM field_prices
             WHERE tenant_id = ? AND field_id = ? AND is_active = 1
               AND (valid_from IS NULL OR valid_from <= ?)
               AND (valid_until IS NULL OR valid_until >= ?)`,
            [field.tenant_id, field.id, date, date],
        );
        const quote = quoteReservation(priceRules, date, startTime, durationMinutes);

        await connection.execute(
            `INSERT INTO customer_tenants (tenant_id, user_id, created_at, updated_at)
             VALUES (?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)`,
            [field.tenant_id, customerId],
        );

        let reservationCode;
        for (let attempt = 0; attempt < 3; attempt += 1) {
            reservationCode = `RSV-${randomBytes(6).toString('hex').toUpperCase()}`;
            const [existing] = await connection.execute(
                'SELECT id FROM reservations WHERE tenant_id = ? AND reservation_code = ? LIMIT 1',
                [field.tenant_id, reservationCode],
            );
            if (existing.length === 0) break;
            reservationCode = null;
        }
        if (!reservationCode) {
            throw new Error('Unable to allocate a unique reservation code.');
        }

        const startDateTime = dateTime(date, startTime);
        const endDateTime = quote.ends_at;
        const customerNote = parsed.data.customer_note?.trim() || null;
        const [reservationResult] = await connection.execute(
            `INSERT INTO reservations
                (tenant_id, customer_id, reservation_code, status, start_datetime, end_datetime,
                 hold_expires_at, total_amount, customer_note, created_at, updated_at)
             VALUES (?, ?, ?, 'pending_payment', ?, ?,
                     DATE_ADD(NOW(), INTERVAL ? MINUTE), ?, ?, NOW(), NOW())`,
            [
                field.tenant_id,
                customerId,
                reservationCode,
                startDateTime,
                endDateTime,
                bookingRules.paymentHoldMinutes,
                quote.total,
                customerNote,
            ],
        );
        const reservationId = reservationResult.insertId;
        await connection.execute(
            `INSERT INTO reservation_details
                (tenant_id, reservation_id, field_id, start_datetime, end_datetime,
                 duration_minutes, unit_price, subtotal, pricing_snapshot, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())`,
            [
                field.tenant_id,
                reservationId,
                field.id,
                startDateTime,
                endDateTime,
                durationMinutes,
                quote.unit_price,
                quote.subtotal,
                JSON.stringify(quote),
            ],
        );

        const transactionCode = `PAY-${randomBytes(12).toString('hex').toUpperCase()}`;
        await connection.execute(
            `INSERT INTO payments
                (tenant_id, reservation_id, payment_method_id, payment_method, status, amount,
                 transaction_code, customer_id, created_at, updated_at)
             VALUES (?, ?, NULL, 'unselected', 'unpaid', ?, ?, ?, NOW(), NOW())`,
            [field.tenant_id, reservationId, quote.total, transactionCode, customerId],
        );
        await connection.execute(
            `INSERT INTO audit_logs
                (tenant_id, user_id, action, entity_type, entity_id, metadata, ip_address, created_at, updated_at)
             VALUES (?, ?, 'reservation.created', 'reservation', ?, ?, ?, NOW(), NOW())`,
            [
                field.tenant_id,
                customerId,
                reservationId,
                JSON.stringify({
                    reservation_code: reservationCode,
                    status: 'pending_payment',
                    start_datetime: startDateTime,
                    end_datetime: endDateTime,
                    total_amount: quote.total,
                }),
                ipAddress,
            ],
        );

        const [rows] = await connection.execute(
            `SELECT reservations.id, reservations.reservation_code, reservations.status,
                    DATE_FORMAT(reservations.start_datetime, '%Y-%m-%d %H:%i:%s') AS start_datetime,
                    DATE_FORMAT(reservations.end_datetime, '%Y-%m-%d %H:%i:%s') AS end_datetime,
                    DATE_FORMAT(reservations.hold_expires_at, '%Y-%m-%d %H:%i:%s') AS hold_expires_at,
                    reservations.total_amount, fields.name AS field_name,
                    tenants.name AS tenant_name
             FROM reservations
             INNER JOIN fields ON fields.id = ? AND fields.tenant_id = reservations.tenant_id
             INNER JOIN tenants ON tenants.id = reservations.tenant_id
             WHERE reservations.id = ? AND reservations.tenant_id = ? AND reservations.customer_id = ?`,
            [field.id, reservationId, field.tenant_id, customerId],
        );

        await connection.commit();
        transactionStarted = false;
        return { reservation: rows[0], payment: { status: 'unpaid', amount: quote.total } };
    } catch (error) {
        if (transactionStarted) {
            await connection.rollback();
        }
        throw error;
    } finally {
        connection.release();
    }
}

async function attachPaymentMethods(reservation) {
    const [methods] = await pool.execute(
        `SELECT id, display_name, method_type, instructions, details
         FROM payment_methods
         WHERE tenant_id = ? AND is_active = 1
         ORDER BY FIELD(method_type, 'qris', 'ewallet', 'bank_transfer'), id`,
        [reservation.tenant_id],
    );
    return {
        ...reservation,
        payment_methods: methods.map((m) => ({
            id: Number(m.id),
            display_name: m.display_name,
            method_type: m.method_type,
            instructions: m.instructions,
            details: typeof m.details === 'string' ? JSON.parse(m.details) : (m.details || {}),
        })),
    };
}

export async function getCustomerReservation(customerId, reservationId) {
    const [rows] = await pool.execute(
        `SELECT reservations.id, reservations.tenant_id, reservations.reservation_code, reservations.status,
                DATE_FORMAT(reservations.start_datetime, '%Y-%m-%d %H:%i:%s') AS start_datetime,
                DATE_FORMAT(reservations.end_datetime, '%Y-%m-%d %H:%i:%s') AS end_datetime,
                DATE_FORMAT(reservations.hold_expires_at, '%Y-%m-%d %H:%i:%s') AS hold_expires_at,
                reservations.total_amount, reservations.customer_note,
                reservation_details.duration_minutes,
                fields.name AS field_name, tenants.name AS tenant_name,
                payments.status AS payment_status,
                payments.payment_method,
                payments.reference AS payment_reference
         FROM reservations
         INNER JOIN reservation_details
           ON reservation_details.tenant_id = reservations.tenant_id
          AND reservation_details.reservation_id = reservations.id
         INNER JOIN fields ON fields.tenant_id = reservation_details.tenant_id
           AND fields.id = reservation_details.field_id
         INNER JOIN tenants ON tenants.id = reservations.tenant_id
         LEFT JOIN payments ON payments.tenant_id = reservations.tenant_id
           AND payments.reservation_id = reservations.id
         WHERE reservations.id = ? AND reservations.customer_id = ?
         ORDER BY payments.id DESC
         LIMIT 1`,
        [reservationId, customerId],
    );
    if (!rows[0]) {
        throw new ReservationError('Reservasi tidak ditemukan.', 404);
    }
    return attachPaymentMethods(rows[0]);
}

export async function getGuestReservation(reservationId) {
    const [rows] = await pool.execute(
        `SELECT reservations.id, reservations.tenant_id, reservations.reservation_code, reservations.status,
                DATE_FORMAT(reservations.start_datetime, '%Y-%m-%d %H:%i:%s') AS start_datetime,
                DATE_FORMAT(reservations.end_datetime, '%Y-%m-%d %H:%i:%s') AS end_datetime,
                DATE_FORMAT(reservations.hold_expires_at, '%Y-%m-%d %H:%i:%s') AS hold_expires_at,
                reservations.total_amount, reservations.customer_note,
                reservation_details.duration_minutes,
                fields.name AS field_name, tenants.name AS tenant_name,
                payments.status AS payment_status,
                payments.payment_method,
                payments.reference AS payment_reference
         FROM reservations
         INNER JOIN reservation_details
           ON reservation_details.tenant_id = reservations.tenant_id
          AND reservation_details.reservation_id = reservations.id
         INNER JOIN fields ON fields.tenant_id = reservation_details.tenant_id
           AND fields.id = reservation_details.field_id
         INNER JOIN tenants ON tenants.id = reservations.tenant_id
         LEFT JOIN payments ON payments.tenant_id = reservations.tenant_id
           AND payments.reservation_id = reservations.id
         WHERE reservations.id = ?
         ORDER BY payments.id DESC
         LIMIT 1`,
        [reservationId],
    );
    if (!rows[0]) {
        throw new ReservationError('Reservasi tidak ditemukan.', 404);
    }
    return attachPaymentMethods(rows[0]);
}
