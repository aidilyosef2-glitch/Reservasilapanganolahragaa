<?php

namespace Tests\Feature;

use App\Models\Field;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\Sport;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\TenantPasswordResetNotification;
use App\Support\CurrentTenant;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthenticationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_protected_dashboards_redirect_guests_to_login(): void
    {
        $this->get(route('super-admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('tenant.dashboard'))->assertRedirect(route('login'));
        $this->get(route('customer.dashboard'))->assertRedirect(route('login'));
    }

    public function test_super_admin_and_tenant_admin_can_login_to_their_own_dashboards(): void
    {
        $tenant = $this->tenant('court-one');
        $superAdmin = $this->userWithRole('super-admin', null, 'super@example.test');
        $this->assertTrue($superAdmin->hasPermission('tenant.manage_admins'));
        $tenantAdmin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');

        $this->post(route('login'), [
            'email' => $superAdmin->email,
            'password' => 'password',
        ])->assertRedirect(route('super-admin.dashboard'));

        auth()->logout();
        $this->post(route('login'), [
            'email' => $tenantAdmin->email,
            'password' => 'password',
            'tenant_slug' => $tenant->slug,
        ])->assertRedirect(route('tenant.dashboard'));

        auth()->logout();
        $this->post(route('login'), [
            'email' => $tenantAdmin->email,
            'password' => 'password',
            'tenant_slug' => 'another-tenant',
        ])->assertSessionHasErrors('email');
    }

    public function test_customer_registration_creates_a_global_account_and_only_customer_role(): void
    {
        Notification::fake();
        $tenant = $this->tenant('court-one');

        $response = $this->post(route('register'), [
            'name' => 'Customer One',
            'email' => 'same@example.test',
            'tenant_slug' => $tenant->slug,
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
            'role' => 'super-admin',
            'tenant_id' => null,
        ]);

        $response->assertRedirect(route('verification.notice'));
        $this->assertAuthenticated();
        $user = User::query()->where('email', 'same@example.test')->firstOrFail();
        $this->assertNull($user->tenant_id);
        $this->assertTrue($user->tenants()->whereKey($tenant->id)->exists());
        $this->assertTrue(Hash::check('a-strong-password', $user->password));
        $this->assertTrue($user->hasRole('customer'));
        $this->assertFalse($user->hasRole('super-admin'));
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_customer_can_login_with_or_without_tenant_and_role_boundaries_are_enforced(): void
    {
        $tenant = $this->tenant('court-one');
        $customer = $this->userWithRole('customer', $tenant, 'customer@example.test');
        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');
        $superAdmin = $this->userWithRole('super-admin', null, 'super@example.test');

        $this->post(route('login'), [
            'email' => $customer->email,
            'password' => 'password',
        ])->assertRedirect(route('customer.dashboard'));

        $this->get(route('super-admin.dashboard'))->assertForbidden();
        $this->get(route('tenant.dashboard'))->assertForbidden();

        auth()->logout();
        $this->post(route('login'), [
            'email' => $customer->email,
            'password' => 'password',
            'tenant_slug' => $tenant->slug,
        ])->assertRedirect(route('customer.dashboard'));
        $this->assertTrue($customer->fresh()->tenants()->whereKey($tenant->id)->exists());

        auth()->logout();
        $this->actingAs($admin)->get(route('super-admin.dashboard'))->assertForbidden();

        auth()->logout();
        $this->actingAs($superAdmin)->get(route('tenant.dashboard'))->assertForbidden();
    }

    public function test_tenant_admin_cannot_access_another_tenant_by_changing_route_id(): void
    {
        $tenant = $this->tenant('court-one');
        $otherTenant = $this->tenant('court-two');
        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');

        $this->actingAs($admin)
            ->get(route('tenant.tenants.show', $otherTenant))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('tenant.tenants.show', $tenant))
            ->assertOk();
    }

    public function test_super_admin_can_create_update_search_filter_and_suspend_tenants(): void
    {
        $superAdmin = $this->userWithRole('super-admin', null, 'super@example.test');
        $this->actingAs($superAdmin)->post(route('super-admin.tenants.store'), [
            'name' => 'Arena Utama',
            'slug' => 'arena-utama',
            'email' => 'venue@example.test',
            'phone' => '021123456',
            'address' => 'Jalan Olahraga 1',
            'logo_url' => 'https://example.test/arena.png',
        ])->assertRedirect();

        $tenant = Tenant::query()->where('slug', 'arena-utama')->firstOrFail();
        $this->put(route('super-admin.tenants.update', $tenant), [
            'name' => 'Arena Utama Baru',
            'slug' => 'arena-utama-baru',
            'email' => 'contact@example.test',
            'phone' => '021123457',
            'address' => 'Jalan Olahraga 2',
            'logo_url' => '',
        ])->assertRedirect(route('super-admin.tenants.show', $tenant));
        $this->assertSame('Arena Utama Baru', $tenant->fresh()->name);

        $this->patch(route('super-admin.tenants.status', $tenant), [
            'status' => 'suspended',
        ])->assertRedirect(route('super-admin.tenants.show', $tenant));
        $this->assertSame('suspended', $tenant->fresh()->status);

        $this->get(route('super-admin.dashboard', ['q' => 'Arena Utama Baru', 'status' => 'suspended']))
            ->assertOk()
            ->assertSee('arena-utama-baru');
        $this->get(route('super-admin.dashboard', ['q' => 'arena-utama-baru', 'status' => 'active']))
            ->assertOk()
            ->assertDontSee('Arena Utama Baru');
    }

    public function test_tenant_slug_is_normalized_before_uniqueness_validation(): void
    {
        $superAdmin = $this->userWithRole('super-admin', null, 'super@example.test');
        $existing = $this->tenant('arena-case');
        $updating = $this->tenant('arena-update');

        $this->actingAs($superAdmin)
            ->from(route('super-admin.dashboard'))
            ->post(route('super-admin.tenants.store'), [
                'name' => 'Duplicate Arena',
                'slug' => 'ARENA-CASE',
            ])
            ->assertRedirect(route('super-admin.dashboard'))
            ->assertSessionHasErrors('slug');

        $this->put(route('super-admin.tenants.update', $updating), [
            'name' => $updating->name,
            'slug' => 'ARENA-CASE',
        ])->assertSessionHasErrors('slug');

        $this->assertSame('arena-update', $updating->fresh()->slug);
        $this->assertDatabaseHas('tenants', ['id' => $existing->id, 'slug' => 'arena-case']);
    }

    public function test_super_admin_can_manage_multiple_admins_and_disabled_accounts_cannot_operate(): void
    {
        Notification::fake();
        $tenant = $this->tenant('court-one');
        $superAdmin = $this->userWithRole('super-admin', null, 'super@example.test');
        $this->assertTrue($superAdmin->hasPermission('tenant.manage_admins'));
        $this->actingAs($superAdmin)->post(route('super-admin.tenants.admins.store', $tenant), [
            'name' => 'Venue Admin',
            'email' => 'venue-admin@example.test',
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
        ])->assertRedirect(route('super-admin.tenants.show', $tenant));

        $admin = User::query()->where('email', 'venue-admin@example.test')->firstOrFail();
        $this->assertSame($tenant->id, $admin->tenant_id);
        $this->assertTrue($admin->hasRole('tenant-admin'));
        $this->assertFalse($admin->hasRole('super-admin'));
        Notification::assertSentTo($admin, VerifyEmail::class);

        $this->put(route('super-admin.tenants.admins.update', [$tenant, $admin]), [
            'name' => 'Updated Venue Admin',
            'email' => 'venue-admin@example.test',
        ])->assertRedirect(route('super-admin.tenants.show', $tenant));
        $this->assertSame('Updated Venue Admin', $admin->fresh()->name);

        $this->patch(route('super-admin.tenants.admins.status', [$tenant, $admin]), [
            'status' => 'inactive',
        ])->assertRedirect(route('super-admin.tenants.show', $tenant));
        $this->assertSame('inactive', $admin->fresh()->status);
        $this->actingAs($admin->fresh())->get(route('tenant.dashboard'))->assertForbidden();
    }

    public function test_inactive_tenant_blocks_tenant_admin_operations_without_deleting_data(): void
    {
        $tenant = $this->tenant('court-one');
        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');
        $superAdmin = $this->userWithRole('super-admin', null, 'super@example.test');

        $this->actingAs($superAdmin)->patch(route('super-admin.tenants.status', $tenant), [
            'status' => 'inactive',
        ])->assertRedirect();

        $this->actingAs($admin)->get(route('tenant.dashboard'))->assertNotFound();
        $this->assertDatabaseHas('tenants', ['id' => $tenant->id, 'status' => 'inactive']);
    }

    public function test_admin_cannot_manage_an_admin_assigned_to_another_tenant(): void
    {
        $tenant = $this->tenant('court-one');
        $otherTenant = $this->tenant('court-two');
        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');
        $this->assertTrue($admin->hasPermission('tenant.dashboard.view'));
        $otherAdmin = $this->userWithRole('tenant-admin', $otherTenant, 'other-admin@example.test');

        $this->actingAs($admin)->put(route('super-admin.tenants.admins.update', [$tenant, $otherAdmin]), [
            'name' => 'Compromised',
            'email' => $otherAdmin->email,
        ])->assertForbidden();
    }

    public function test_customer_memberships_are_multi_tenant_but_tenant_queries_and_policies_are_scoped(): void
    {
        $tenant = $this->tenant('court-one');
        $otherTenant = $this->tenant('court-two');
        $unrelatedTenant = $this->tenant('court-three');
        $customer = $this->userWithRole('customer', $tenant, 'customer@example.test');
        $otherCustomer = $this->userWithRole('customer', $tenant, 'other-customer@example.test');
        $customer->tenants()->syncWithoutDetaching([$otherTenant->id]);
        $sport = Sport::query()->create(['name' => 'Badminton', 'slug' => 'badminton']);
        $venueOne = $this->venue($tenant, 'venue-one');
        $venueTwo = $this->venue($otherTenant, 'venue-two');
        $unrelatedVenue = $this->venue($unrelatedTenant, 'venue-three');
        $fieldOne = $this->field($tenant, $venueOne, $sport, 'Field One');

        $this->assertSame(2, $customer->fresh()->tenants()->count());
        app(CurrentTenant::class)->set($tenant);
        $this->assertTrue(Gate::forUser($customer)->allows('view', $venueOne));
        $this->assertFalse(Gate::forUser($customer)->allows('view', $venueTwo));
        $this->assertFalse(Gate::forUser($customer)->allows('view', $unrelatedVenue));
        $this->assertFalse(Gate::forUser($customer)->allows('update', $venueOne));

        $reservation = Reservation::query()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'reservation_code' => 'CUSTOMER-OWN',
            'status' => 'confirmed',
            'start_datetime' => now()->addDay(),
            'end_datetime' => now()->addDay()->addHour(),
            'total_amount' => 100000,
        ]);
        $this->assertTrue(Gate::forUser($customer)->allows('view', $reservation));
        $this->assertFalse(Gate::forUser($otherCustomer)->allows('view', $reservation));

        app(CurrentTenant::class)->set($otherTenant);
        $this->assertTrue(Gate::forUser($customer)->allows('view', $venueTwo));
        $this->assertFalse(Gate::forUser($customer)->allows('view', $venueOne));

        app(CurrentTenant::class)->set($tenant);
        $this->actingAs($this->userWithRole('tenant-admin', $tenant, 'admin@example.test'));
        $this->assertSame([$fieldOne->id], Field::query()->pluck('id')->all());

        $otherVenueField = new Field([
            'tenant_id' => $tenant->id,
            'venue_id' => $venueTwo->id,
            'sport_id' => $sport->id,
            'name' => 'Cross-tenant field',
            'status' => 'active',
        ]);
        try {
            $otherVenueField->save();
            $this->fail('Composite foreign key should reject a field linked to another tenant venue.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('fields', ['name' => 'Cross-tenant field']);
        }
    }

    public function test_database_rejects_reservations_for_customers_without_tenant_membership(): void
    {
        $tenant = $this->tenant('court-one');
        $otherTenant = $this->tenant('court-two');
        $customer = $this->userWithRole('customer', $tenant, 'customer@example.test');

        try {
            Reservation::query()->create([
                'tenant_id' => $otherTenant->id,
                'customer_id' => $customer->id,
                'reservation_code' => 'CROSS-TENANT',
                'status' => 'pending_payment',
                'start_datetime' => now()->addDay(),
                'end_datetime' => now()->addDay()->addHour(),
                'total_amount' => 100000,
            ]);
            $this->fail('Composite foreign key should reject a customer without tenant membership.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('reservations', ['reservation_code' => 'CROSS-TENANT']);
        }
    }

    public function test_profile_is_self_scoped_and_role_input_is_ignored(): void
    {
        $tenant = $this->tenant('court-one');
        $otherTenant = $this->tenant('court-two');
        $customer = $this->userWithRole('customer', $tenant, 'customer@example.test');
        $otherCustomer = $this->userWithRole('customer', $tenant, 'other@example.test');
        $this->assertSame('active', $customer->status);

        $this->actingAs($customer)->get(route('profile.edit'))->assertOk();
        $this->get('/profile/'.$otherCustomer->id)->assertNotFound();

        $this->put(route('profile.update'), [
            'name' => 'Updated Customer',
            'email' => $customer->email,
            'role' => 'super-admin',
            'tenant_id' => $otherTenant->id,
        ])->assertRedirect();

        $this->assertTrue($customer->fresh()->hasRole('customer'));
        $this->assertFalse($customer->fresh()->hasRole('super-admin'));
        $this->assertNull($customer->fresh()->tenant_id);

        $admin = $this->userWithRole('tenant-admin', $tenant, 'admin@example.test');
        $this->actingAs($admin)->put(route('profile.update'), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'super-admin',
            'tenant_id' => $otherTenant->id,
        ])->assertRedirect();
        $this->assertSame($tenant->id, $admin->fresh()->tenant_id);
        $this->assertTrue($admin->fresh()->hasRole('tenant-admin'));
        $this->assertFalse($admin->fresh()->hasRole('super-admin'));
    }

    public function test_profile_email_uniqueness_is_case_insensitive(): void
    {
        $firstCustomer = $this->userWithRole('customer', null, 'first@example.test');
        $secondCustomer = $this->userWithRole('customer', null, 'second@example.test');

        $this->actingAs($secondCustomer)->put(route('profile.update'), [
            'name' => $secondCustomer->name,
            'email' => strtoupper($firstCustomer->email),
        ])->assertSessionHasErrors('email');
    }

    public function test_password_reset_tokens_are_scoped_to_the_requested_tenant(): void
    {
        Notification::fake();
        $firstTenant = $this->tenant('court-one');
        $secondTenant = $this->tenant('court-two');
        $customer = $this->userWithRole('customer', $firstTenant, 'shared@example.test');
        $customer->tenants()->syncWithoutDetaching([$secondTenant->id]);

        $this->post(route('password.email'), [
            'email' => $customer->email,
            'tenant_slug' => $firstTenant->slug,
        ])->assertSessionHas('status');

        Notification::assertSentTo($customer, TenantPasswordResetNotification::class);

        $token = 'token-for-first-tenant';
        \DB::table('tenant_password_reset_tokens')
            ->where('tenant_id', $firstTenant->id)
            ->where('email', $customer->email)
            ->update([
                'token' => Hash::make($token),
                'expires_at' => now()->addMinutes(30),
                'updated_at' => now(),
            ]);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $customer->email,
            'tenant_slug' => $secondTenant->slug,
            'password' => 'another-strong-password',
            'password_confirmation' => 'another-strong-password',
        ])->assertSessionHasErrors('email');

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $customer->email,
            'tenant_slug' => $firstTenant->slug,
            'password' => 'a-new-strong-password',
            'password_confirmation' => 'a-new-strong-password',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('a-new-strong-password', $customer->fresh()->password));
    }

    public function test_signed_email_verification_marks_the_authenticated_user_verified(): void
    {
        $customer = $this->userWithRole('customer', null, 'unverified@example.test');
        $customer->forceFill(['email_verified_at' => null])->save();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(10), [
            'id' => $customer->id,
            'hash' => sha1($customer->email),
        ]);

        $this->actingAs($customer)->get($url)->assertRedirect(route('customer.dashboard'));
        $this->assertNotNull($customer->fresh()->email_verified_at);
    }

    public function test_logout_invalidates_the_authenticated_session(): void
    {
        $customer = $this->userWithRole('customer', null, 'customer@example.test');

        $this->actingAs($customer)->post(route('logout'))->assertRedirect(route('login'));
        $this->get(route('customer.dashboard'))->assertRedirect(route('login'));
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

    private function venue(Tenant $tenant, string $slug): Venue
    {
        return Venue::query()->create([
            'tenant_id' => $tenant->id,
            'name' => ucfirst($slug),
            'slug' => $slug,
            'address' => 'Jalan Olahraga',
            'status' => 'active',
        ]);
    }

    private function field(Tenant $tenant, Venue $venue, Sport $sport, string $name): Field
    {
        return Field::query()->create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'sport_id' => $sport->id,
            'name' => $name,
            'status' => 'active',
        ]);
    }
}
