<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Field;
use App\Models\FieldPrice;
use App\Models\OperatingHour;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\Sport;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReservationPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2027-01-01 07:00:00', config('app.timezone')));
        Storage::fake('local');
    }

    public function test_booking_creates_an_unpaid_invoice_with_only_active_tenant_methods(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $admin = $this->tenantAdmin($tenant, 'admin@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $reservation = $this->book($customer, $field);
        $active = $this->bankMethod($tenant, 'Transfer BCA');
        $inactive = $this->bankMethod($tenant, 'Transfer Lama', false);

        $this->actingAs($customer)
            ->get(route('customer.payments.invoice', $reservation))
            ->assertOk()
            ->assertSee($reservation->reservation_code)
            ->assertSee($active->display_name)
            ->assertSee('123456789')
            ->assertDontSee($inactive->display_name)
            ->assertSee('20.000');

        $this->assertSame('unpaid', $this->paymentFor($reservation)->status);
    }

    public function test_uploading_valid_proof_waits_for_verification_and_ignores_client_amount(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $admin = $this->tenantAdmin($tenant, 'admin@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $reservation = $this->book($customer, $field);
        $method = $this->bankMethod($tenant);

        $this->actingAs($customer)
            ->post(route('customer.payments.submit', $reservation), [
                'payment_method_id' => $method->id,
                'reference' => 'REF-2027-01',
                'amount' => 1,
                'proof' => $this->png('transfer.png'),
            ])
            ->assertRedirect(route('customer.payments.invoice', $reservation))
            ->assertSessionHas('status', 'Bukti pembayaran berhasil dikirim dan sedang menunggu verifikasi.');

        $payment = $this->paymentFor($reservation);
        $this->assertSame('waiting_verification', $payment->status);
        $this->assertSame('20000.00', $payment->amount);
        $this->assertNull($payment->amount_paid);
        $this->assertNull($payment->paid_at);
        $this->assertSame('pending_confirmation', $reservation->fresh()->status);
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
            'action' => 'payment.proof.submitted',
            'entity_id' => $payment->id,
        ]);
        $this->assertSame(1, $admin->notifications()
            ->where('data->kind', 'payment_submitted')
            ->where('data->payment_id', $payment->id)
            ->count());
    }

    public function test_invalid_or_oversized_proof_is_rejected_without_changing_transaction(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $reservation = $this->book($customer, $this->field($tenant, 'Lapangan A'));
        $method = $this->bankMethod($tenant);

        $this->actingAs($customer)
            ->post(route('customer.payments.submit', $reservation), [
                'payment_method_id' => $method->id,
                'proof' => UploadedFile::fake()->createWithContent('spoofed.txt', 'not a payment image or PDF'),
            ])
            ->assertSessionHasErrors('proof');

        $this->post(route('customer.payments.submit', $reservation), [
            'payment_method_id' => $method->id,
            'proof' => UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf'),
        ])->assertSessionHasErrors('proof');

        $payment = $this->paymentFor($reservation);
        $this->assertSame('unpaid', $payment->status);
        $this->assertNull($payment->proof_path);
    }

    public function test_customer_can_replace_unverified_proof_on_the_same_transaction(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $reservation = $this->book($customer, $this->field($tenant, 'Lapangan A'));
        $method = $this->bankMethod($tenant);

        $this->actingAs($customer)->post(route('customer.payments.submit', $reservation), [
            'payment_method_id' => $method->id,
            'proof' => $this->png('first.png'),
        ])->assertRedirect();
        $payment = $this->paymentFor($reservation);
        $oldPath = $payment->proof_path;

        $this->post(route('customer.payments.submit', $reservation), [
            'payment_method_id' => $method->id,
            'proof' => $this->png('replacement.png'),
        ])->assertRedirect();

        $payment->refresh();
        $this->assertSame('waiting_verification', $payment->status);
        $this->assertNotSame($oldPath, $payment->proof_path);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->assertSame(1, Payment::query()->withoutGlobalScopes()->where('reservation_id', $reservation->id)->count());
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
            'action' => 'payment.proof.replaced',
            'entity_id' => $payment->id,
        ]);
    }

    public function test_customer_and_tenant_cannot_view_another_users_transaction_or_proof(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $customerA = $this->customer('customer-a@example.test');
        $customerB = $this->customer('customer-b@example.test');
        $reservationA = $this->book($customerA, $this->field($tenantA, 'Lapangan A'));
        $reservationB = $this->book($customerB, $this->field($tenantB, 'Lapangan B'));
        $methodA = $this->bankMethod($tenantA);

        $this->actingAs($customerA)->post(route('customer.payments.submit', $reservationA), [
            'payment_method_id' => $methodA->id,
            'proof' => $this->png('proof.png'),
        ])->assertRedirect();
        $paymentA = $this->paymentFor($reservationA);
        $paymentB = $this->paymentFor($reservationB);

        $this->actingAs($customerB)
            ->get(route('customer.payments.index'))
            ->assertOk()
            ->assertSee($paymentB->transaction_code)
            ->assertDontSee($paymentA->transaction_code);
        $this->get(route('customer.payments.show', $paymentA))
            ->assertNotFound();
        $this->get(route('customer.payments.proof', $paymentA))->assertNotFound();

        $this->actingAs($customerA)
            ->get(route('customer.payments.index'))
            ->assertOk()
            ->assertSee($paymentA->transaction_code)
            ->assertDontSee($paymentB->transaction_code);

        $this->actingAs($customerB)
            ->get(route('customer.payments.show', $paymentA))
            ->assertNotFound();

        $adminB = $this->tenantAdmin($tenantB, 'admin-b@example.test');
        $this->actingAs($adminB)
            ->get(route('tenant.payments.index'))
            ->assertOk()
            ->assertDontSee($paymentA->transaction_code)
            ->assertSee($paymentB->transaction_code);
        $this->get(route('tenant.payments.show', $paymentA))
            ->assertNotFound();
        $this->get(route('tenant.payments.proof', $paymentA))->assertNotFound();

        $adminA = $this->tenantAdmin($tenantA, 'admin-a@example.test');
        $this->actingAs($adminA)
            ->get(route('tenant.payments.index'))
            ->assertOk()
            ->assertSee($paymentA->transaction_code)
            ->assertDontSee($paymentB->transaction_code);
        $this->get(route('tenant.payments.show', $paymentA))
            ->assertOk()
            ->assertSee($paymentA->transaction_code);
        $this->get(route('tenant.payments.proof', $paymentA))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_cash_selection_is_not_paid_and_requires_staff_recording(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $reservation = $this->book($customer, $this->field($tenant, 'Lapangan A'));
        $cash = PaymentMethod::query()->create([
            'tenant_id' => $tenant->id,
            'display_name' => 'Tunai di lokasi',
            'method_type' => 'cash',
            'instructions' => 'Bayar di kasir sebelum bermain.',
            'details' => [],
            'is_active' => true,
        ]);

        $this->actingAs($customer)
            ->post(route('customer.payments.submit', $reservation), [
                'payment_method_id' => $cash->id,
                'amount_paid' => 20000,
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Pilihan tunai tercatat. Pembayaran masih menunggu pencatatan petugas dan belum dianggap lunas.');

        $payment = $this->paymentFor($reservation);
        $this->assertSame('cash_due', $payment->status);
        $this->assertNull($payment->amount_paid);
        $this->assertNull($payment->proof_path);
        $this->assertSame('pending_confirmation', $reservation->fresh()->status);
    }

    public function test_tenant_can_verify_payment_and_confirmation_cannot_be_repeated(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $reservation = $this->book($customer, $this->field($tenant, 'Lapangan A'));
        $method = $this->bankMethod($tenant);

        $this->actingAs($customer)->post(route('customer.payments.submit', $reservation), [
            'payment_method_id' => $method->id,
            'proof' => $this->png('proof.png'),
        ])->assertRedirect();
        $payment = $this->paymentFor($reservation);
        $admin = $this->tenantAdmin($tenant, 'admin@example.test');

        $this->actingAs($admin)
            ->post(route('tenant.payments.verify', $payment), ['notes' => 'Bukti sesuai.'])
            ->assertRedirect(route('tenant.payments.show', $payment))
            ->assertSessionHas('status');

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('20000.00', $payment->fresh()->amount_paid);
        $this->assertNotNull($payment->fresh()->verified_at);
        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertNull($reservation->fresh()->hold_expires_at);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'action' => 'payment.verified',
            'entity_id' => $payment->id,
        ]);
        $this->assertSame(1, $customer->notifications()
            ->where('data->kind', 'payment_verified')
            ->where('data->payment_id', $payment->id)
            ->count());

        $this->post(route('tenant.payments.verify', $payment))
            ->assertSessionHasErrors('payment');
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame(1, AuditLog::query()
            ->where('entity_id', $payment->id)
            ->where('action', 'payment.verified')
            ->count());
        $this->actingAs($customer)
            ->get(route('customer.reservations.show', $reservation))
            ->assertOk()
            ->assertSee('Pembayaran diverifikasi')
            ->assertSee('Dikonfirmasi');
    }

    public function test_rejection_requires_a_reason_and_allows_customer_to_replace_proof(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $field = $this->field($tenant, 'Lapangan A');
        $reservation = $this->book($customer, $field);
        $method = $this->bankMethod($tenant);

        $this->actingAs($customer)->post(route('customer.payments.submit', $reservation), [
            'payment_method_id' => $method->id,
            'proof' => $this->png('proof.png'),
        ])->assertRedirect();
        $payment = $this->paymentFor($reservation);
        $admin = $this->tenantAdmin($tenant, 'admin@example.test');

        $this->actingAs($admin)
            ->post(route('tenant.payments.reject', $payment), ['rejection_reason' => '  '])
            ->assertSessionHasErrors('rejection_reason');
        $this->assertSame('waiting_verification', $payment->fresh()->status);
        $this->assertSame('pending_confirmation', $reservation->fresh()->status);

        $this->post(route('tenant.payments.reject', $payment), [
            'rejection_reason' => 'Bukti pembayaran tidak sesuai.',
            'notes' => 'Mohon hubungi tenant.',
        ])->assertRedirect(route('tenant.payments.show', $payment))
            ->assertSessionHas('status', 'Pembayaran ditolak dengan alasan tercatat; reservasi tetap menahan slot dan pelanggan dapat mengirim ulang bukti.');

        $this->assertSame('rejected', $payment->fresh()->status);
        $this->assertSame('Bukti pembayaran tidak sesuai.', $payment->fresh()->rejection_reason);
        $this->assertSame('pending_confirmation', $reservation->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'action' => 'payment.rejected',
            'entity_id' => $payment->id,
        ]);
        $this->assertSame(1, $customer->notifications()
            ->where('data->kind', 'payment_rejected')
            ->where('data->payment_id', $payment->id)
            ->count());
        $this->actingAs($customer)
            ->get(route('customer.payments.invoice', $reservation))
            ->assertOk()
            ->assertSee('Bukti pembayaran tidak sesuai.')
            ->assertSee('Slot reservasi tetap ditahan')
            ->assertSee('Kirim atau ganti bukti');

        $this->post(route('customer.payments.submit', $reservation), [
            'payment_method_id' => $method->id,
            'proof' => $this->png('replacement.png'),
        ])->assertRedirect();

        $this->assertSame('waiting_verification', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->rejection_reason);
        $this->assertSame('pending_confirmation', $reservation->fresh()->status);
    }

    public function test_tenant_verification_dashboard_filters_tenant_payments(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $customerA = $this->customer('customer-a@example.test');
        $customerB = $this->customer('customer-b@example.test');
        $fieldA = $this->field($tenantA, 'Lapangan A');
        $reservationA = $this->book($customerA, $fieldA);
        $reservationB = $this->book($customerB, $this->field($tenantB, 'Lapangan B'));
        $methodA = $this->bankMethod($tenantA);
        $methodB = $this->bankMethod($tenantB);

        foreach ([[$customerA, $reservationA, $methodA], [$customerB, $reservationB, $methodB]] as [$customer, $reservation, $method]) {
            $this->actingAs($customer)->post(route('customer.payments.submit', $reservation), [
                'payment_method_id' => $method->id,
                'proof' => $this->png('proof.png'),
            ])->assertRedirect();
        }

        $paymentA = $this->paymentFor($reservationA);
        $paymentB = $this->paymentFor($reservationB);
        $adminA = $this->tenantAdmin($tenantA, 'admin-a@example.test');

        $this->actingAs($adminA)
            ->get(route('tenant.payments.index', [
                'from' => '2027-01-01',
                'to' => '2027-01-01',
                'status' => 'waiting_verification',
                'payment_method_id' => $methodA->id,
                'customer' => $customerA->name,
                'field_id' => $fieldA->id,
            ]))
            ->assertOk()
            ->assertSee($paymentA->transaction_code)
            ->assertDontSee($paymentB->transaction_code)
            ->assertSee('Menunggu verifikasi');

        $this->get(route('tenant.payments.index', [
            'payment_method_id' => $methodB->id,
        ]))->assertNotFound();
    }

    public function test_unpaid_reservation_and_transaction_expire_with_the_existing_hold_deadline(): void
    {
        $tenant = $this->tenant('court-a');
        $customer = $this->customer('customer@example.test');
        $reservation = $this->book($customer, $this->field($tenant, 'Lapangan A'));

        $this->travel(16)->minutes();
        $this->actingAs($customer)
            ->get(route('customer.payments.invoice', $reservation))
            ->assertOk()
            ->assertSee('Kedaluwarsa')
            ->assertSee('Slot sudah dilepas');

        $this->assertSame('expired', $reservation->fresh()->status);
        $this->assertSame('expired', $this->paymentFor($reservation)->status);
    }

    public function test_tenant_can_manage_private_qris_and_cannot_edit_another_tenants_method(): void
    {
        $tenantA = $this->tenant('court-a');
        $tenantB = $this->tenant('court-b');
        $adminA = $this->tenantAdmin($tenantA, 'admin-a@example.test');
        $adminB = $this->tenantAdmin($tenantB, 'admin-b@example.test');

        $this->actingAs($adminA)
            ->post(route('tenant.payments.methods.store'), [
                'display_name' => 'QRIS Arena A',
                'method_type' => 'qris',
                'provider_name' => 'Penyedia A',
                'instructions' => 'Scan kode ini.',
                'is_active' => 1,
                'qris_image' => $this->png('qris.png'),
            ])
            ->assertRedirect(route('tenant.payments.methods'))
            ->assertSessionHasNoErrors();

        $methodA = PaymentMethod::query()->forTenant((int) $tenantA->id)->firstOrFail();
        Storage::disk('local')->assertExists($methodA->qris_image_path);
        $this->get(route('tenant.payments.methods.qris', $methodA))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($adminB)
            ->put(route('tenant.payments.methods.update', $methodA), [
                'display_name' => 'Diambil alih',
                'method_type' => 'cash',
                'is_active' => 1,
            ])
            ->assertNotFound();
        $this->assertSame('QRIS Arena A', $methodA->fresh()->display_name);

        $outsider = $this->customer('outsider@example.test');
        $this->actingAs($outsider)
            ->get(route('customer.payments.methods.qris', $methodA))
            ->assertNotFound();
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
        $field = Field::query()->create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'sport_id' => $sport->id,
            'name' => $name,
            'status' => 'available',
        ]);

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

        FieldPrice::query()->create([
            'tenant_id' => $tenant->id,
            'field_id' => $field->id,
            'pricing_type' => 'hourly',
            'start_time' => '08:00:00',
            'end_time' => '20:00:00',
            'price' => '120000.00',
            'is_active' => true,
        ]);

        return $field;
    }

    private function book(User $customer, Field $field): Reservation
    {
        $this->actingAs($customer)
            ->post(route('customer.fields.reservations.store', $field), [
                'date' => '2027-01-01',
                'start_time' => '10:00',
                'duration_minutes' => 10,
            ])
            ->assertRedirect();

        return Reservation::query()
            ->withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->firstOrFail();
    }

    private function bankMethod(Tenant $tenant, string $name = 'Transfer Bank', bool $active = true): PaymentMethod
    {
        return PaymentMethod::query()->create([
            'tenant_id' => $tenant->id,
            'display_name' => $name,
            'method_type' => 'bank_transfer',
            'instructions' => 'Transfer tepat sesuai tagihan.',
            'details' => [
                'bank_name' => 'Bank Contoh',
                'account_number' => '123456789',
                'account_holder' => 'Arena Contoh',
            ],
            'is_active' => $active,
        ]);
    }

    private function paymentFor(Reservation $reservation): Payment
    {
        return Payment::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $reservation->tenant_id)
            ->where('reservation_id', $reservation->id)
            ->firstOrFail();
    }

    private function png(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r2sAAAAASUVORK5CYII='),
        );
    }
}
