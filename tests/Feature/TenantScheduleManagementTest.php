<?php

namespace Tests\Feature;

use App\Models\Field;
use App\Models\OperatingHour;
use App\Models\Reservation;
use App\Models\ReservationDetail;
use App\Models\Role;
use App\Models\ScheduleBlock;
use App\Models\Sport;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use App\Services\TenantFieldScheduleService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TenantScheduleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_save_multiple_daily_intervals_and_closed_days(): void
    {
        $tenant = $this->tenant('court-a');
        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $days = $this->week([
            0 => ['is_closed' => '1'],
            1 => ['intervals' => [
                ['open_time' => '08:00', 'close_time' => '12:00'],
                ['open_time' => '13:00', 'close_time' => '22:00'],
            ]],
        ]);

        $this->actingAs($admin)
            ->get(route('tenant.schedule.index', ['field_id' => $field->id, 'date' => '2026-12-21']))
            ->assertOk()
            ->assertSee('Jam operasional mingguan')
            ->assertSee('Penutupan');

        $this->put(route('tenant.schedule.hours.update', $field), [
            'days' => $days,
            'date' => '2026-12-21',
        ])->assertRedirect(route('tenant.schedule.index', ['field_id' => $field->id, 'date' => '2026-12-21']))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, OperatingHour::query()
            ->forTenant((int) $tenant->id)
            ->where('field_id', $field->id)
            ->where('day_of_week', 1)
            ->count());
        $this->assertDatabaseHas('operating_hours', [
            'tenant_id' => $tenant->id,
            'field_id' => $field->id,
            'day_of_week' => 0,
            'is_closed' => true,
        ]);

        $this->get(route('tenant.fields.availability', [
            'field' => $field->id,
            'starts_at' => '2026-12-21T09:00',
            'ends_at' => '2026-12-21T10:00',
        ]))->assertOk()->assertJsonPath('available', true);

        $this->get(route('tenant.fields.availability', [
            'field' => $field->id,
            'starts_at' => '2026-12-21T12:15',
            'ends_at' => '2026-12-21T12:45',
        ]))->assertOk()->assertJsonPath('available', false);

        $this->get(route('tenant.fields.availability', [
            'field' => $field->id,
            'starts_at' => '2026-12-20T09:00',
            'ends_at' => '2026-12-20T10:00',
        ]))->assertOk()->assertJsonPath('available', false);

        $overlappingDays = $days;
        $overlappingDays[1]['intervals'] = [
            ['open_time' => '08:00', 'close_time' => '13:00'],
            ['open_time' => '12:00', 'close_time' => '22:00'],
        ];
        $this->put(route('tenant.schedule.hours.update', $field), [
            'days' => $overlappingDays,
            'date' => '2026-12-21',
        ])->assertSessionHasErrors('days.1.intervals.1.open_time');

        $this->put(route('tenant.schedule.hours.update', $field), [
            'days' => $days,
            'date' => 'not-a-date',
        ])->assertSessionHasErrors('date');
    }

    public function test_closures_and_multi_field_maintenance_change_availability_and_can_be_edited_or_deleted(): void
    {
        $tenant = $this->tenant('court-a');
        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');
        $firstField = $this->field($tenant, 'Lapangan A');
        $secondField = $this->field($tenant, 'Lapangan B');
        $thirdField = $this->field($tenant, 'Lapangan C');
        $this->openEveryDay($tenant, [$firstField, $secondField, $thirdField]);
        $availability = app(TenantFieldScheduleService::class);
        $startsAt = CarbonImmutable::parse('2026-12-23 09:00', config('app.timezone'));
        $endsAt = CarbonImmutable::parse('2026-12-23 10:00', config('app.timezone'));

        $this->actingAs($admin)->post(route('tenant.schedule.blocks.store'), [
            'type' => 'closure',
            'reason' => 'Libur nasional',
            'start_date' => '2026-12-23',
            'end_date' => '2026-12-23',
            'apply_to_all_fields' => '1',
            'selected_field_id' => $firstField->id,
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $closure = ScheduleBlock::query()
            ->forTenant((int) $tenant->id)
            ->where('reason', 'Libur nasional')
            ->firstOrFail();
        $this->assertCount(0, $closure->fields);
        $this->assertFalse($availability->isAvailable((int) $tenant->id, (int) $firstField->id, $startsAt, $endsAt));
        $this->assertFalse($availability->isAvailable((int) $tenant->id, (int) $thirdField->id, $startsAt, $endsAt));

        $this->put(route('tenant.schedule.blocks.update', $closure), [
            'type' => 'closure',
            'reason' => 'Lapangan A ditutup',
            'start_date' => '2026-12-23',
            'end_date' => '2026-12-23',
            'field_ids' => [$firstField->id],
            'selected_field_id' => $firstField->id,
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('schedule_block_fields', [
            'tenant_id' => $tenant->id,
            'schedule_block_id' => $closure->id,
            'field_id' => $firstField->id,
        ]);
        $this->assertFalse($availability->isAvailable((int) $tenant->id, (int) $firstField->id, $startsAt, $endsAt));
        $this->assertTrue($availability->isAvailable((int) $tenant->id, (int) $secondField->id, $startsAt, $endsAt));

        $this->delete(route('tenant.schedule.blocks.destroy', $closure), [
            'selected_field_id' => $firstField->id,
            'date' => '2026-12-23',
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('schedule_blocks', ['id' => $closure->id]);
        $this->assertTrue($availability->isAvailable((int) $tenant->id, (int) $firstField->id, $startsAt, $endsAt));

        $maintenanceStart = CarbonImmutable::parse('2026-12-24 10:00', config('app.timezone'));
        $maintenanceEnd = CarbonImmutable::parse('2026-12-24 12:00', config('app.timezone'));
        $this->post(route('tenant.schedule.blocks.store'), [
            'type' => 'maintenance',
            'reason' => 'Perawatan lantai',
            'start_date' => '2026-12-24',
            'end_date' => '2026-12-24',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'field_ids' => [$firstField->id, $secondField->id],
            'selected_field_id' => $firstField->id,
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $maintenance = ScheduleBlock::query()
            ->forTenant((int) $tenant->id)
            ->where('reason', 'Perawatan lantai')
            ->firstOrFail();
        $this->assertCount(2, $maintenance->fields);
        $this->assertFalse($availability->isAvailable((int) $tenant->id, (int) $firstField->id, $maintenanceStart, $maintenanceEnd));
        $this->assertFalse($availability->isAvailable((int) $tenant->id, (int) $secondField->id, $maintenanceStart, $maintenanceEnd));
        $this->assertTrue($availability->isAvailable((int) $tenant->id, (int) $thirdField->id, $maintenanceStart, $maintenanceEnd));
    }

    public function test_admin_cannot_manage_another_tenants_schedule_or_block_a_foreign_field(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $adminA = $this->userWithRole('tenant-admin', $tenantA, 'admin-a@example.test');
        $fieldB = $this->field($tenantB, 'Lapangan B');

        $this->actingAs($adminA)
            ->get(route('tenant.schedule.index', ['field_id' => $fieldB->id]))
            ->assertNotFound();

        $this->put(route('tenant.schedule.hours.update', $fieldB), [
            'days' => $this->week(),
        ])->assertNotFound();

        $this->post(route('tenant.schedule.blocks.store'), [
            'type' => 'maintenance',
            'reason' => 'Maintenance asing',
            'start_date' => '2026-12-23',
            'end_date' => '2026-12-23',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'field_ids' => [$fieldB->id],
        ])->assertSessionHasErrors('field_ids');

        $this->assertDatabaseMissing('schedule_blocks', ['reason' => 'Maintenance asing']);
    }

    public function test_active_reservations_cannot_be_silently_blocked_and_customers_cannot_manage_schedules(): void
    {
        $tenant = $this->tenant('court-a');
        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');
        $customer = $this->userWithRole('customer', $tenant, 'customer@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $this->openEveryDay($tenant, [$field]);
        $startsAt = CarbonImmutable::parse('2026-12-24 10:00', config('app.timezone'));
        $endsAt = CarbonImmutable::parse('2026-12-24 11:00', config('app.timezone'));
        $reservation = Reservation::query()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'reservation_code' => 'SCHEDULE-CONFLICT',
            'status' => 'confirmed',
            'start_datetime' => $startsAt,
            'end_datetime' => $endsAt,
            'total_amount' => 100000,
        ]);
        ReservationDetail::query()->create([
            'tenant_id' => $tenant->id,
            'reservation_id' => $reservation->id,
            'field_id' => $field->id,
            'start_datetime' => $startsAt,
            'end_datetime' => $endsAt,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);

        $this->actingAs($admin)
            ->get(route('tenant.fields.availability', [
                'field' => $field->id,
                'starts_at' => '2026-12-24T10:30',
                'ends_at' => '2026-12-24T11:00',
            ]))
            ->assertOk()
            ->assertJsonPath('available', false);

        $this->actingAs($admin)
            ->post(route('tenant.schedule.blocks.store'), [
                'type' => 'maintenance',
                'reason' => 'Bentrok dengan reservasi',
                'start_date' => '2026-12-24',
                'end_date' => '2026-12-24',
                'start_time' => '10:30',
                'end_time' => '12:00',
                'field_ids' => [$field->id],
            ])
            ->assertSessionHasErrors('starts_at');

        $this->assertDatabaseMissing('schedule_blocks', ['reason' => 'Bentrok dengan reservasi']);
        $this->actingAs($customer)
            ->get(route('tenant.schedule.index'))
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

    private function userWithRole(string $roleName, Tenant $tenant, string $email): User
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
        if ($roleName === 'customer') {
            $user->tenants()->attach($tenant->id);
        }

        return $user;
    }

    private function field(Tenant $tenant, string $name): Field
    {
        $venue = Venue::query()->withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => $tenant->slug],
            [
                'name' => $tenant->name,
                'address' => 'Jalan Olahraga',
                'status' => 'active',
            ],
        );
        $sport = Sport::query()->firstOrCreate(
            ['slug' => 'futsal'],
            ['name' => 'Futsal'],
        );

        return Field::query()->create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'sport_id' => $sport->id,
            'name' => $name,
            'status' => 'available',
        ]);
    }

    private function week(array $overrides = []): array
    {
        $days = [];
        for ($day = 0; $day <= 6; $day++) {
            $days[$day] = $overrides[$day] ?? [
                'intervals' => [
                    ['open_time' => '08:00', 'close_time' => '22:00'],
                ],
            ];
        }

        return $days;
    }

    private function openEveryDay(Tenant $tenant, array $fields): void
    {
        foreach ($fields as $field) {
            for ($day = 0; $day <= 6; $day++) {
                OperatingHour::query()->create([
                    'tenant_id' => $tenant->id,
                    'field_id' => $field->id,
                    'day_of_week' => $day,
                    'open_time' => '08:00:00',
                    'close_time' => '22:00:00',
                    'is_closed' => false,
                ]);
            }
        }
    }
}
