<?php

namespace Tests\Feature;

use App\Models\Field;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationDetail;
use App\Models\Role;
use App\Models\Sport;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TenantDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-18 17:22:34', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_dashboard_statistics_charts_and_schedule_only_include_the_authenticated_tenant(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $adminA = $this->userWithRole('tenant-admin', $tenantA, 'admin-a@example.test');
        $customerA = $this->userWithRole('customer', $tenantA, 'customer-a@example.test');
        $customerB = $this->userWithRole('customer', $tenantB, 'customer-b@example.test');
        $fieldA = $this->field($tenantA, 'Court A');
        $fieldB = $this->field($tenantB, 'Court B');

        $valid = $this->reservation($tenantA, $customerA, $fieldA, 'A-VALID', 'confirmed');
        $cancelled = $this->reservation($tenantA, $customerA, $fieldA, 'A-CANCELLED', 'cancelled');
        $this->reservation($tenantB, $customerB, $fieldB, 'B-SECRET', 'confirmed');
        $this->payment($tenantA, $valid, 'paid', 150000);
        $this->payment($tenantA, $cancelled, 'verified', 80000);
        $this->payment($tenantB, Reservation::query()->forTenant($tenantB->id)->where('reservation_code', 'B-SECRET')->firstOrFail(), 'verified', 900000);

        $response = $this->actingAs($adminA)
            ->get(route('tenant.dashboard', ['tenant_id' => $tenantB->id]))
            ->assertOk()
            ->assertSee($tenantA->name)
            ->assertSee('A-VALID')
            ->assertSee('A-CANCELLED')
            ->assertDontSee('B-SECRET')
            ->assertDontSee('Court B')
            ->assertSee('150.000');

        preg_match('/<script type="application\/json" id="dashboard-chart-data">(.*?)<\/script>/s', $response->getContent(), $matches);
        $charts = json_decode($matches[1] ?? '', true, flags: JSON_THROW_ON_ERROR);

        $this->assertEquals([2.0], $charts['reservations']['values']);
        $this->assertEquals([150000.0], $charts['revenue']['values']);
        $this->assertSame(['Court A'], $charts['popular_fields']['labels']);
        $this->assertSame([1], $charts['popular_fields']['values']);
        $this->assertSame(1, substr_count($response->getContent(), 'A-VALID'));
        $this->assertDatabaseHas('payments', [
            'tenant_id' => $tenantB->id,
            'reservation_id' => Reservation::query()->forTenant($tenantB->id)->where('reservation_code', 'B-SECRET')->value('id'),
            'amount' => 900000,
        ]);
    }

    public function test_search_status_filters_and_reservation_details_are_tenant_scoped(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $adminA = $this->userWithRole('tenant-admin', $tenantA, 'admin-a@example.test');
        $customerA = $this->userWithRole('customer', $tenantA, 'customer-a@example.test');
        $customerB = $this->userWithRole('customer', $tenantB, 'customer-b@example.test');
        $fieldA = $this->field($tenantA, 'Court A');
        $fieldB = $this->field($tenantB, 'Court B');
        $visible = $this->reservation($tenantA, $customerA, $fieldA, 'VISIBLE-BOOKING', 'confirmed');
        $this->reservation($tenantA, $customerA, $fieldA, 'PENDING-BOOKING', 'pending_confirmation');
        $otherTenant = $this->reservation($tenantB, $customerB, $fieldB, 'OTHER-BOOKING', 'confirmed');

        $this->actingAs($adminA)
            ->get(route('tenant.dashboard', ['q' => 'VISIBLE', 'status' => 'confirmed']))
            ->assertOk()
            ->assertSee('VISIBLE-BOOKING')
            ->assertDontSee('PENDING-BOOKING')
            ->assertDontSee('OTHER-BOOKING');

        $this->get(route('tenant.reservations.show', $visible))->assertOk()->assertSee('VISIBLE-BOOKING');
        $this->get(route('tenant.reservations.show', $otherTenant))->assertNotFound();
    }

    public function test_tenant_admin_can_update_only_their_tenant_profile(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $adminA = $this->userWithRole('tenant-admin', $tenantA, 'admin-a@example.test');

        $this->actingAs($adminA)
            ->put(route('tenant.profile.update'), [
                'tenant_id' => $tenantB->id,
                'status' => 'suspended',
                'name' => 'Arena A Diperbarui',
                'email' => 'arena-a@example.test',
                'phone' => '021123456',
                'address' => 'Jalan Olahraga A',
                'logo_url' => 'https://example.test/arena-a.png',
            ])
            ->assertRedirect(route('tenant.profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Arena A Diperbarui', $tenantA->fresh()->name);
        $this->assertSame('active', $tenantA->fresh()->status);
        $this->assertSame('Court b', $tenantB->fresh()->name);
        $this->assertSame('active', $tenantB->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenantA->id,
            'user_id' => $adminA->id,
            'action' => 'tenant.profile.updated',
        ]);
    }

    public function test_tenant_dashboard_routes_reject_other_roles_and_invalid_filters(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->userWithRole('customer', $tenant, 'customer@example.test');
        $superAdmin = $this->userWithRole('super-admin', null, 'super@example.test');

        $this->actingAs($customer)->get(route('tenant.dashboard'))->assertForbidden();
        $this->actingAs($superAdmin)->get(route('tenant.dashboard'))->assertForbidden();

        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');
        $this->actingAs($admin)
            ->get(route('tenant.dashboard', ['status' => 'unrecognized']))
            ->assertSessionHasErrors('status');

        $this->get(route('tenant.profile.edit'))->assertOk()->assertSee('Informasi tenant');
        $this->get(route('tenant.modules.show', ['module' => 'fields']))
            ->assertOk()
            ->assertSee('Manajemen Lapangan');
    }

    public function test_reservation_table_paginates_without_losing_filter_parameters(): void
    {
        $tenant = $this->tenant('court-a');
        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');
        $customer = $this->userWithRole('customer', $tenant, 'customer@example.test');
        $field = $this->field($tenant, 'Court A');

        for ($index = 1; $index <= 9; $index++) {
            $this->reservation($tenant, $customer, $field, 'BOOKING-'.$index, 'confirmed');
        }

        $this->actingAs($admin)
            ->get(route('tenant.dashboard', ['q' => 'BOOKING', 'status' => 'confirmed']))
            ->assertOk()
            ->assertSee('9 reservasi sesuai filter periode')
            ->assertSee('reservation_page=2')
            ->assertSee('q=BOOKING');
    }

    public function test_financial_report_aggregates_only_valid_paid_payments_for_its_tenant(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $adminA = $this->userWithRole('tenant-admin', $tenantA, 'admin-a@example.test');
        $customerA = $this->userWithRole('customer', $tenantA, 'customer-a@example.test');
        $customerB = $this->userWithRole('customer', $tenantB, 'customer-b@example.test');
        $fieldA = $this->field($tenantA, 'Court A');
        $fieldB = $this->field($tenantB, 'Court B');

        $paid = $this->reservation($tenantA, $customerA, $fieldA, 'A-PAID', 'confirmed');
        $legacyVerified = $this->reservation($tenantA, $customerA, $fieldA, 'A-LEGACY-VERIFIED', 'confirmed');
        $pending = $this->reservation($tenantA, $customerA, $fieldA, 'A-PENDING', 'pending_payment');
        $cancelled = $this->reservation($tenantA, $customerA, $fieldA, 'A-CANCELLED', 'cancelled_by_customer');
        $otherTenant = $this->reservation($tenantB, $customerB, $fieldB, 'B-SECRET', 'confirmed');

        Payment::query()->create([
            'tenant_id' => $tenantA->id,
            'reservation_id' => $paid->id,
            'customer_id' => $customerA->id,
            'payment_method' => 'bank_transfer',
            'status' => 'paid',
            'amount' => 140000,
            'amount_paid' => 140000,
            'paid_at' => now(),
            'transaction_code' => 'PAY-A-PAID',
        ]);
        Payment::query()->create([
            'tenant_id' => $tenantA->id,
            'reservation_id' => $legacyVerified->id,
            'customer_id' => $customerA->id,
            'payment_method' => 'bank_transfer',
            'status' => 'verified',
            'amount' => 20000,
            'verified_at' => now(),
            'transaction_code' => 'PAY-A-LEGACY',
        ]);
        $this->payment($tenantA, $pending, 'waiting_verification', 80000);
        Payment::query()->create([
            'tenant_id' => $tenantA->id,
            'reservation_id' => $cancelled->id,
            'customer_id' => $customerA->id,
            'payment_method' => 'bank_transfer',
            'status' => 'paid',
            'amount' => 90000,
            'amount_paid' => 90000,
            'paid_at' => now(),
            'transaction_code' => 'PAY-A-CANCELLED',
        ]);
        Payment::query()->create([
            'tenant_id' => $tenantB->id,
            'reservation_id' => $otherTenant->id,
            'customer_id' => $customerB->id,
            'payment_method' => 'bank_transfer',
            'status' => 'paid',
            'amount' => 999000,
            'amount_paid' => 999000,
            'paid_at' => now(),
            'transaction_code' => 'PAY-B-SECRET',
        ]);

        $response = $this->actingAs($adminA)
            ->get(route('tenant.reports.index', [
                'period' => 'day',
                'from' => '2026-12-18',
                'to' => '2026-12-18',
            ]))
            ->assertOk()
            ->assertSee('160.000')
            ->assertSee('2 transaksi berhasil')
            ->assertSee('PAY-A-PAID')
            ->assertSee('PAY-A-LEGACY')
            ->assertSee('A-PAID')
            ->assertSee('A-CANCELLED')
            ->assertDontSee('B-SECRET')
            ->assertDontSee('PAY-A-CANCELLED')
            ->assertDontSee('PAY-B-SECRET');

        preg_match('/<script type="application\/json" id="dashboard-chart-data">(.*?)<\/script>/s', $response->getContent(), $matches);
        $charts = json_decode($matches[1] ?? '', true, flags: JSON_THROW_ON_ERROR);
        $this->assertEquals([160000.0], $charts['revenue']['values']);

        $this->get(route('tenant.reports.index', [
            'period' => 'custom',
            'from' => '2026-12-18',
            'to' => '2026-12-18',
            'status' => 'cancelled',
            'field_id' => $fieldA->id,
        ]))
            ->assertOk()
            ->assertSee('A-CANCELLED')
            ->assertDontSee('B-SECRET');

        $this->get(route('tenant.reports.index', ['period' => 'custom']))
            ->assertSessionHasErrors(['from', 'to']);
        $this->get(route('tenant.reports.index', ['field_id' => $fieldB->id]))
            ->assertNotFound();
        $this->actingAs($customerA)
            ->get(route('tenant.reports.index'))
            ->assertForbidden();
    }

    private function tenant(string $slug): Tenant
    {
        return Tenant::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'status' => 'active',
        ]);
    }

    private function userWithRole(string $roleName, ?Tenant $tenant, string $email): User
    {
        $roleTenant = $roleName === 'tenant-admin' ? $tenant : null;
        $user = User::factory()->create([
            'tenant_id' => $roleTenant?->id,
            'name' => ucfirst(strstr($email, '@', true)),
            'email' => $email,
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user->roles()->attach($role->id, ['tenant_id' => $roleTenant?->id]);
        if ($roleName === 'customer' && $tenant) {
            $user->tenants()->attach($tenant->id);
        }

        return $user;
    }

    private function field(Tenant $tenant, string $name): Field
    {
        $sport = Sport::query()->firstOrCreate(
            ['slug' => 'futsal'],
            ['name' => 'Futsal']
        );
        $venue = Venue::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'address' => 'Jalan Olahraga',
            'status' => 'active',
        ]);

        return Field::query()->create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'sport_id' => $sport->id,
            'name' => $name,
            'status' => 'active',
        ]);
    }

    private function reservation(
        Tenant $tenant,
        User $customer,
        Field $field,
        string $code,
        string $status,
    ): Reservation {
        $start = CarbonImmutable::now(config('app.timezone'))->addHours(1);
        $reservation = Reservation::query()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'reservation_code' => $code,
            'status' => $status,
            'start_datetime' => $start,
            'end_datetime' => $start->addHour(),
            'total_amount' => 150000,
        ]);

        ReservationDetail::query()->create([
            'tenant_id' => $tenant->id,
            'reservation_id' => $reservation->id,
            'field_id' => $field->id,
            'start_datetime' => $start,
            'end_datetime' => $start->addHour(),
            'unit_price' => 150000,
            'subtotal' => 150000,
        ]);

        return $reservation;
    }

    private function payment(Tenant $tenant, Reservation $reservation, string $status, int $amount): void
    {
        Payment::query()->create([
            'tenant_id' => $tenant->id,
            'reservation_id' => $reservation->id,
            'payment_method' => 'bank_transfer',
            'status' => $status,
            'amount' => $amount,
            'amount_paid' => in_array($status, ['paid', 'verified'], true) ? $amount : null,
            'paid_at' => $status === 'paid' ? now() : null,
            'verified_at' => $status === 'verified' ? now() : null,
        ]);
    }
}
