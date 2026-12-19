<?php

namespace App\Services;

use App\Models\Field;
use App\Models\FieldPrice;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ReservationPricingService
{
    public function quote(Field $field, CarbonImmutable $startsAt, CarbonImmutable $endsAt): array
    {
        if ($startsAt->greaterThanOrEqualTo($endsAt) || $startsAt->toDateString() !== $endsAt->toDateString()) {
            throw ValidationException::withMessages([
                'start_time' => 'Reservasi harus memiliki waktu yang valid dalam satu hari operasional.',
            ]);
        }

        $tenantId = (int) $field->tenant_id;
        $date = $startsAt->format('Y-m-d');
        $rules = FieldPrice::query()
            ->forTenant($tenantId)
            ->where('field_id', $field->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->filter(fn (FieldPrice $rule): bool => $this->matchesDateAndDay($rule, $startsAt));

        if ($rules->isEmpty()) {
            throw ValidationException::withMessages([
                'start_time' => 'Lapangan belum memiliki aturan harga aktif untuk tanggal tersebut.',
            ]);
        }

        $boundaries = [$startsAt->getTimestamp() => $startsAt, $endsAt->getTimestamp() => $endsAt];
        foreach ($rules as $rule) {
            $ruleStart = $startsAt->startOfDay()->setTimeFromTimeString((string) $rule->start_time);
            $ruleEnd = $startsAt->startOfDay()->setTimeFromTimeString((string) $rule->end_time);
            if ($ruleStart->greaterThan($startsAt) && $ruleStart->lessThan($endsAt)) {
                $boundaries[$ruleStart->getTimestamp()] = $ruleStart;
            }
            if ($ruleEnd->greaterThan($startsAt) && $ruleEnd->lessThan($endsAt)) {
                $boundaries[$ruleEnd->getTimestamp()] = $ruleEnd;
            }
        }

        ksort($boundaries);
        $segments = array_values($boundaries);
        $lines = [];
        $subtotalCents = 0;
        $durationMinutes = (int) (($endsAt->getTimestamp() - $startsAt->getTimestamp()) / 60);
        if ($durationMinutes <= 0) {
            throw ValidationException::withMessages([
                'duration_minutes' => 'Durasi pemesanan harus minimal satu menit.',
            ]);
        }

        for ($index = 0; $index < count($segments) - 1; $index++) {
            $segmentStart = $segments[$index];
            $segmentEnd = $segments[$index + 1];
            $segmentMinutes = (int) (($segmentEnd->getTimestamp() - $segmentStart->getTimestamp()) / 60);
            $matchingRules = $rules->filter(function (FieldPrice $rule) use ($startsAt, $segmentStart, $segmentEnd): bool {
                $ruleStart = $startsAt->startOfDay()->setTimeFromTimeString((string) $rule->start_time);
                $ruleEnd = $startsAt->startOfDay()->setTimeFromTimeString((string) $rule->end_time);

                return $ruleStart->lessThanOrEqualTo($segmentStart)
                    && $ruleEnd->greaterThanOrEqualTo($segmentEnd);
            });

            if ($matchingRules->isEmpty()) {
                throw ValidationException::withMessages([
                    'start_time' => 'Tidak ada harga aktif yang mencakup seluruh waktu pemesanan.',
                ]);
            }

            $highestPriority = $matchingRules->max(fn (FieldPrice $rule): int => $this->priority($rule));
            $selectedRules = $matchingRules
                ->filter(fn (FieldPrice $rule): bool => $this->priority($rule) === $highestPriority)
                ->values();
            $selectedPrices = $selectedRules
                ->map(fn (FieldPrice $rule): int => $this->toCents((string) $rule->price))
                ->unique()
                ->values();

            if ($selectedPrices->count() > 1) {
                throw ValidationException::withMessages([
                    'start_time' => 'Aturan harga lapangan tumpang tindih dan memiliki tarif berbeda. Minta admin memperbaiki aturan harga.',
                ]);
            }

            $unitPriceCents = (int) $selectedPrices->first();
            $lineCents = intdiv(($unitPriceCents * $segmentMinutes) + 30, 60);
            $subtotalCents += $lineCents;
            $selectedRule = $selectedRules->first();

            $lines[] = [
                'starts_at' => $segmentStart->format('Y-m-d H:i:s'),
                'ends_at' => $segmentEnd->format('Y-m-d H:i:s'),
                'duration_minutes' => $segmentMinutes,
                'pricing_rule_id' => $selectedRule->id,
                'pricing_type' => $selectedRule->pricing_type,
                'unit_price_per_hour' => $this->fromCents($unitPriceCents),
                'amount' => $this->fromCents($lineCents),
            ];
        }

        $discountCents = 0;
        $totalCents = $subtotalCents - $discountCents;
        $averageUnitPriceCents = intdiv(($subtotalCents * 60) + intdiv($durationMinutes, 2), $durationMinutes);

        return [
            'currency' => 'IDR',
            'timezone' => config('app.timezone'),
            'field_id' => (int) $field->id,
            'date' => $date,
            'starts_at' => $startsAt->format('Y-m-d H:i:s'),
            'ends_at' => $endsAt->format('Y-m-d H:i:s'),
            'duration_minutes' => $durationMinutes,
            'lines' => $lines,
            'unit_price' => $this->fromCents($averageUnitPriceCents),
            'subtotal' => $this->fromCents($subtotalCents),
            'discount' => $this->fromCents($discountCents),
            'total' => $this->fromCents($totalCents),
            'subtotal_cents' => $subtotalCents,
            'total_cents' => $totalCents,
        ];
    }

    private function matchesDateAndDay(FieldPrice $rule, CarbonImmutable $startsAt): bool
    {
        $date = $startsAt->format('Y-m-d');
        if (
            ($rule->valid_from && $date < $rule->valid_from)
            || ($rule->valid_until && $date > $rule->valid_until)
            || ($rule->day_of_week !== null && (int) $rule->day_of_week !== $startsAt->dayOfWeek)
        ) {
            return false;
        }

        return match ($rule->pricing_type) {
            'weekday' => $startsAt->dayOfWeek >= 1 && $startsAt->dayOfWeek <= 5,
            'weekend' => $startsAt->dayOfWeek === 0 || $startsAt->dayOfWeek === 6,
            'hourly', 'specific_time' => true,
            default => false,
        };
    }

    private function priority(FieldPrice $rule): int
    {
        $typePriority = match ($rule->pricing_type) {
            'specific_time' => 3,
            'weekday', 'weekend' => 2,
            'hourly' => 1,
            default => 0,
        };

        return ($typePriority * 10) + ($rule->day_of_week === null ? 0 : 1);
    }

    private function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function fromCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}
