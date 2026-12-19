<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PaymentMethod;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class TenantPaymentMethodService
{
    public function methods(Tenant $tenant): Collection
    {
        return PaymentMethod::query()
            ->forTenant((int) $tenant->id)
            ->orderBy('display_name')
            ->get();
    }

    public function save(
        Tenant $tenant,
        array $data,
        User $actor,
        ?UploadedFile $qrisImage,
        ?int $methodId,
        ?string $ipAddress,
    ): PaymentMethod {
        $tenantId = (int) $tenant->id;
        $existing = $methodId === null
            ? null
            : PaymentMethod::query()->forTenant($tenantId)->whereKey($methodId)->firstOrFail();

        $this->assertUniqueName($tenantId, $data['display_name'], $methodId);
        $currentQrisPath = $existing?->qris_image_path;
        $newQrisPath = null;
        if ($data['method_type'] === 'qris') {
            if ($qrisImage) {
                $newQrisPath = $qrisImage->store('payment-methods/'.$tenantId, 'local');
                if (! $newQrisPath) {
                    throw new RuntimeException('Gambar QRIS gagal disimpan ke storage privat.');
                }
            } elseif (! $currentQrisPath) {
                throw ValidationException::withMessages([
                    'qris_image' => 'Unggah gambar QRIS untuk metode pembayaran ini.',
                ]);
            }
        }

        try {
            $method = DB::transaction(function () use (
                $tenantId,
                $data,
                $actor,
                $newQrisPath,
                $existing,
                $currentQrisPath,
                $methodId,
                $ipAddress,
            ): PaymentMethod {
                $method = $existing
                    ? PaymentMethod::query()->forTenant($tenantId)->whereKey($methodId)->lockForUpdate()->firstOrFail()
                    : new PaymentMethod(['tenant_id' => $tenantId]);

                $path = $data['method_type'] === 'qris'
                    ? ($newQrisPath ?? $currentQrisPath)
                    : null;
                $method->fill([
                    'display_name' => $data['display_name'],
                    'method_type' => $data['method_type'],
                    'instructions' => $data['instructions'] ?? null,
                    'details' => $data['details'] ?? [],
                    'qris_image_path' => $path,
                    'is_active' => (bool) ($data['is_active'] ?? false),
                ]);
                $method->save();

                AuditLog::query()->create([
                    'tenant_id' => $tenantId,
                    'user_id' => $actor->id,
                    'action' => $existing ? 'payment.method.updated' : 'payment.method.created',
                    'entity_type' => PaymentMethod::class,
                    'entity_id' => $method->id,
                    'metadata' => [
                        'method_type' => $method->method_type,
                        'is_active' => $method->is_active,
                    ],
                    'ip_address' => $ipAddress,
                ]);

                return $method;
            });
        } catch (Throwable $exception) {
            if ($newQrisPath) {
                Storage::disk('local')->delete($newQrisPath);
            }

            throw $exception;
        }

        if ($currentQrisPath && $currentQrisPath !== $method->qris_image_path) {
            if (! Storage::disk('local')->delete($currentQrisPath)) {
                report(new RuntimeException('Gambar QRIS lama gagal dihapus setelah perubahan metode.'));
            }
        }

        return $method;
    }

    public function qrisImagePathForTenant(int $tenantId, int $methodId): string
    {
        $path = PaymentMethod::query()
            ->forTenant($tenantId)
            ->whereKey($methodId)
            ->whereNotNull('qris_image_path')
            ->value('qris_image_path');
        abort_unless($path, 404);

        return $path;
    }

    private function assertUniqueName(int $tenantId, string $displayName, ?int $exceptId): void
    {
        $duplicate = PaymentMethod::query()
            ->forTenant($tenantId)
            ->where('display_name', $displayName)
            ->when($exceptId, fn ($query, int $id) => $query->where('id', '!=', $id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'display_name' => 'Nama metode pembayaran sudah digunakan tenant ini.',
            ]);
        }
    }
}
