<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ReservationPaymentService
{
    public function __construct(
        private readonly ReservationNotificationService $notifications,
    ) {}

    public function createUnpaid(Reservation $reservation): Payment
    {
        return Payment::query()->create([
            'tenant_id' => $reservation->tenant_id,
            'reservation_id' => $reservation->id,
            'customer_id' => $reservation->customer_id,
            'transaction_code' => $this->uniqueTransactionCode(),
            'payment_method' => 'unselected',
            'status' => $reservation->status === 'expired' ? 'expired' : 'unpaid',
            'amount' => $reservation->total_amount,
        ]);
    }

    public function invoiceForCustomer(User $customer, int $reservationId): array
    {
        $reservation = DB::transaction(function () use ($customer, $reservationId): Reservation {
            $reservation = Reservation::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('customer_id', $customer->id)
                ->whereKey($reservationId)
                ->lockForUpdate()
                ->firstOrFail();

            $this->expireIfDue($reservation, (int) $customer->id);
            $this->paymentForReservation($reservation);

            return $reservation;
        });

        return [
            'reservation' => $reservation,
            'payment' => $this->paymentForReservation($reservation),
            'paymentMethods' => PaymentMethod::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $reservation->tenant_id)
                ->where('is_active', true)
                ->orderBy('display_name')
                ->get(),
        ];
    }

    public function submit(
        User $customer,
        int $reservationId,
        int $paymentMethodId,
        ?UploadedFile $proof,
        ?string $reference,
        ?string $ipAddress,
    ): Payment {
        $newProofPath = null;
        $oldProofPath = null;

        try {
            $result = DB::transaction(function () use (
                $customer,
                $reservationId,
                $paymentMethodId,
                $proof,
                $reference,
                $ipAddress,
                &$newProofPath,
                &$oldProofPath,
            ): Payment {
                $reservation = Reservation::query()
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('customer_id', $customer->id)
                    ->whereKey($reservationId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->expireIfDue($reservation, (int) $customer->id);

                if (! in_array($reservation->status, ['pending_payment', 'pending_confirmation'], true)) {
                    throw ValidationException::withMessages([
                        'payment' => 'Reservasi ini tidak dapat menerima pembayaran pada status saat ini.',
                    ]);
                }

                $method = PaymentMethod::query()
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('tenant_id', $reservation->tenant_id)
                    ->where('is_active', true)
                    ->whereKey($paymentMethodId)
                    ->firstOrFail();

                $payment = $this->paymentForReservation($reservation, lock: true);
                if (in_array($payment->status, ['paid', 'verified', 'expired'], true)) {
                    throw ValidationException::withMessages([
                        'payment' => 'Transaksi ini sudah lunas atau tidak lagi dapat dibayar.',
                    ]);
                }

                if ($payment->status === 'cash_due') {
                    throw ValidationException::withMessages([
                        'payment' => 'Pembayaran tunai telah menunggu pencatatan petugas.',
                    ]);
                }

                if ($method->method_type === 'cash' && $proof !== null) {
                    throw ValidationException::withMessages([
                        'proof' => 'Bukti transfer tidak diperlukan untuk pembayaran tunai.',
                    ]);
                }

                if ($method->method_type !== 'cash' && $proof === null) {
                    $sameMethod = (int) $payment->payment_method_id === (int) $method->id;
                    if (! $sameMethod || ! $payment->proof_path) {
                        throw ValidationException::withMessages([
                            'proof' => 'Unggah bukti pembayaran untuk metode yang dipilih.',
                        ]);
                    }
                }

                if ($proof !== null && ! $newProofPath) {
                    $newProofPath = $proof->store(
                        'payment-proofs/'.$reservation->tenant_id.'/'.$customer->id,
                        'local',
                    );
                    if (! $newProofPath) {
                        throw new RuntimeException('Bukti pembayaran gagal disimpan ke storage privat.');
                    }
                }

                $oldProofPath = $payment->proof_path;
                $replacingProof = $oldProofPath !== null && $newProofPath !== null;
                $status = $method->method_type === 'cash' ? 'cash_due' : 'waiting_verification';
                $payment->update([
                    'payment_method_id' => $method->id,
                    'payment_method' => $method->method_type,
                    'method_snapshot' => [
                        'display_name' => $method->display_name,
                        'method_type' => $method->method_type,
                        'instructions' => $method->instructions,
                        'details' => $method->details ?? [],
                    ],
                    'status' => $status,
                    'proof_path' => $method->method_type === 'cash'
                        ? null
                        : ($newProofPath ?? $payment->proof_path),
                    'reference' => $reference,
                    'amount_paid' => null,
                    'paid_at' => null,
                    'rejection_reason' => null,
                ]);
                $reservation->update(['status' => 'pending_confirmation']);

                AuditLog::query()->create([
                    'tenant_id' => $reservation->tenant_id,
                    'user_id' => $customer->id,
                    'action' => $status === 'cash_due'
                        ? 'payment.cash.selected'
                        : ($replacingProof ? 'payment.proof.replaced' : 'payment.proof.submitted'),
                    'entity_type' => Payment::class,
                    'entity_id' => $payment->id,
                    'metadata' => [
                        'transaction_code' => $payment->transaction_code,
                        'payment_method_id' => $method->id,
                        'payment_status' => $status,
                    ],
                    'ip_address' => $ipAddress,
                ]);

                $payment->setRelation('reservation', $reservation);
                $this->notifications->paymentSubmitted($payment);

                return $payment->fresh();
            }, 3);
        } catch (Throwable $exception) {
            if ($newProofPath) {
                Storage::disk('local')->delete($newProofPath);
            }

            throw $exception;
        }

        if ($oldProofPath && $oldProofPath !== $result->proof_path) {
            if (! Storage::disk('local')->delete($oldProofPath)) {
                report(new RuntimeException('Bukti pembayaran lama gagal dihapus setelah penggantian.'));
            }
        }

        return $result;
    }

    public function latestForCustomer(User $customer, int $reservationId): ?Payment
    {
        return Payment::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('customer_id', $customer->id)
            ->where('reservation_id', $reservationId)
            ->latest('created_at')
            ->first();
    }

    public function customerPayments(User $customer): LengthAwarePaginator
    {
        $this->expireDueForCustomer((int) $customer->id);

        return Payment::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('customer_id', $customer->id)
            ->with([
                'reservation' => fn (Relation $query) => $query
                    ->withoutGlobalScope(TenantScope::class)
                    ->with('tenant'),
            ])
            ->latest('created_at')
            ->paginate(12);
    }

    public function customerPayment(User $customer, int $paymentId): Payment
    {
        $this->expireDueForCustomer((int) $customer->id);

        return Payment::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('customer_id', $customer->id)
            ->whereKey($paymentId)
            ->with([
                'reservation' => fn (Relation $query) => $query
                    ->withoutGlobalScope(TenantScope::class)
                    ->with('tenant'),
            ])
            ->firstOrFail();
    }

    public function customerQris(User $customer, int $methodId): PaymentMethod
    {
        $method = PaymentMethod::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('is_active', true)
            ->where('method_type', 'qris')
            ->whereNotNull('qris_image_path')
            ->whereKey($methodId)
            ->firstOrFail();

        $hasCustomerReservation = Reservation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $method->tenant_id)
            ->where('customer_id', $customer->id)
            ->exists();
        abort_unless($hasCustomerReservation, 404);

        return $method;
    }

    public function tenantPayments(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        $this->expireDueForTenant($tenantId);

        return Payment::query()
            ->forTenant($tenantId)
            ->with([
                'customer',
                'reservation' => fn (Relation $query) => $query
                    ->forTenant($tenantId)
                    ->with([
                        'details' => fn (Relation $details) => $details
                            ->forTenant($tenantId)
                            ->with(['field' => fn (Relation $fields) => $fields->forTenant($tenantId)]),
                    ]),
                'paymentMethod' => fn (Relation $query) => $query->forTenant($tenantId),
            ])
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query
                ->whereRaw('DATE(COALESCE(payments.paid_at, payments.updated_at, payments.created_at)) >= ?', [$from]))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query
                ->whereRaw('DATE(COALESCE(payments.paid_at, payments.updated_at, payments.created_at)) <= ?', [$to]))
            ->when($filters['payment_method_id'] ?? null, fn (Builder $query, int $methodId) => $query
                ->where('payment_method_id', $methodId))
            ->when($filters['customer'] ?? null, fn (Builder $query, string $customer) => $query
                ->whereHas('customer', fn (Builder $customers) => $customers
                    ->where('name', 'like', '%'.$customer.'%')))
            ->when($filters['field_id'] ?? null, fn (Builder $query, int $fieldId) => $query
                ->whereHas('reservation', fn (Builder $reservations) => $reservations
                    ->forTenant($tenantId)
                    ->whereHas('details', fn (Builder $details) => $details
                        ->forTenant($tenantId)
                        ->where('field_id', $fieldId))))
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString();
    }

    public function tenantPaymentSummary(int $tenantId): array
    {
        $payments = Payment::query()->forTenant($tenantId);

        return [
            'total_received' => (float) (clone $payments)
                ->whereIn('status', ['paid', 'verified'])
                ->sum(DB::raw('COALESCE(amount_paid, amount)')),
            'waiting_verification' => (clone $payments)->where('status', 'waiting_verification')->count(),
            'paid' => (clone $payments)->whereIn('status', ['paid', 'verified'])->count(),
            'rejected' => (clone $payments)->where('status', 'rejected')->count(),
            'expired' => (clone $payments)->where('status', 'expired')->count(),
        ];
    }

    public function tenantPayment(int $tenantId, int $paymentId): Payment
    {
        $this->expireDueForTenant($tenantId);

        return Payment::query()
            ->forTenant($tenantId)
            ->with([
                'customer',
                'reservation' => fn (Relation $query) => $query
                    ->forTenant($tenantId)
                    ->with([
                        'details' => fn (Relation $details) => $details
                            ->forTenant($tenantId)
                            ->with(['field' => fn (Relation $fields) => $fields->forTenant($tenantId)]),
                    ]),
                'paymentMethod' => fn (Relation $query) => $query->forTenant($tenantId),
                'verifier',
            ])
            ->whereKey($paymentId)
            ->firstOrFail();
    }

    public function verify(
        int $tenantId,
        int $paymentId,
        User $actor,
        ?string $notes,
        ?string $ipAddress,
    ): Payment {
        $this->assertTenantAdmin($tenantId, $actor);

        return DB::transaction(function () use ($tenantId, $paymentId, $actor, $notes, $ipAddress): Payment {
            [$payment, $reservation] = $this->lockForReview($tenantId, $paymentId);
            $amount = (string) $payment->amount;
            if ($amount !== (string) $reservation->total_amount) {
                throw ValidationException::withMessages([
                    'payment' => 'Nominal transaksi tidak cocok dengan total reservasi. Verifikasi dibatalkan.',
                ]);
            }

            $verifiedAt = CarbonImmutable::now(config('app.timezone'));
            $fromStatus = $payment->status;
            $payment->update([
                'status' => 'paid',
                'amount_paid' => $amount,
                'paid_at' => $verifiedAt,
                'verified_by' => $actor->id,
                'verified_at' => $verifiedAt,
                'notes' => $notes,
                'rejection_reason' => null,
            ]);
            $reservation->update([
                'status' => 'confirmed',
                'hold_expires_at' => null,
            ]);
            $this->recordReservationStatusChange(
                $reservation,
                $actor->id,
                'pending_confirmation',
                'confirmed',
                'payment_verified',
                $ipAddress,
            );

            AuditLog::query()->create([
                'tenant_id' => $tenantId,
                'user_id' => $actor->id,
                'action' => 'payment.verified',
                'entity_type' => Payment::class,
                'entity_id' => $payment->id,
                'metadata' => [
                    'transaction_code' => $payment->transaction_code,
                    'from_status' => $fromStatus,
                    'to_status' => 'paid',
                    'amount' => $amount,
                ],
                'ip_address' => $ipAddress,
            ]);

            $payment->setRelation('reservation', $reservation);
            $this->notifications->paymentVerified($payment);

            return $payment->fresh();
        }, 3);
    }

    public function reject(
        int $tenantId,
        int $paymentId,
        User $actor,
        string $reason,
        ?string $notes,
        ?string $ipAddress,
    ): Payment {
        $this->assertTenantAdmin($tenantId, $actor);

        return DB::transaction(function () use (
            $tenantId,
            $paymentId,
            $actor,
            $reason,
            $notes,
            $ipAddress,
        ): Payment {
            [$payment, $reservation] = $this->lockForReview($tenantId, $paymentId);
            $fromStatus = $payment->status;
            $payment->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'verified_by' => $actor->id,
                'verified_at' => CarbonImmutable::now(config('app.timezone')),
                'amount_paid' => null,
                'paid_at' => null,
                'notes' => $notes,
            ]);
            AuditLog::query()->create([
                'tenant_id' => $tenantId,
                'user_id' => $actor->id,
                'action' => 'payment.rejected',
                'entity_type' => Payment::class,
                'entity_id' => $payment->id,
                'metadata' => [
                    'transaction_code' => $payment->transaction_code,
                    'from_status' => $fromStatus,
                    'to_status' => 'rejected',
                    'reason' => $reason,
                ],
                'ip_address' => $ipAddress,
            ]);

            $payment->setRelation('reservation', $reservation);
            $this->notifications->paymentRejected($payment);

            return $payment->fresh();
        }, 3);
    }

    private function lockForReview(int $tenantId, int $paymentId): array
    {
        $paymentReference = Payment::query()
            ->forTenant($tenantId)
            ->whereKey($paymentId)
            ->firstOrFail();
        $reservation = Reservation::query()
            ->forTenant($tenantId)
            ->whereKey($paymentReference->reservation_id)
            ->lockForUpdate()
            ->firstOrFail();
        $payment = Payment::query()
            ->forTenant($tenantId)
            ->whereKey($paymentId)
            ->lockForUpdate()
            ->firstOrFail();

        if (
            ! in_array($payment->status, ['waiting_verification', 'cash_due'], true)
            || $reservation->status !== 'pending_confirmation'
        ) {
            throw ValidationException::withMessages([
                'payment' => 'Transaksi ini sudah diproses atau tidak menunggu verifikasi.',
            ]);
        }

        return [$payment, $reservation];
    }

    private function assertTenantAdmin(int $tenantId, User $actor): void
    {
        abort_unless(
            $actor->status === 'active'
                && $actor->hasRole('tenant-admin')
                && (int) $actor->tenant_id === $tenantId,
            403
        );
    }

    public function tenantQris(int $tenantId, int $methodId): PaymentMethod
    {
        return PaymentMethod::query()
            ->forTenant($tenantId)
            ->whereKey($methodId)
            ->whereNotNull('qris_image_path')
            ->firstOrFail();
    }

    public function expireDueForTenant(int $tenantId): void
    {
        DB::transaction(function () use ($tenantId): void {
            $reservations = Reservation::query()
                ->forTenant($tenantId)
                ->where('status', 'pending_payment')
                ->whereNotNull('hold_expires_at')
                ->where('hold_expires_at', '<=', CarbonImmutable::now(config('app.timezone')))
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {
                $reservation->update(['status' => 'expired']);
                $this->recordReservationStatusChange(
                    $reservation,
                    null,
                    'pending_payment',
                    'expired',
                    'payment_hold_expired',
                );
                $this->expirePaymentForReservation(
                    $tenantId,
                    (int) $reservation->id,
                );
            }
        });
    }

    public function customerProof(User $customer, int $paymentId): Payment
    {
        return $this->customerPayment($customer, $paymentId);
    }

    public function expireDueForCustomer(int $customerId): void
    {
        DB::transaction(function () use ($customerId): void {
            $reservations = Reservation::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('customer_id', $customerId)
                ->where('status', 'pending_payment')
                ->whereNotNull('hold_expires_at')
                ->where('hold_expires_at', '<=', CarbonImmutable::now(config('app.timezone')))
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {
                $reservation->update(['status' => 'expired']);
                $this->recordReservationStatusChange(
                    $reservation,
                    $customerId,
                    'pending_payment',
                    'expired',
                    'payment_hold_expired',
                );
                $this->expirePaymentForReservation(
                    (int) $reservation->tenant_id,
                    (int) $reservation->id,
                    $customerId,
                );
            }
        });
    }

    public function expirePaymentForReservation(
        int $tenantId,
        int $reservationId,
        ?int $actorId = null,
        string $reason = 'payment_hold_expired',
    ): void {
        $payments = Payment::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)
            ->where('reservation_id', $reservationId)
            ->where('status', 'unpaid')
            ->lockForUpdate()
            ->get();

        foreach ($payments as $payment) {
            $payment->update(['status' => 'expired']);
            AuditLog::query()->create([
                'tenant_id' => $tenantId,
                'user_id' => $actorId,
                'action' => 'payment.expired',
                'entity_type' => Payment::class,
                'entity_id' => $payment->id,
                'metadata' => [
                    'transaction_code' => $payment->transaction_code,
                    'reason' => $reason,
                ],
            ]);
        }
    }

    private function expireIfDue(Reservation $reservation, int $actorId): void
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        if (
            $reservation->status !== 'pending_payment'
            || ! $reservation->hold_expires_at
            || $reservation->hold_expires_at->greaterThan($now)
        ) {
            return;
        }

        $reservation->update(['status' => 'expired']);
        $this->recordReservationStatusChange(
            $reservation,
            $actorId,
            'pending_payment',
            'expired',
            'payment_hold_expired',
        );
        $this->expirePaymentForReservation(
            (int) $reservation->tenant_id,
            (int) $reservation->id,
            $actorId,
        );
    }

    private function recordReservationStatusChange(
        Reservation $reservation,
        ?int $actorId,
        string $fromStatus,
        string $toStatus,
        string $reason,
        ?string $ipAddress = null,
    ): void {
        AuditLog::query()->create([
            'tenant_id' => $reservation->tenant_id,
            'user_id' => $actorId,
            'action' => 'reservation.status_changed',
            'entity_type' => Reservation::class,
            'entity_id' => $reservation->id,
            'metadata' => [
                'reservation_code' => $reservation->reservation_code,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'reason' => $reason,
            ],
            'ip_address' => $ipAddress,
        ]);
    }

    private function paymentForReservation(Reservation $reservation, bool $lock = false): Payment
    {
        $query = Payment::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $reservation->tenant_id)
            ->where('reservation_id', $reservation->id)
            ->latest('created_at');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? $this->createUnpaid($reservation);
    }

    private function uniqueTransactionCode(): string
    {
        do {
            $code = 'PAY-'.Str::upper(Str::random(24));
        } while (Payment::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('transaction_code', $code)
            ->exists());

        return $code;
    }
}
