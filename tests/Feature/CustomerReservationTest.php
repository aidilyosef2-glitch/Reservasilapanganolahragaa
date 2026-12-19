<?php

namespace Tests\Feature;

use App\Models\Field;
use App\Models\FieldPhoto;
use App\Models\FieldPrice;
use App\Models\OperatingHour;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationDetail;
use App\Models\Role;
use App\Models\ScheduleBlock;
use App\Models\Sport;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\ReservationNotification;
use App\Services\TenantFieldScheduleService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerReservationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2027-01-01 07:00:00', config('app.timezone')));
    }

    public function test_customer_can_browse_quote_and_create_a_tenant_scoped_reservation(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $admin = $this->tenantAdmin($tenant, 'admin@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $this->openEveryDay($tenant, $field);
        $this->price($tenant, $field, 'hourly', '08:00', '20:00', '120000.00');

        $this->actingAs($customer)
            ->get(route('customer.fields.index'))
            ->assertOk()
            ->assertSee('Lapangan A')
            ->assertSee($tenant->name);

        $this->get(route('customer.fields.availability', $field).'?date=2027-01-01&duration_minutes=10')
            ->assertOk()
            ->assertJsonFragment(['10:00']);

        $this->get(route('customer.fields.quote', $field).'?date=2027-01-01&start_time=10%3A00&duration_minutes=10')
            ->assertOk()
            ->assertJsonPath('total', '20000.00')
            ->assertJsonPath('duration_minutes', 10);

        $response = $this->post(route('customer.fields.reservations.store', $field), [
            'date' => '2027-01-01',
            'start_time' => '10:00',
            'duration_minutes' => 10,
            'customer_note' => 'Mohon siapkan bola.',
        ]);
        $reservation = Reservation::query()->withoutGlobalScopes()->firstOrFail();

        $response->assertRedirect(route('customer.reservations.show', $reservation))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Reservasi berhasil dibuat dan tagihan telah disiapkan. Slot ditahan selama '
                .config('reservations.payment_hold_minutes').' menit; lanjutkan pembayaran dari detail reservasi.');
        $this->assertSame('pending_payment', $reservation->status);
        $this->assertSame('20000.00', $reservation->total_amount);
        $this->assertSame('Mohon siapkan bola.', $reservation->customer_note);
        $this->assertStringStartsWith('RSV-', $reservation->reservation_code);
        $this->assertNotNull($reservation->hold_expires_at);
        $this->assertDatabaseHas('customer_tenants', [
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
        ]);
        $this->assertDatabaseHas('reservation_details', [
            'tenant_id' => $tenant->id,
            'reservation_id' => $reservation->id,
            'field_id' => $field->id,
            'duration_minutes' => 10,
            'subtotal' => '20000.00',
        ]);
        $this->assertNotNull(ReservationDetail::query()->withoutGlobalScopes()->firstOrFail()->pricing_snapshot);
        $this->assertDatabaseHas('payments', [
            'tenant_id' => $tenant->id,
            'reservation_id' => $reservation->id,
            'customer_id' => $customer->id,
            'amount' => '20000.00',
            'status' => 'unpaid',
        ]);
        $this->assertSame(1, Payment::query()->withoutGlobalScopes()->where('reservation_id', $reservation->id)->count());
        $this->assertDatabaseHas('notifications', [
            'tenant_id' => $tenant->id,
            'notifiable_type' => User::class,
            'notifiable_id' => $customer->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'tenant_id' => $tenant->id,
            'notifiable_type' => User::class,
            'notifiable_id' => $admin->id,
        ]);
        $this->get(route('customer.reservations.show', $reservation))
            ->assertOk()
            ->assertSee($reservation->reservation_code)
            ->assertSee('Menunggu pembayaran');
    }

    public function test_notification_list_is_private_and_opening_or_marking_all_updates_read_state(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $otherCustomer = $this->customer('other@example.test');

        $customer->notify(new ReservationNotification(
            'Pesan milik saya',
            'Pembaruan reservasi pribadi.',
            'reservation_created',
            (int) $tenant->id,
        ));
        $otherCustomer->notify(new ReservationNotification(
            'Pesan milik orang lain',
            'Tidak boleh tampil.',
            'reservation_created',
            (int) $tenant->id,
        ));
        $notification = $customer->notifications()->firstOrFail();

        $this->actingAs($customer)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Pesan milik saya')
            ->assertDontSee('Pesan milik orang lain');

        $this->get(route('notifications.open', $notification->id))
            ->assertRedirect(route('notifications.index'));
        $this->assertNotNull($notification->fresh()->read_at);

        $customer->notify(new ReservationNotification(
            'Pesan berikutnya',
            'Belum dibaca.',
            'reservation_created',
            (int) $tenant->id,
        ));
        $this->patch(route('notifications.read-all'))
            ->assertRedirect(route('notifications.index'));
        $this->assertSame(0, $customer->unreadNotifications()->count());
        $this->assertSame(1, $otherCustomer->unreadNotifications()->count());
    }

    public function test_tenant_admin_cannot_read_notifications_tagged_for_another_tenant(): void
    {
        $tenant = $this->tenant('court-a');
        $otherTenant = $this->tenant('court-b');
        $admin = $this->tenantAdmin($tenant, 'admin@example.test');
        $admin->notify(new ReservationNotification(
            'Pembaruan tenant lain',
            'Tidak boleh ditampilkan.',
            'reservation_created',
            (int) $otherTenant->id,
        ));
        $notification = $admin->notifications()->firstOrFail();

        $this->actingAs($admin)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertDontSee('Pembaruan tenant lain');
        $this->get(route('notifications.open', $notification->id))
            ->assertNotFound();
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_confirmed_reservation_reminder_is_sent_once_in_the_local_time_window(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $customer->tenants()->attach($tenant->id);
        $reservation = Reservation::query()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'reservation_code' => 'RSV-REMINDER01',
            'status' => 'confirmed',
            'start_datetime' => CarbonImmutable::now(config('app.timezone'))->addDay(),
            'end_datetime' => CarbonImmutable::now(config('app.timezone'))->addDay()->addHour(),
            'hold_expires_at' => null,
            'total_amount' => '100000.00',
        ]);

        $this->artisan('reservations:send-reminders')
            ->expectsOutput('Sent 1 reservation reminder(s).')
            ->assertExitCode(0);
        $this->artisan('reservations:send-reminders')
            ->expectsOutput('Sent 0 reservation reminder(s).')
            ->assertExitCode(0);

        $this->assertSame(1, $customer->notifications()
            ->where('data->dedupe_key', 'reservation-reminder:'.$reservation->id)
            ->count());
        $this->assertDatabaseHas('notifications', [
            'tenant_id' => $tenant->id,
            'notifiable_type' => User::class,
            'notifiable_id' => $customer->id,
        ]);
    }

    public function test_price_is_snapshotted_by_time_segment_and_conflicting_bookings_are_rejected(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $this->openEveryDay($tenant, $field);
        $this->price($tenant, $field, 'hourly', '08:00', '20:00', '120000.00');
        $this->price($tenant, $field, 'specific_time', '10:00', '11:00', '240000.00');

        $this->actingAs($customer)
            ->post(route('customer.fields.reservations.store', $field), [
                'date' => '2027-01-01',
                'start_time' => '09:55',
                'duration_minutes' => 10,
            ])
            ->assertRedirect();

        $reservation = Reservation::query()->withoutGlobalScopes()->firstOrFail();
        $snapshot = ReservationDetail::query()->withoutGlobalScopes()->firstOrFail()->pricing_snapshot;
        $this->assertSame('30000.00', $reservation->total_amount);
        $this->assertCount(2, $snapshot['lines']);
        $this->assertFalse(
            app(TenantFieldScheduleService::class)->isAvailable(
                (int) $tenant->id,
                (int) $field->id,
                CarbonImmutable::parse('2027-01-01 10:00', config('app.timezone')),
                CarbonImmutable::parse('2027-01-01 10:10', config('app.timezone')),
            )
        );

        $this->post(route('customer.fields.reservations.store', $field), [
            'date' => '2027-01-01',
            'start_time' => '10:00',
            'duration_minutes' => 10,
        ])->assertSessionHasErrors('start_time');

        $this->assertSame(1, Reservation::query()->withoutGlobalScopes()->count());
    }

    public function test_overlapping_price_rules_with_different_rates_are_rejected(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $this->openEveryDay($tenant, $field);
        $this->price($tenant, $field, 'hourly', '08:00', '20:00', '120000.00');
        $this->price($tenant, $field, 'specific_time', '10:00', '11:00', '200000.00');
        $this->price($tenant, $field, 'specific_time', '10:00', '11:00', '250000.00');

        $this->actingAs($customer)
            ->post(route('customer.fields.reservations.store', $field), [
                'date' => '2027-01-01',
                'start_time' => '10:00',
                'duration_minutes' => 10,
            ])
            ->assertSessionHasErrors('start_time');

        $this->assertSame(0, Reservation::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, $customer->fresh()->tenants()->count());
    }

    public function test_booking_rejects_a_past_start_even_when_the_schedule_was_open(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $this->openEveryDay($tenant, $field);
        $this->price($tenant, $field, 'hourly', '08:00', '20:00', '120000.00');
        $this->travelTo(CarbonImmutable::parse('2027-01-01 11:00:00', config('app.timezone')));

        $this->actingAs($customer)
            ->post(route('customer.fields.reservations.store', $field), [
                'date' => '2027-01-01',
                'start_time' => '10:00',
                'duration_minutes' => 10,
            ])
            ->assertSessionHasErrors('start_time');

        $this->assertSame(0, Reservation::query()->withoutGlobalScopes()->count());
    }

    public function test_booking_rejects_closed_hours_and_maintenance_and_cancel_releases_slot(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $this->openEveryDay($tenant, $field);
        $this->price($tenant, $field, 'hourly', '08:00', '20:00', '120000.00');
        ScheduleBlock::query()->create([
            'tenant_id' => $tenant->id,
            'type' => 'maintenance',
            'reason' => 'Perawatan rutin',
            'starts_at' => '2027-01-01 10:00:00',
            'ends_at' => '2027-01-01 11:00:00',
        ]);

        $this->actingAs($customer)
            ->post(route('customer.fields.reservations.store', $field), [
                'date' => '2027-01-01',
                'start_time' => '07:00',
                'duration_minutes' => 10,
            ])
            ->assertSessionHasErrors('start_time');
        $this->post(route('customer.fields.reservations.store', $field), [
            'date' => '2027-01-01',
            'start_time' => '10:00',
            'duration_minutes' => 10,
        ])->assertSessionHasErrors('start_time');
        $this->assertSame(0, Reservation::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, $customer->fresh()->tenants()->count());

        ScheduleBlock::query()->withoutGlobalScopes()->delete();
        $this->post(route('customer.fields.reservations.store', $field), [
            'date' => '2027-01-01',
            'start_time' => '10:00',
            'duration_minutes' => 10,
        ])->assertRedirect();
        $reservation = Reservation::query()->withoutGlobalScopes()->firstOrFail();
        $this->patch(route('customer.reservations.cancel', $reservation))
            ->assertRedirect(route('customer.reservations.show', $reservation));
        $this->assertSame('cancelled_by_customer', $reservation->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
            'action' => 'reservation.status_changed',
            'entity_type' => Reservation::class,
            'entity_id' => $reservation->id,
        ]);
        $this->get(route('customer.reservations.index', ['status' => 'cancelled']))
            ->assertOk()
            ->assertSee($reservation->reservation_code)
            ->assertSee('Dibatalkan');
        $this->assertTrue(app(TenantFieldScheduleService::class)->isAvailable(
            (int) $tenant->id,
            (int) $field->id,
            CarbonImmutable::parse('2027-01-01 10:00', config('app.timezone')),
            CarbonImmutable::parse('2027-01-01 10:10', config('app.timezone')),
        ));
    }

    public function test_customer_history_and_tenant_reservation_list_are_isolated(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $customer = $this->customer('customer@example.test');
        $fieldA = $this->field($tenantA, 'Lapangan A');
        $fieldB = $this->field($tenantB, 'Lapangan B');
        $this->openEveryDay($tenantA, $fieldA);
        $this->openEveryDay($tenantB, $fieldB);
        $this->price($tenantA, $fieldA, 'hourly', '08:00', '20:00', '120000.00');
        $this->price($tenantB, $fieldB, 'hourly', '08:00', '20:00', '150000.00');

        $this->actingAs($customer)->post(route('customer.fields.reservations.store', $fieldA), [
            'date' => '2027-01-01',
            'start_time' => '10:00',
            'duration_minutes' => 10,
        ])->assertRedirect();
        $reservationA = Reservation::query()->withoutGlobalScopes()->where('tenant_id', $tenantA->id)->firstOrFail();
        $this->post(route('customer.fields.reservations.store', $fieldB), [
            'date' => '2027-01-01',
            'start_time' => '10:00',
            'duration_minutes' => 10,
        ])->assertRedirect();
        $reservationB = Reservation::query()->withoutGlobalScopes()->where('tenant_id', $tenantB->id)->firstOrFail();

        $this->get(route('customer.reservations.index'))
            ->assertOk()
            ->assertSee($reservationA->reservation_code)
            ->assertSee($reservationB->reservation_code);
        $otherCustomer = $this->customer('other@example.test');
        $this->actingAs($otherCustomer)
            ->get(route('customer.reservations.show', $reservationA))
            ->assertNotFound();
        $this->patch(route('customer.reservations.cancel', $reservationA))->assertNotFound();

        $adminA = $this->tenantAdmin($tenantA, 'admin-a@example.test');
        $this->actingAs($adminA)
            ->get(route('tenant.reservations.index'))
            ->assertOk()
            ->assertSee($reservationA->reservation_code)
            ->assertDontSee($reservationB->reservation_code);
        $this->get(route('tenant.reservations.show', $reservationB))->assertNotFound();
    }

    public function test_customer_can_search_filter_and_view_reservation_history_and_details(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $this->openEveryDay($tenant, $field);
        $this->price($tenant, $field, 'hourly', '08:00', '20:00', '120000.00');
        FieldPhoto::query()->create([
            'tenant_id' => $tenant->id,
            'field_id' => $field->id,
            'path' => 'fields/lapangan-a.jpg',
            'alt_text' => 'Lapangan A sisi utama',
            'sort_order' => 0,
        ]);

        $this->actingAs($customer)->post(route('customer.fields.reservations.store', $field), [
            'date' => '2027-01-01',
            'start_time' => '10:00',
            'duration_minutes' => 10,
            'customer_note' => 'Siapkan bola.',
        ])->assertRedirect();
        $reservation = Reservation::query()->withoutGlobalScopes()->firstOrFail();

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
            'action' => 'reservation.status_changed',
            'entity_type' => Reservation::class,
            'entity_id' => $reservation->id,
        ]);

        $this->get(route('customer.reservations.index', ['q' => $reservation->reservation_code, 'status' => 'pending_payment']))
            ->assertOk()
            ->assertSee($reservation->reservation_code)
            ->assertSee('Lapangan A')
            ->assertSee('Futsal')
            ->assertSee('10 menit')
            ->assertSee('Menunggu pembayaran')
            ->assertSee('Belum dibayar');
        $this->get(route('customer.reservations.index', ['q' => 'Lapangan A']))
            ->assertOk()
            ->assertSee($reservation->reservation_code);

        $this->get(route('customer.reservations.show', $reservation))
            ->assertOk()
            ->assertSee('Lapangan A sisi utama')
            ->assertSee('Tanggal pemesanan')
            ->assertSee('Futsal')
            ->assertSee('Siapkan bola.')
            ->assertSee('Riwayat perubahan status')
            ->assertSee('Reservasi dibuat')
            ->assertSee('Menunggu pembayaran')
            ->assertSee('Kembali ke riwayat reservasi');
    }

    public function test_expired_payment_hold_is_released_and_marked_expired(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $this->openEveryDay($tenant, $field);
        $this->price($tenant, $field, 'hourly', '08:00', '20:00', '120000.00');

        $this->actingAs($customer)->post(route('customer.fields.reservations.store', $field), [
            'date' => '2027-01-01',
            'start_time' => '10:00',
            'duration_minutes' => 10,
        ])->assertRedirect();
        $reservation = Reservation::query()->withoutGlobalScopes()->firstOrFail();

        $this->travel(16)->minutes();
        $this->get(route('customer.reservations.index'))->assertOk();
        $this->assertSame('expired', $reservation->fresh()->status);
        $this->assertTrue(app(TenantFieldScheduleService::class)->isAvailable(
            (int) $tenant->id,
            (int) $field->id,
            CarbonImmutable::parse('2027-01-01 10:00', config('app.timezone')),
            CarbonImmutable::parse('2027-01-01 10:10', config('app.timezone')),
        ));
    }

    private function tenant(string $slug): Tenant
    {
        return Tenant::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'status' => 'active',
        ]);
    }

    private function customer(string $email): User
    {
        $user = User::factory()->create([
            'tenant_id' => null,
            'email' => $email,
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $role = Role::query()->where('name', 'customer')->firstOrFail();
        $user->roles()->attach($role->id, ['tenant_id' => null]);

        return $user;
    }

    private function tenantAdmin(Tenant $tenant, string $email): User
    {
        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'email' => $email,
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $role = Role::query()->where('name', 'tenant-admin')->firstOrFail();
        $admin->roles()->attach($role->id, ['tenant_id' => $tenant->id]);

        return $admin;
    }

    private function field(Tenant $tenant, string $name): Field
    {
        $venue = Venue::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'address' => 'Jalan Olahraga',
            'status' => 'active',
        ]);
        $sport = Sport::query()->firstOrCreate(['slug' => 'futsal'], ['name' => 'Futsal']);

        return Field::query()->create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'sport_id' => $sport->id,
            'name' => $name,
            'status' => 'available',
        ]);
    }

    private function openEveryDay(Tenant $tenant, Field $field): void
    {
        for ($day = 0; $day <= 6; $day++) {
            OperatingHour::query()->create([
                'tenant_id' => $tenant->id,
                'field_id' => $field->id,
                'day_of_week' => $day,
                'open_time' => '08:00:00',
                'close_time' => '20:00:00',
                'is_closed' => false,
            ]);
        }
    }

    private function price(
        Tenant $tenant,
        Field $field,
        string $type,
        string $startTime,
        string $endTime,
        string $amount,
    ): void {
        FieldPrice::query()->create([
            'tenant_id' => $tenant->id,
            'field_id' => $field->id,
            'pricing_type' => $type,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'price' => $amount,
            'is_active' => true,
        ]);
    }
}
