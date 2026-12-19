<?php

namespace Tests\Feature;

use App\Models\Field;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\Sport;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SuperAdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_dashboard_is_restricted_to_active_super_admins(): void
    {
        $tenant = $this->tenant('court-one');
        $tenantAdmin = $this->userWithRole('tenant-admin', $tenant, 'tenant-admin@example.test');
        $customer = $this->userWithRole('customer', $tenant, 'customer@example.test');
        $superAdmin = $this->userWithRole('super-admin', null, 'super-admin@example.test');

        $this->get(route('super-admin.dashboard'))->assertRedirect(route('login'));
        $this->actingAs($tenantAdmin)->get(route('super-admin.dashboard'))->assertForbidden();
        $this->actingAs($customer)->get(route('super-admin.dashboard'))->assertForbidden();
        $this->actingAs($superAdmin)->get(route('super-admin.dashboard'))->assertOk();
    }

    public function test_statistics_and_chart_series_use_database_data_and_valid_verified_revenue(): void
    {
        $superAdmin = $this->userWithRole('super-admin', null, 'super-admin@example.test');
        $activeTenant = $this->tenant('court-one', 'active', '2026-01-05 10:00:00');
        $inactiveTenant = $this->tenant('court-two', 'inactive', '2026-02-05 10:00:00');
        $customer = $this->userWithRole('customer', $activeTenant, 'customer@example.test');

        $sport = Sport::query()->create(['name' => 'Badminton', 'slug' => 'badminton']);
        $venue = Venue::query()->create([
            'tenant_id' => $activeTenant->id,
            'name' => 'Arena Utama',
            'slug' => 'arena-utama',
            'address' => 'Jalan Olahraga',
            'status' => 'active',
        ]);
        Field::query()->create([
            'tenant_id' => $activeTenant->id,
            'venue_id' => $venue->id,
            'sport_id' => $sport->id,
            'name' => 'Lapangan A',
            'status' => 'active',
        ]);

        $completed = $this->reservation($activeTenant, $customer, 'DONE-JAN', 'completed', '2026-01-15 09:00:00');
        $pending = $this->reservation($activeTenant, $customer, 'PENDING-FEB', 'pending_confirmation', '2026-02-05 09:00:00');
        $cancelled = $this->reservation($activeTenant, $customer, 'CANCELLED-FEB', 'cancelled', '2026-02-10 09:00:00');

        $this->payment($activeTenant, $completed, 'paid', 250000, '2026-01-16 12:00:00');
        $this->payment($activeTenant, $pending, 'pending', 50000, null);
        $this->payment($activeTenant, $cancelled, 'verified', 90000, '2026-02-11 12:00:00');

        $response = $this->actingAs($superAdmin)->get(route('super-admin.dashboard', [
            'from' => '2026-01-01',
            'to' => '2026-02-28',
        ]))->assertOk()
            ->assertSee('250.000')
            ->assertSee('Pembayaran Terverifikasi')
            ->assertSee('Menunggu Konfirmasi')
            ->assertSee('reservations-chart')
            ->assertSee('tenant-growth-chart');

        preg_match('/<script type="application\/json" id="dashboard-chart-data">(.*?)<\/script>/s', $response->getContent(), $matches);
        $charts = json_decode($matches[1] ?? '', true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['Jan 2026', 'Feb 2026'], $charts['reservations']['labels']);
        $this->assertEquals([1.0, 2.0], $charts['reservations']['values']);
        $this->assertEquals([250000.0, 0], $charts['revenue']['values']);
        $this->assertEquals([1.0, 1.0], $charts['tenant_growth']['values']);
        $this->assertSame([1, 1, 1], $charts['reservation_status']['values']);

        $this->assertDatabaseHas('payments', [
            'tenant_id' => $activeTenant->id,
            'reservation_id' => $cancelled->id,
            'amount' => 90000,
        ]);
        $this->assertDatabaseHas('tenants', ['id' => $inactiveTenant->id, 'status' => 'inactive']);
    }

    public function test_tenant_search_status_filter_and_activity_pagination_work(): void
    {
        $superAdmin = $this->userWithRole('super-admin', null, 'super-admin@example.test');
        $this->tenant('active-arena', 'active');
        $inactiveTenant = $this->tenant('inactive-arena', 'inactive');

        $this->actingAs($superAdmin)
            ->get(route('super-admin.dashboard', ['q' => 'inactive-arena', 'status' => 'inactive']))
            ->assertOk()
            ->assertSee($inactiveTenant->name)
            ->assertDontSee('Active Arena');

        for ($number = 1; $number <= 17; $number++) {
            $timestamp = now()->subMinutes($number);
            DB::table('audit_logs')->insert([
                'tenant_id' => $inactiveTenant->id,
                'user_id' => $superAdmin->id,
                'action' => 'dashboard.test.'.$number,
                'entity_type' => 'tenant',
                'entity_id' => $inactiveTenant->id,
                'ip_address' => '127.0.0.1',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        $this->get(route('super-admin.activity', [
            'from' => now()->subDay()->format('Y-m-d'),
            'to' => now()->format('Y-m-d'),
            'activity_page' => 2,
        ]))
            ->assertOk()
            ->assertSee('dashboard test 16')
            ->assertSee('dashboard test 17')
            ->assertDontSee('dashboard test 15');
    }

    public function test_date_filter_validation_and_module_placeholders_are_clear(): void
    {
        $superAdmin = $this->userWithRole('super-admin', null, 'super-admin@example.test');

        $this->actingAs($superAdmin)
            ->from(route('super-admin.dashboard'))
            ->get(route('super-admin.dashboard', ['from' => '2026-02-01', 'to' => '2026-01-01']))
            ->assertRedirect(route('super-admin.dashboard'))
            ->assertSessionHasErrors('from');

        $this->get(route('super-admin.modules.show', ['module' => 'fields']))
            ->assertOk()
            ->assertSee('Modul ini belum dikembangkan')
            ->assertSee('Data Lapangan');
    }

    private function tenant(string $slug, string $status = 'active', ?string $createdAt = null): Tenant
    {
        $tenant = Tenant::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'status' => $status,
        ]);

        if ($createdAt) {
            DB::table('tenants')->where('id', $tenant->id)->update([
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
            $tenant->refresh();
        }

        return $tenant;
    }

    private function userWithRole(string $roleName, ?Tenant $tenant, string $email): User
    {
        $roleTenant = $roleName === 'tenant-admin' ? $tenant : null;
        $user = User::factory()->create([
            'tenant_id' => $roleTenant?->id,
            'email' => $email,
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

    private function reservation(Tenant $tenant, User $customer, string $code, string $status, string $start): Reservation
    {
        $startAt = Carbon::parse($start);

        return Reservation::query()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'reservation_code' => $code,
            'status' => $status,
            'start_datetime' => $startAt,
            'end_datetime' => $startAt->copy()->addHour(),
            'total_amount' => 100000,
        ]);
    }

    private function payment(Tenant $tenant, Reservation $reservation, string $status, int $amount, ?string $verifiedAt): Payment
    {
        return Payment::query()->create([
            'tenant_id' => $tenant->id,
            'reservation_id' => $reservation->id,
            'payment_method' => 'bank_transfer',
            'status' => $status,
            'amount' => $amount,
            'amount_paid' => in_array($status, ['paid', 'verified'], true) ? $amount : null,
            'paid_at' => $status === 'paid' ? $verifiedAt : null,
            'verified_at' => $status === 'verified' ? $verifiedAt : null,
        ]);
    }
}
