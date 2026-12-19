<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Field;
use App\Models\OperatingHour;
use App\Models\ReservationDetail;
use App\Models\ScheduleBlock;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantFieldScheduleService
{
    private const NON_BLOCKING_RESERVATION_STATUSES = [
        'cancelled',
        'canceled',
        'cancelled_by_customer',
        'cancelled_by_admin',
        'rejected',
        'expired',
    ];

    public function operatingHours(int $tenantId, int $fieldId): Collection
    {
        return OperatingHour::query()
            ->forTenant($tenantId)
            ->where('field_id', $fieldId)
            ->orderBy('day_of_week')
            ->orderBy('open_time')
            ->get();
    }

    public function availableStartTimes(
        int $tenantId,
        int $fieldId,
        CarbonImmutable $date,
        int $durationMinutes,
        int $stepMinutes,
    ): array {
        if ($durationMinutes <= 0 || $stepMinutes <= 0) {
            return [];
        }

        $field = Field::query()
            ->forTenant($tenantId)
            ->whereKey($fieldId)
            ->whereIn('status', ['available', 'active'])
            ->first();

        if (
            ! $field
            || ! Tenant::query()->whereKey($tenantId)->where('status', 'active')->exists()
            || ! Venue::query()
                ->forTenant($tenantId)
                ->whereKey($field->venue_id)
                ->where('status', 'active')
                ->exists()
        ) {
            return [];
        }

        $dayStart = $date->startOfDay();
        $dayEnd = $date->endOfDay();
        $hours = OperatingHour::query()
            ->forTenant($tenantId)
            ->where('field_id', $fieldId)
            ->where('day_of_week', $date->dayOfWeek)
            ->where('is_closed', false)
            ->orderBy('open_time')
            ->get();
        $blocks = $this->blocksForField($tenantId, $fieldId)
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $dayStart)
            ->get();
        $reservations = $this->reservationDetailsForField($tenantId, $fieldId)
            ->where('start_datetime', '<', $dayEnd)
            ->where('end_datetime', '>', $dayStart)
            ->whereHas('reservation', fn (Builder $query) => $this->blockingReservations($query, $tenantId))
            ->get();
        $now = CarbonImmutable::now(config('app.timezone'));
        $availableTimes = [];

        foreach ($hours as $hour) {
            $opening = CarbonImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $date->format('Y-m-d').' '.substr((string) $hour->open_time, 0, 8),
                config('app.timezone'),
            );
            $closing = CarbonImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $date->format('Y-m-d').' '.substr((string) $hour->close_time, 0, 8),
                config('app.timezone'),
            );

            for (
                $start = $opening;
                $start->addMinutes($durationMinutes)->lessThanOrEqualTo($closing);
                $start = $start->addMinutes($stepMinutes)
            ) {
                $end = $start->addMinutes($durationMinutes);
                if ($start->lessThanOrEqualTo($now)) {
                    continue;
                }

                $overlapsBlock = $blocks->contains(
                    fn (ScheduleBlock $block): bool => $block->starts_at->lessThan($end)
                        && $block->ends_at->greaterThan($start),
                );
                $overlapsReservation = $reservations->contains(
                    fn (ReservationDetail $reservation): bool => $reservation->start_datetime->lessThan($end)
                        && $reservation->end_datetime->greaterThan($start),
                );

                if (! $overlapsBlock && ! $overlapsReservation) {
                    $availableTimes[] = $start->format('H:i');
                }
            }
        }

        return array_values(array_unique($availableTimes));
    }

    public function saveOperatingHours(
        Tenant $tenant,
        Field $field,
        array $days,
        User $actor,
        ?string $ipAddress,
    ): void {
        $tenantId = (int) $tenant->id;

        DB::transaction(function () use ($tenantId, $field, $days, $actor, $ipAddress): void {
            OperatingHour::query()
                ->forTenant($tenantId)
                ->where('field_id', $field->id)
                ->delete();

            foreach ($days as $day => $schedule) {
                if ($schedule['is_closed']) {
                    OperatingHour::query()->create([
                        'tenant_id' => $tenantId,
                        'field_id' => $field->id,
                        'day_of_week' => $day,
                        'open_time' => '00:00:00',
                        'close_time' => '00:00:00',
                        'is_closed' => true,
                    ]);

                    continue;
                }

                foreach ($schedule['intervals'] as $interval) {
                    OperatingHour::query()->create([
                        'tenant_id' => $tenantId,
                        'field_id' => $field->id,
                        'day_of_week' => $day,
                        'open_time' => $interval['open_time'],
                        'close_time' => $interval['close_time'],
                        'is_closed' => false,
                    ]);
                }
            }

            $this->recordActivity(
                $tenantId,
                $actor,
                OperatingHour::class,
                $field->id,
                'schedule.hours.updated',
                $ipAddress,
            );
        });
    }

    public function paginatedBlocks(int $tenantId): LengthAwarePaginator
    {
        return ScheduleBlock::query()
            ->forTenant($tenantId)
            ->with('fields')
            ->orderByDesc('starts_at')
            ->paginate(12)
            ->withQueryString();
    }

    public function findBlock(int $tenantId, int $blockId): ScheduleBlock
    {
        return ScheduleBlock::query()
            ->forTenant($tenantId)
            ->with('fields')
            ->whereKey($blockId)
            ->firstOrFail();
    }

    public function createBlock(
        Tenant $tenant,
        array $data,
        User $actor,
        ?string $ipAddress,
    ): ScheduleBlock {
        $tenantId = (int) $tenant->id;
        $fieldIds = array_values(array_unique(array_map('intval', $data['field_ids'])));
        $startsAt = $data['starts_at'];
        $endsAt = $data['ends_at'];

        $this->assertNoReservationConflicts($tenantId, $fieldIds, $startsAt, $endsAt);

        return DB::transaction(function () use (
            $tenantId,
            $data,
            $fieldIds,
            $startsAt,
            $endsAt,
            $actor,
            $ipAddress,
        ): ScheduleBlock {
            $block = ScheduleBlock::query()->create([
                'tenant_id' => $tenantId,
                'type' => $data['type'],
                'reason' => $data['reason'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by' => $actor->id,
            ]);
            $this->syncFields($tenantId, $block, $fieldIds);
            $this->recordActivity(
                $tenantId,
                $actor,
                ScheduleBlock::class,
                $block->id,
                'schedule.block.created',
                $ipAddress,
                ['type' => $block->type, 'field_ids' => $fieldIds],
            );

            return $block->fresh('fields');
        });
    }

    public function updateBlock(
        Tenant $tenant,
        ScheduleBlock $block,
        array $data,
        User $actor,
        ?string $ipAddress,
    ): ScheduleBlock {
        $tenantId = (int) $tenant->id;
        $fieldIds = array_values(array_unique(array_map('intval', $data['field_ids'])));
        $startsAt = $data['starts_at'];
        $endsAt = $data['ends_at'];

        $this->assertNoReservationConflicts($tenantId, $fieldIds, $startsAt, $endsAt);

        return DB::transaction(function () use (
            $tenantId,
            $block,
            $data,
            $fieldIds,
            $startsAt,
            $endsAt,
            $actor,
            $ipAddress,
        ): ScheduleBlock {
            $block->update([
                'type' => $data['type'],
                'reason' => $data['reason'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);
            $this->syncFields($tenantId, $block, $fieldIds);
            $this->recordActivity(
                $tenantId,
                $actor,
                ScheduleBlock::class,
                $block->id,
                'schedule.block.updated',
                $ipAddress,
                ['type' => $block->type, 'field_ids' => $fieldIds],
            );

            return $block->fresh('fields');
        });
    }

    public function deleteBlock(
        Tenant $tenant,
        ScheduleBlock $block,
        User $actor,
        ?string $ipAddress,
    ): void {
        $tenantId = (int) $tenant->id;

        DB::transaction(function () use ($tenantId, $block, $actor, $ipAddress): void {
            $this->recordActivity(
                $tenantId,
                $actor,
                ScheduleBlock::class,
                $block->id,
                'schedule.block.deleted',
                $ipAddress,
                ['type' => $block->type],
            );
            DB::table('schedule_block_fields')
                ->where('tenant_id', $tenantId)
                ->where('schedule_block_id', $block->id)
                ->delete();
            $block->delete();
        });
    }

    public function dailySchedule(int $tenantId, Field $field, CarbonImmutable $date): array
    {
        $dayStart = $date->startOfDay();
        $dayEnd = $date->endOfDay();
        $dayOfWeek = $date->dayOfWeek;

        $hours = OperatingHour::query()
            ->forTenant($tenantId)
            ->where('field_id', $field->id)
            ->where('day_of_week', $dayOfWeek)
            ->orderBy('open_time')
            ->get();

        $blocks = $this->blocksForField($tenantId, (int) $field->id)
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $dayStart)
            ->orderBy('starts_at')
            ->get();

        $reservations = $this->reservationDetailsForField($tenantId, (int) $field->id)
            ->where('start_datetime', '<', $dayEnd)
            ->where('end_datetime', '>', $dayStart)
            ->whereHas('reservation', fn (Builder $query) => $this->blockingReservations($query, $tenantId))
            ->with('reservation.customer')
            ->orderBy('start_datetime')
            ->get();

        return [
            'hours' => $hours,
            'blocks' => $blocks,
            'reservations' => $reservations,
        ];
    }

    public function isAvailable(
        int $tenantId,
        int $fieldId,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
    ): bool {
        if ($startsAt->greaterThanOrEqualTo($endsAt)) {
            return false;
        }

        $tenantIsActive = Tenant::query()
            ->whereKey($tenantId)
            ->where('status', 'active')
            ->exists();
        if (! $tenantIsActive) {
            return false;
        }

        $field = Field::query()
            ->forTenant($tenantId)
            ->whereKey($fieldId)
            ->whereIn('status', ['available', 'active'])
            ->first();
        if (
            ! $field
            || ! Venue::query()
                ->forTenant($tenantId)
                ->whereKey($field->venue_id)
                ->where('status', 'active')
                ->exists()
        ) {
            return false;
        }

        if (! $this->isWithinOperatingHours($tenantId, $fieldId, $startsAt, $endsAt)) {
            return false;
        }

        $hasScheduleBlock = $this->blocksForField($tenantId, $fieldId)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();
        if ($hasScheduleBlock) {
            return false;
        }

        return ! $this->reservationDetailsForField($tenantId, $fieldId)
            ->where('start_datetime', '<', $endsAt)
            ->where('end_datetime', '>', $startsAt)
            ->whereHas('reservation', fn (Builder $query) => $this->blockingReservations($query, $tenantId))
            ->exists();
    }

    private function isWithinOperatingHours(
        int $tenantId,
        int $fieldId,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
    ): bool {
        $currentDay = $startsAt->startOfDay();

        while ($currentDay->lessThan($endsAt)) {
            $nextDay = $currentDay->addDay();
            $segmentStart = $startsAt->greaterThan($currentDay) ? $startsAt : $currentDay;
            $segmentEnd = $endsAt->lessThan($nextDay) ? $endsAt : $nextDay;
            $requiredOpen = $segmentStart->format('H:i:s');
            $requiredClose = $segmentEnd->equalTo($nextDay)
                ? '24:00:00'
                : $segmentEnd->format('H:i:s');

            $intervals = OperatingHour::query()
                ->forTenant($tenantId)
                ->where('field_id', $fieldId)
                ->where('day_of_week', $currentDay->dayOfWeek)
                ->where('is_closed', false)
                ->orderBy('open_time')
                ->get();

            $coveredUntil = $requiredOpen;
            foreach ($intervals as $interval) {
                $open = (string) $interval->open_time;
                $close = (string) $interval->close_time;

                if ($close <= $coveredUntil) {
                    continue;
                }
                if ($open > $coveredUntil) {
                    break;
                }

                $coveredUntil = $close;
                if ($coveredUntil >= $requiredClose) {
                    break;
                }
            }

            if ($coveredUntil < $requiredClose) {
                return false;
            }

            $currentDay = $nextDay;
        }

        return true;
    }

    private function blocksForField(int $tenantId, int $fieldId): Builder
    {
        return ScheduleBlock::query()
            ->forTenant($tenantId)
            ->where(function (Builder $query) use ($tenantId, $fieldId): void {
                $query->whereNotExists(function (QueryBuilder $fields) use ($tenantId): void {
                    $fields->selectRaw('1')
                        ->from('schedule_block_fields')
                        ->whereColumn('schedule_block_fields.schedule_block_id', 'schedule_blocks.id')
                        ->where('schedule_block_fields.tenant_id', $tenantId);
                })->orWhereExists(function (QueryBuilder $fields) use ($tenantId, $fieldId): void {
                    $fields->selectRaw('1')
                        ->from('schedule_block_fields')
                        ->whereColumn('schedule_block_fields.schedule_block_id', 'schedule_blocks.id')
                        ->where('schedule_block_fields.tenant_id', $tenantId)
                        ->where('schedule_block_fields.field_id', $fieldId);
                });
            });
    }

    private function reservationDetailsForField(int $tenantId, int $fieldId): Builder
    {
        return ReservationDetail::query()
            ->forTenant($tenantId)
            ->where('field_id', $fieldId);
    }

    private function blockingReservations(Builder $query, int $tenantId): Builder
    {
        return $query->forTenant($tenantId)
            ->whereNotIn('status', self::NON_BLOCKING_RESERVATION_STATUSES)
            ->where(function (Builder $reservations): void {
                $reservations->where('status', '!=', 'pending_payment')
                    ->orWhereNull('hold_expires_at')
                    ->orWhere('hold_expires_at', '>', now());
            });
    }

    private function assertNoReservationConflicts(
        int $tenantId,
        array $fieldIds,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
    ): void {
        $query = ReservationDetail::query()
            ->forTenant($tenantId)
            ->where('start_datetime', '<', $endsAt)
            ->where('end_datetime', '>', $startsAt)
            ->whereHas('reservation', fn (Builder $reservations) => $this->blockingReservations($reservations, $tenantId));

        if ($fieldIds !== []) {
            $query->whereIn('field_id', $fieldIds);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'starts_at' => 'Jadwal tidak dapat disimpan karena bertabrakan dengan reservasi aktif. Atur ulang reservasi terlebih dahulu.',
            ]);
        }
    }

    private function syncFields(int $tenantId, ScheduleBlock $block, array $fieldIds): void
    {
        DB::table('schedule_block_fields')
            ->where('tenant_id', $tenantId)
            ->where('schedule_block_id', $block->id)
            ->delete();

        $timestamp = now();
        foreach ($fieldIds as $fieldId) {
            DB::table('schedule_block_fields')->insert([
                'tenant_id' => $tenantId,
                'schedule_block_id' => $block->id,
                'field_id' => $fieldId,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }
    }

    private function recordActivity(
        int $tenantId,
        User $actor,
        string $entityType,
        int $entityId,
        string $action,
        ?string $ipAddress,
        array $metadata = [],
    ): void {
        AuditLog::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $actor->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'metadata' => $metadata,
            'ip_address' => $ipAddress,
        ]);
    }
}
