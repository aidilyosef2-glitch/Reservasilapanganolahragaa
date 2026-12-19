<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenantRequest;
use App\Models\Field;
use App\Models\OperatingHour;
use App\Models\ScheduleBlock;
use App\Services\TenantFieldScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TenantScheduleController extends Controller
{
    use ResolvesTenantRequest;

    private const DAYS = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    public function index(Request $request, TenantFieldScheduleService $schedules): View
    {
        $tenant = $this->tenantFromRequest($request);
        Gate::authorize('viewAny', OperatingHour::class);
        $tenantId = (int) $tenant->id;
        $validated = $request->validate([
            'field_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $fields = Field::query()->forTenant($tenantId)->orderBy('name')->get();
        $field = isset($validated['field_id'])
            ? $fields->firstWhere('id', (int) $validated['field_id'])
            : $fields->first();

        if (isset($validated['field_id']) && ! $field) {
            abort(404);
        }

        if ($field) {
            Gate::authorize('view', $field);
        }

        $date = isset($validated['date'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['date'], config('app.timezone'))
            : CarbonImmutable::now(config('app.timezone'))->startOfDay();
        $daySchedule = $field
            ? $schedules->dailySchedule($tenantId, $field, $date)
            : ['hours' => collect(), 'blocks' => collect(), 'reservations' => collect()];

        return view('tenant.schedule.index', [
            'tenant' => $tenant,
            'fields' => $fields,
            'field' => $field,
            'hours' => $field ? $schedules->operatingHours($tenantId, (int) $field->id)->groupBy('day_of_week') : collect(),
            'blocks' => $schedules->paginatedBlocks($tenantId),
            'daySchedule' => $daySchedule,
            'selectedDate' => $date,
            'days' => self::DAYS,
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function updateHours(
        Request $request,
        int $field,
        TenantFieldScheduleService $schedules,
    ): RedirectResponse {
        $tenant = $this->tenantFromRequest($request);
        $record = $this->tenantField((int) $tenant->id, $field);
        Gate::authorize('update', $record);
        $days = $this->validatedDays($request);
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $schedules->saveOperatingHours(
            $tenant,
            $record,
            $days,
            $request->user(),
            $request->ip(),
        );

        return redirect()->route('tenant.schedule.index', [
            'field_id' => $record->id,
            'date' => $validated['date'] ?? now(config('app.timezone'))->format('Y-m-d'),
        ])->with('status', 'Jam operasional berhasil diperbarui.');
    }

    public function storeBlock(Request $request, TenantFieldScheduleService $schedules): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        Gate::authorize('create', ScheduleBlock::class);
        $validated = $this->validatedBlock($request, (int) $tenant->id);

        $block = $schedules->createBlock(
            $tenant,
            $validated,
            $request->user(),
            $request->ip(),
        );

        return $this->scheduleRedirect(
            $request,
            $block->fields->first()?->id,
            $block->starts_at->format('Y-m-d'),
        )->with('status', 'Penutupan atau jadwal maintenance berhasil ditambahkan.');
    }

    public function updateBlock(
        Request $request,
        int $block,
        TenantFieldScheduleService $schedules,
    ): RedirectResponse {
        $tenant = $this->tenantFromRequest($request);
        $record = $schedules->findBlock((int) $tenant->id, $block);
        Gate::authorize('update', $record);
        $validated = $this->validatedBlock($request, (int) $tenant->id);
        $updated = $schedules->updateBlock(
            $tenant,
            $record,
            $validated,
            $request->user(),
            $request->ip(),
        );

        return $this->scheduleRedirect(
            $request,
            $updated->fields->first()?->id,
            $updated->starts_at->format('Y-m-d'),
        )->with('status', 'Penutupan atau jadwal maintenance berhasil diperbarui.');
    }

    public function destroyBlock(
        Request $request,
        int $block,
        TenantFieldScheduleService $schedules,
    ): RedirectResponse {
        $tenant = $this->tenantFromRequest($request);
        $record = $schedules->findBlock((int) $tenant->id, $block);
        Gate::authorize('delete', $record);
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'selected_field_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $schedules->deleteBlock($tenant, $record, $request->user(), $request->ip());

        return $this->scheduleRedirect(
            $request,
            $validated['selected_field_id'] ?? $record->fields->first()?->id,
            $validated['date'] ?? now(config('app.timezone'))->format('Y-m-d'),
        )->with('status', 'Penutupan atau jadwal maintenance berhasil dihapus.');
    }

    public function checkAvailability(
        Request $request,
        int $field,
        TenantFieldScheduleService $schedules,
    ): JsonResponse {
        $tenant = $this->tenantFromRequest($request);
        $record = $this->tenantField((int) $tenant->id, $field);
        Gate::authorize('view', $record);
        $validated = $request->validate([
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i'],
        ]);
        $startsAt = CarbonImmutable::createFromFormat(
            '!Y-m-d\TH:i',
            $validated['starts_at'],
            config('app.timezone'),
        );
        $endsAt = CarbonImmutable::createFromFormat(
            '!Y-m-d\TH:i',
            $validated['ends_at'],
            config('app.timezone'),
        );

        if ($startsAt->greaterThanOrEqualTo($endsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => 'Waktu selesai harus setelah waktu mulai.',
            ]);
        }

        return response()->json([
            'field_id' => $record->id,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt->toIso8601String(),
            'available' => $schedules->isAvailable(
                (int) $tenant->id,
                (int) $record->id,
                $startsAt,
                $endsAt,
            ),
        ]);
    }

    private function tenantField(int $tenantId, int $fieldId): Field
    {
        return Field::query()->forTenant($tenantId)->whereKey($fieldId)->firstOrFail();
    }

    private function validatedDays(Request $request): array
    {
        $validated = $request->validate([
            'days' => ['required', 'array', 'size:7'],
            'days.*' => ['required', 'array'],
            'days.*.is_closed' => ['nullable', 'boolean'],
            'days.*.intervals' => ['nullable', 'array', 'max:8'],
            'days.*.intervals.*' => ['required', 'array'],
            'days.*.intervals.*.open_time' => ['required', 'date_format:H:i'],
            'days.*.intervals.*.close_time' => ['required', 'date_format:H:i'],
        ]);
        $days = $validated['days'];
        $expectedDays = array_keys(self::DAYS);
        $actualDays = array_map('intval', array_keys($days));
        sort($actualDays);

        if ($actualDays !== $expectedDays) {
            throw ValidationException::withMessages([
                'days' => 'Jadwal harus memuat tepat satu konfigurasi untuk setiap hari.',
            ]);
        }

        $errors = [];
        $normalized = [];

        foreach (self::DAYS as $day => $label) {
            $schedule = $days[$day];
            $isClosed = (bool) ($schedule['is_closed'] ?? false);
            $intervals = array_values($schedule['intervals'] ?? []);

            if ($isClosed && $intervals !== []) {
                $errors["days.{$day}.intervals"] = "Hapus interval {$label} atau tandai hari tersebut buka.";
            } elseif (! $isClosed && $intervals === []) {
                $errors["days.{$day}.intervals"] = "Tambahkan minimal satu interval atau tandai {$label} tutup.";
            }

            usort($intervals, fn (array $first, array $second) => strcmp($first['open_time'], $second['open_time']));
            $previousClose = null;
            foreach ($intervals as $index => $interval) {
                if (strcmp($interval['open_time'], $interval['close_time']) >= 0) {
                    $errors["days.{$day}.intervals.{$index}.close_time"] = 'Jam tutup harus setelah jam buka pada hari yang sama.';
                }
                if ($previousClose !== null && strcmp($interval['open_time'], $previousClose) < 0) {
                    $errors["days.{$day}.intervals.{$index}.open_time"] = 'Interval operasional pada hari yang sama tidak boleh bertumpang tindih.';
                }
                $previousClose = $interval['close_time'];
            }

            $normalized[$day] = [
                'is_closed' => $isClosed,
                'intervals' => $isClosed ? [] : $intervals,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }

    private function validatedBlock(Request $request, int $tenantId): array
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in([ScheduleBlock::TYPE_CLOSURE, ScheduleBlock::TYPE_MAINTENANCE])],
            'reason' => ['required', 'string', 'max:1000'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'start_time' => ['nullable', 'required_with:end_time', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_with:start_time', 'date_format:H:i'],
            'apply_to_all_fields' => ['nullable', 'boolean'],
            'field_ids' => ['nullable', 'array', 'max:100'],
            'field_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $fieldIds = array_values(array_unique(array_map('intval', $validated['field_ids'] ?? [])));
        $applyToAll = (bool) ($validated['apply_to_all_fields'] ?? false);

        if ($validated['type'] === ScheduleBlock::TYPE_CLOSURE && $applyToAll) {
            $fieldIds = [];
        } elseif ($validated['type'] === ScheduleBlock::TYPE_CLOSURE && $fieldIds === []) {
            throw ValidationException::withMessages([
                'field_ids' => 'Pilih lapangan terdampak atau tandai penutupan untuk semua lapangan.',
            ]);
        }

        if ($validated['type'] === ScheduleBlock::TYPE_MAINTENANCE && $applyToAll) {
            throw ValidationException::withMessages([
                'field_ids' => 'Jadwal maintenance harus ditujukan ke satu atau beberapa lapangan.',
            ]);
        }

        if ($validated['type'] === ScheduleBlock::TYPE_MAINTENANCE && $fieldIds === []) {
            throw ValidationException::withMessages([
                'field_ids' => 'Pilih minimal satu lapangan untuk jadwal maintenance.',
            ]);
        }

        if ($fieldIds !== []) {
            $validFieldCount = Field::query()
                ->forTenant($tenantId)
                ->whereIn('id', $fieldIds)
                ->count();

            if ($validFieldCount !== count($fieldIds)) {
                throw ValidationException::withMessages([
                    'field_ids' => 'Pilih lapangan aktif milik tenant ini saja.',
                ]);
            }
        }

        $timezone = config('app.timezone');
        $startsAt = isset($validated['start_time'])
            ? CarbonImmutable::createFromFormat(
                '!Y-m-d H:i',
                $validated['start_date'].' '.$validated['start_time'],
                $timezone,
            )
            : CarbonImmutable::createFromFormat('!Y-m-d', $validated['start_date'], $timezone)->startOfDay();
        $endsAt = isset($validated['end_time'])
            ? CarbonImmutable::createFromFormat(
                '!Y-m-d H:i',
                $validated['end_date'].' '.$validated['end_time'],
                $timezone,
            )
            : CarbonImmutable::createFromFormat('!Y-m-d', $validated['end_date'], $timezone)->endOfDay();

        if ($startsAt->greaterThanOrEqualTo($endsAt)) {
            throw ValidationException::withMessages([
                'end_time' => 'Tanggal dan jam selesai harus setelah tanggal dan jam mulai.',
            ]);
        }

        return [
            'type' => $validated['type'],
            'reason' => $validated['reason'],
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'field_ids' => $fieldIds,
        ];
    }

    private function scheduleRedirect(Request $request, ?int $fieldId, string $date): RedirectResponse
    {
        $selectedFieldId = $fieldId ?: $request->integer('selected_field_id');
        $parameters = ['date' => $date];
        if ($selectedFieldId > 0) {
            $parameters['field_id'] = $selectedFieldId;
        }

        return redirect()->route('tenant.schedule.index', $parameters);
    }
}
