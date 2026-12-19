<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenantRequest;
use App\Models\Facility;
use App\Models\Field;
use App\Models\FieldPhoto;
use App\Models\FieldPrice;
use App\Models\Sport;
use App\Models\Tenant;
use App\Services\TenantFieldManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TenantFieldController extends Controller
{
    use ResolvesTenantRequest;

    private const STATUSES = ['available', 'maintenance', 'inactive'];

    private const PRICING_TYPES = ['hourly', 'weekday', 'weekend', 'specific_time'];

    public function index(Request $request, TenantFieldManagementService $fields): View
    {
        $tenant = $this->tenantFromRequest($request);
        Gate::authorize('viewAny', Field::class);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'sport_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
        ]);
        $tenantId = (int) $tenant->id;

        return view('tenant.fields.index', [
            'tenant' => $tenant,
            'fields' => $fields->fields(
                $tenantId,
                $validated['q'] ?? null,
                isset($validated['sport_id']) ? (int) $validated['sport_id'] : null,
                $validated['status'] ?? null,
            ),
            'sports' => $fields->sports($tenantId),
            'filters' => [
                'q' => $validated['q'] ?? '',
                'sport_id' => $validated['sport_id'] ?? '',
                'status' => $validated['status'] ?? '',
            ],
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function create(Request $request, TenantFieldManagementService $fields): View
    {
        $tenant = $this->tenantFromRequest($request);
        Gate::authorize('create', Field::class);

        return $this->formView($request, $tenant, $fields);
    }

    public function store(Request $request, TenantFieldManagementService $fields): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        Gate::authorize('create', Field::class);
        $validated = $this->validatedFieldData($request, $tenant->id);
        $field = $fields->save(
            $tenant,
            null,
            $validated,
            $request->file('photos', []),
            $validated['remove_photo_ids'] ?? [],
            (int) $request->user()->id,
            $request->ip(),
        );

        return redirect()->route('tenant.fields.show', $field)
            ->with('status', 'Lapangan berhasil ditambahkan.');
    }

    public function show(Request $request, int $field, TenantFieldManagementService $fields): View
    {
        $tenant = $this->tenantFromRequest($request);
        $record = $fields->findField((int) $tenant->id, $field);
        Gate::authorize('view', $record);

        return view('tenant.fields.show', [
            'tenant' => $tenant,
            'field' => $record,
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function edit(Request $request, int $field, TenantFieldManagementService $fields): View
    {
        $tenant = $this->tenantFromRequest($request);
        $record = $fields->findField((int) $tenant->id, $field);
        Gate::authorize('update', $record);

        return $this->formView($request, $tenant, $fields, $record);
    }

    public function update(Request $request, int $field, TenantFieldManagementService $fields): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        $record = $fields->findField((int) $tenant->id, $field);
        Gate::authorize('update', $record);
        $validated = $this->validatedFieldData($request, $tenant->id, $record);
        $updated = $fields->save(
            $tenant,
            $record,
            $validated,
            $request->file('photos', []),
            $validated['remove_photo_ids'] ?? [],
            (int) $request->user()->id,
            $request->ip(),
        );

        return redirect()->route('tenant.fields.show', $updated)
            ->with('status', 'Informasi lapangan berhasil diperbarui.');
    }

    public function updateStatus(Request $request, int $field, TenantFieldManagementService $fields): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        $record = $fields->findField((int) $tenant->id, $field);
        Gate::authorize('update', $record);
        $validated = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);
        $fields->updateStatus($tenant, $record, $validated['status'], (int) $request->user()->id, $request->ip());

        return redirect()->route('tenant.fields.show', $record)
            ->with('status', 'Status lapangan berhasil diperbarui.');
    }

    public function destroy(Request $request, int $field, TenantFieldManagementService $fields): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        $record = $fields->findField((int) $tenant->id, $field);
        Gate::authorize('delete', $record);
        $fields->archive($tenant, $record, (int) $request->user()->id, $request->ip());

        return redirect()->route('tenant.fields.index')->with('status', 'Lapangan dinonaktifkan tanpa menghapus riwayat reservasi.');
    }

    public function destroyPhoto(
        Request $request,
        int $field,
        int $photo,
        TenantFieldManagementService $fields,
    ): RedirectResponse {
        $tenant = $this->tenantFromRequest($request);
        $record = $fields->findField((int) $tenant->id, $field);
        Gate::authorize('update', $record);
        $fields->deletePhoto($tenant, $record, $photo);

        return redirect()->route('tenant.fields.edit', $record)
            ->with('status', 'Foto lapangan berhasil dihapus.');
    }

    private function formView(
        Request $request,
        Tenant $tenant,
        TenantFieldManagementService $fields,
        ?Field $field = null,
    ): View {
        return view('tenant.fields.form', [
            'tenant' => $tenant,
            'field' => $field,
            'sports' => $fields->sports((int) $tenant->id, $field?->sport_id),
            'facilities' => $fields->facilities((int) $tenant->id, $field),
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    private function validatedFieldData(Request $request, int $tenantId, ?Field $field = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'sport_id' => ['required', 'integer'],
            'description' => ['nullable', 'string', 'max:3000'],
            'surface_type' => ['nullable', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'dimensions' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(self::STATUSES)],
            'facility_ids' => ['nullable', 'array', 'max:30'],
            'facility_ids.*' => ['required', 'integer', 'distinct'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_photo_ids' => ['nullable', 'array', 'max:20'],
            'remove_photo_ids.*' => ['required', 'integer', 'distinct'],
            'price_rules' => ['required', 'array', 'min:1', 'max:12'],
            'price_rules.*.id' => ['nullable', 'integer'],
            'price_rules.*.pricing_type' => ['required', Rule::in(self::PRICING_TYPES)],
            'price_rules.*.day_of_week' => ['nullable', 'integer', 'between:0,6'],
            'price_rules.*.start_time' => ['required', 'date_format:H:i'],
            'price_rules.*.end_time' => ['required', 'date_format:H:i'],
            'price_rules.*.price' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'price_rules.*.valid_from' => ['nullable', 'date'],
            'price_rules.*.valid_until' => ['nullable', 'date'],
            'price_rules.*.is_active' => ['nullable', 'boolean'],
        ]);

        $errors = [];
        $sport = Sport::query()
            ->whereKey($validated['sport_id'])
            ->where(function ($query) use ($tenantId): void {
                $query->whereNull('tenant_id')->orWhere('tenant_id', $tenantId);
            })
            ->where(function ($query) use ($field): void {
                $query->where('is_active', true);
                if ($field) {
                    $query->orWhereKey($field->sport_id);
                }
            })
            ->first();
        if (! $sport) {
            $errors['sport_id'] = 'Pilih kategori olahraga aktif yang tersedia untuk tenant ini.';
        }

        $existingFacilityIds = $field?->facilities->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [];
        foreach ($validated['facility_ids'] ?? [] as $index => $facilityId) {
            $facility = Facility::query()
                ->forTenant($tenantId)
                ->whereKey($facilityId)
                ->first();
            if (! $facility || (! $facility->is_active && ! in_array((int) $facilityId, $existingFacilityIds, true))) {
                $errors["facility_ids.{$index}"] = 'Fasilitas tidak tersedia untuk tenant ini.';
            }
        }

        $priceIds = collect($validated['price_rules'])->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
        if ($field && $priceIds !== []) {
            $validPriceCount = FieldPrice::query()
                ->forTenant($tenantId)
                ->where('field_id', $field->id)
                ->whereIn('id', $priceIds)
                ->count();
            if ($validPriceCount !== count(array_unique($priceIds))) {
                $errors['price_rules'] = 'Aturan harga tidak valid untuk lapangan ini.';
            }
        } elseif (! $field && $priceIds !== []) {
            $errors['price_rules'] = 'Lapangan baru tidak dapat menggunakan ID aturan harga yang sudah ada.';
        }

        $photoIds = $validated['remove_photo_ids'] ?? [];
        if ($field && $photoIds !== []) {
            $validPhotoCount = FieldPhoto::query()
                ->forTenant($tenantId)
                ->where('field_id', $field->id)
                ->whereIn('id', $photoIds)
                ->count();
            if ($validPhotoCount !== count(array_unique($photoIds))) {
                $errors['remove_photo_ids'] = 'Foto yang akan dihapus tidak ditemukan pada lapangan ini.';
            }
        } elseif (! $field && $photoIds !== []) {
            $errors['remove_photo_ids'] = 'Lapangan baru belum mempunyai foto yang dapat dihapus.';
        }

        foreach ($validated['price_rules'] as $index => $rule) {
            if (strcmp($rule['start_time'], $rule['end_time']) >= 0) {
                $errors["price_rules.{$index}.end_time"] = 'Jam selesai harus setelah jam mulai.';
            }
            if (
                ! empty($rule['valid_from'])
                && ! empty($rule['valid_until'])
                && $rule['valid_from'] > $rule['valid_until']
            ) {
                $errors["price_rules.{$index}.valid_until"] = 'Tanggal akhir tidak boleh sebelum tanggal mulai.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $validated;
    }
}
