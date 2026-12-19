<?php

namespace App\Http\Controllers;

use App\Models\Field;
use App\Models\PaymentMethod;
use App\Models\Tenant;
use App\Services\ReservationPaymentService;
use App\Services\TenantPaymentMethodService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantPaymentController extends Controller
{
    private const STATUSES = [
        'unpaid',
        'waiting_verification',
        'cash_due',
        'paid',
        'verified',
        'rejected',
        'expired',
    ];

    public function index(Request $request, ReservationPaymentService $payments): View
    {
        $tenant = $this->authorizedTenant($request);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'payment_method_id' => ['nullable', 'integer', 'min:1'],
            'customer' => ['nullable', 'string', 'max:120'],
            'field_id' => ['nullable', 'integer', 'min:1'],
        ]);
        if (isset($filters['from'], $filters['to']) && $filters['from'] > $filters['to']) {
            throw ValidationException::withMessages([
                'from' => 'Tanggal awal harus sama dengan atau lebih awal dari tanggal akhir.',
            ]);
        }
        if (
            isset($filters['payment_method_id'])
            && ! PaymentMethod::query()->forTenant((int) $tenant->id)
                ->whereKey($filters['payment_method_id'])->exists()
        ) {
            abort(404);
        }
        if (isset($filters['payment_method_id'])) {
            $filters['payment_method_id'] = (int) $filters['payment_method_id'];
        }
        if (isset($filters['field_id'])) {
            $filters['field_id'] = (int) $filters['field_id'];
        }
        if (
            isset($filters['field_id'])
            && ! Field::query()->forTenant((int) $tenant->id)
                ->whereKey($filters['field_id'])->exists()
        ) {
            abort(404);
        }

        return view('tenant.payments.index', [
            'tenant' => $tenant,
            'payments' => $payments->tenantPayments((int) $tenant->id, $filters),
            'summary' => $payments->tenantPaymentSummary((int) $tenant->id),
            'paymentMethods' => PaymentMethod::query()->forTenant((int) $tenant->id)->orderBy('display_name')->get(),
            'fields' => Field::query()->forTenant((int) $tenant->id)->orderBy('name')->get(),
            'filters' => [
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'status' => $filters['status'] ?? '',
                'payment_method_id' => $filters['payment_method_id'] ?? '',
                'customer' => $filters['customer'] ?? '',
                'field_id' => $filters['field_id'] ?? '',
            ],
            'statuses' => self::STATUSES,
        ]);
    }

    public function show(
        Request $request,
        int $payment,
        ReservationPaymentService $payments,
    ): View {
        $tenant = $this->authorizedTenant($request);

        return view('tenant.payments.show', [
            'tenant' => $tenant,
            'payment' => $payments->tenantPayment((int) $tenant->id, $payment),
        ]);
    }

    public function verify(
        Request $request,
        int $payment,
        ReservationPaymentService $payments,
    ): RedirectResponse {
        $tenant = $this->authorizedTenant($request);
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $payments->verify(
            (int) $tenant->id,
            $payment,
            $request->user(),
            $validated['notes'] ?? null,
            $request->ip(),
        );

        return redirect()
            ->route('tenant.payments.show', $payment)
            ->with('status', 'Pembayaran berhasil diverifikasi dan reservasi dikonfirmasi.');
    }

    public function reject(
        Request $request,
        int $payment,
        ReservationPaymentService $payments,
    ): RedirectResponse {
        $tenant = $this->authorizedTenant($request);
        $request->merge([
            'rejection_reason' => trim((string) $request->input('rejection_reason')),
        ]);
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $payments->reject(
            (int) $tenant->id,
            $payment,
            $request->user(),
            $validated['rejection_reason'],
            $validated['notes'] ?? null,
            $request->ip(),
        );

        return redirect()
            ->route('tenant.payments.show', $payment)
            ->with('status', 'Pembayaran ditolak dengan alasan tercatat; reservasi tetap menahan slot dan pelanggan dapat mengirim ulang bukti.');
    }

    public function methods(Request $request, TenantPaymentMethodService $methods): View
    {
        $tenant = $this->authorizedTenant($request);

        return view('tenant.payments.methods', [
            'tenant' => $tenant,
            'methods' => $methods->methods($tenant),
        ]);
    }

    public function storeMethod(
        Request $request,
        TenantPaymentMethodService $methods,
    ): RedirectResponse {
        return $this->saveMethod($request, $methods, null);
    }

    public function updateMethod(
        Request $request,
        int $method,
        TenantPaymentMethodService $methods,
    ): RedirectResponse {
        return $this->saveMethod($request, $methods, $method);
    }

    public function proof(
        Request $request,
        int $payment,
        ReservationPaymentService $payments,
    ): StreamedResponse {
        $tenant = $this->authorizedTenant($request);
        $record = $payments->tenantPayment((int) $tenant->id, $payment);
        abort_unless($record->proof_path, 404);

        return $this->privateFile($record->proof_path);
    }

    public function qris(
        Request $request,
        int $method,
        TenantPaymentMethodService $methods,
    ): StreamedResponse {
        $tenant = $this->authorizedTenant($request);

        return $this->privateFile(
            $methods->qrisImagePathForTenant((int) $tenant->id, $method)
        );
    }

    private function saveMethod(
        Request $request,
        TenantPaymentMethodService $methods,
        ?int $methodId,
    ): RedirectResponse {
        $tenant = $this->authorizedTenant($request);
        $type = $request->input('method_type');
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'method_type' => ['required', Rule::in(['bank_transfer', 'qris', 'cash'])],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'bank_name' => [Rule::requiredIf($type === 'bank_transfer'), 'nullable', 'string', 'max:100'],
            'account_number' => [
                Rule::requiredIf($type === 'bank_transfer'),
                'nullable',
                'string',
                'max:40',
                'regex:/^[0-9][0-9 .-]{3,38}[0-9]$/',
            ],
            'account_holder' => [Rule::requiredIf($type === 'bank_transfer'), 'nullable', 'string', 'max:150'],
            'provider_name' => [Rule::requiredIf($type === 'qris'), 'nullable', 'string', 'max:120'],
            'qris_image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:5120',
            ],
        ]);

        $details = match ($validated['method_type']) {
            'bank_transfer' => [
                'bank_name' => $validated['bank_name'],
                'account_number' => preg_replace('/\s+/', '', $validated['account_number']),
                'account_holder' => $validated['account_holder'],
            ],
            'qris' => ['provider_name' => $validated['provider_name']],
            default => [],
        };
        $methods->save(
            $tenant,
            [
                ...$validated,
                'details' => $details,
            ],
            $request->user(),
            $validated['qris_image'] ?? null,
            $methodId,
            $request->ip(),
        );

        return redirect()
            ->route('tenant.payments.methods')
            ->with('status', $methodId
                ? 'Metode pembayaran berhasil diperbarui.'
                : 'Metode pembayaran berhasil ditambahkan.');
    }

    private function authorizedTenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless(
            $tenant instanceof Tenant
                && (int) $tenant->id === (int) $request->user()->tenant_id
                && $request->user()->hasRole('tenant-admin'),
            404
        );

        return $tenant;
    }

    private function privateFile(string $path): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);
        $stream = $disk->readStream($path);
        abort_unless(is_resource($stream), 404);
        $mime = $disk->mimeType($path) ?: 'application/octet-stream';

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
