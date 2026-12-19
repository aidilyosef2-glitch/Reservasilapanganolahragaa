<?php

namespace Tests\Feature;

use App\Models\Facility;
use App\Models\Field;
use App\Models\Reservation;
use App\Models\ReservationDetail;
use App\Models\Role;
use App\Models\Sport;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use App\Support\CurrentTenant;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantFieldManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_tenant_admin_can_create_field_with_prices_facilities_and_validated_photos(): void
    {
        Storage::fake('public');
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $admin = $this->userWithRole('tenant-admin', $tenantA, 'admin-a@example.test');
        $sport = $this->globalSport();
        $facility = Facility::query()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Parkir',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('tenant.fields.create'))
            ->assertOk()
            ->assertSee('Harga sewa')
            ->assertSee('Foto lapangan');

        $response = $this->actingAs($admin)->post(route('tenant.fields.store'), [
            'tenant_id' => $tenantB->id,
            'sport_id' => $sport->id,
            'name' => 'Lapangan A1',
            'surface_type' => 'Rumput sintetis',
            'capacity' => 14,
            'dimensions' => '25 x 15 meter',
            'description' => 'Lapangan indoor',
            'status' => 'available',
            'facility_ids' => [$facility->id],
            'price_rules' => [[
                'pricing_type' => 'weekday',
                'day_of_week' => 1,
                'start_time' => '08:00',
                'end_time' => '21:00',
                'price' => '175000.00',
                'is_active' => '1',
            ]],
            'photos' => [UploadedFile::fake()->createWithContent(
                'court.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l0cAAAAASUVORK5CYII=', true),
            )],
        ]);

        $response->assertSessionHasNoErrors();
        $field = Field::query()->where('name', 'Lapangan A1')->firstOrFail();
        $response->assertRedirect(route('tenant.fields.show', $field));
        $this->assertSame((int) $tenantA->id, (int) $field->tenant_id);
        $this->assertSame('Rumput sintetis', $field->surface_type);
        $this->assertSame(14, $field->capacity);
        $this->assertTrue($field->facilities->contains($facility));
        $this->assertSame('175000.00', $field->prices()->firstOrFail()->price);
        $this->assertCount(1, $field->photos);
        Storage::disk('public')->assertExists($field->photos->first()->path);
        $this->assertDatabaseHas('venues', ['tenant_id' => $tenantA->id]);
        $this->get(route('tenant.fields.show', $field))
            ->assertOk()
            ->assertSee('Lapangan A1')
            ->assertSee('Foto lapangan');
    }

    public function test_admin_cannot_read_or_change_a_field_owned_by_another_tenant(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $adminA = $this->userWithRole('tenant-admin', $tenantA, 'admin-a@example.test');
        $fieldB = $this->field($tenantB, 'Lapangan Rahasia');

        $this->actingAs($adminA)
            ->get(route('tenant.fields.show', $fieldB))
            ->assertNotFound();

        $this->put(route('tenant.fields.update', $fieldB), [
            'tenant_id' => $tenantA->id,
            'name' => 'Lapangan Diambil Alih',
        ])->assertNotFound();

        $this->assertSame('Lapangan Rahasia', $fieldB->fresh()->name);
        $this->assertSame((int) $tenantB->id, (int) $fieldB->fresh()->tenant_id);
    }

    public function test_field_photo_upload_rejects_non_image_content(): void
    {
        Storage::fake('public');
        $tenant = $this->tenant('court-a');
        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');
        $sport = $this->globalSport();

        $this->actingAs($admin)
            ->post(route('tenant.fields.store'), [
                'sport_id' => $sport->id,
                'name' => 'Lapangan Tanpa Foto Valid',
                'status' => 'available',
                'price_rules' => [[
                    'pricing_type' => 'hourly',
                    'start_time' => '00:00',
                    'end_time' => '23:59',
                    'price' => '100000',
                ]],
                'photos' => [
                    UploadedFile::fake()
                        ->createWithContent('malicious.jpg', 'not an image')
                        ->mimeType('text/plain'),
                ],
            ])
            ->assertSessionHasErrors('photos.0');

        $this->assertDatabaseMissing('fields', ['name' => 'Lapangan Tanpa Foto Valid']);
        $this->assertSame([], Storage::disk('public')->allFiles("tenant-fields/{$tenant->id}"));
    }

    public function test_customer_cannot_open_tenant_field_management(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->userWithRole('customer', $tenant, 'customer@example.test');

        $this->actingAs($customer)
            ->get(route('tenant.fields.index'))
            ->assertForbidden();
    }

    public function test_categories_and_facilities_are_created_for_the_authenticated_tenant_only(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $adminA = $this->userWithRole('tenant-admin', $tenantA, 'admin-a@example.test');
        $this->actingAs($adminA)
            ->post(route('tenant.sports.store'), [
                'tenant_id' => $tenantB->id,
                'name' => 'Pickleball',
            ])
            ->assertRedirect(route('tenant.sports.index'))
            ->assertSessionHasNoErrors();

        $sport = Sport::query()->where('name', 'Pickleball')->firstOrFail();
        $this->assertSame((int) $tenantA->id, (int) $sport->tenant_id);

        $this->post(route('tenant.facilities.store'), [
            'tenant_id' => $tenantB->id,
            'name' => 'Ruang Ganti',
            'description' => 'Fasilitas tenant A',
        ])->assertRedirect(route('tenant.facilities.index'))
            ->assertSessionHasNoErrors();

        $facility = Facility::query()->where('name', 'Ruang Ganti')->firstOrFail();
        $this->assertSame((int) $tenantA->id, (int) $facility->tenant_id);

        $facilityB = Facility::query()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'Fasilitas Tenant B',
            'is_active' => true,
        ]);
        $this->put(route('tenant.facilities.update', $facilityB), [
            'name' => 'Diubah Tenant A',
        ])->assertNotFound();
        $this->assertSame('Fasilitas Tenant B', $facilityB->fresh()->name);
    }

    public function test_maintenance_and_archived_fields_cannot_be_booked_and_archive_keeps_history(): void
    {
        $tenant = $this->tenant('court-a');
        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin-a@example.test');
        $customer = $this->userWithRole('customer', $tenant, 'customer@example.test');
        $field = $this->field($tenant, 'Lapangan A1');
        app(CurrentTenant::class)->set($tenant);

        $this->assertTrue(Gate::forUser($customer)->allows('book', $field));
        $field->update(['status' => 'maintenance']);
        $this->assertFalse(Gate::forUser($customer)->allows('book', $field->fresh()));
        $field->update(['status' => 'available']);

        $reservation = Reservation::query()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'reservation_code' => 'HISTORIC-001',
            'status' => 'confirmed',
            'start_datetime' => now()->addDay(),
            'end_datetime' => now()->addDay()->addHour(),
            'total_amount' => 175000,
        ]);
        $detail = ReservationDetail::query()->create([
            'tenant_id' => $tenant->id,
            'reservation_id' => $reservation->id,
            'field_id' => $field->id,
            'start_datetime' => now()->addDay(),
            'end_datetime' => now()->addDay()->addHour(),
            'unit_price' => 175000,
            'subtotal' => 175000,
        ]);

        $this->actingAs($admin)
            ->delete(route('tenant.fields.destroy', $field))
            ->assertRedirect(route('tenant.fields.index'));

        $this->assertSoftDeleted('fields', ['id' => $field->id]);
        $this->assertSame($field->id, $detail->fresh()->field->id);
        $this->assertTrue($detail->fresh()->field->trashed());
        $this->assertFalse(Gate::forUser($customer)->allows('book', $detail->fresh()->field));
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

    private function globalSport(): Sport
    {
        return Sport::query()->firstOrCreate(
            ['slug' => 'futsal'],
            ['name' => 'Futsal'],
        );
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

        return Field::query()->create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'sport_id' => $this->globalSport()->id,
            'name' => $name,
            'status' => 'available',
        ]);
    }
}
