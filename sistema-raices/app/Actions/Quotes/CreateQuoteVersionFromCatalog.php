<?php

namespace App\Actions\Quotes;

use App\Models\EventType;
use App\Models\PackageService;
use App\Models\Quote;
use App\Models\QuoteVersion;
use App\Models\Service;
use App\Models\ServiceRate;
use App\Support\Quotes\AttendeeRules;
use App\Support\Quotes\WeekdayPromotion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateQuoteVersionFromCatalog
{
    public function duplicateVersion(Quote $quote, array $data): QuoteVersion
    {
        $reason = trim((string) ($data['reason'] ?? ''));
        $lines = collect($data['lines'] ?? []);
        $adjustmentType = $data['adjustment_type'] ?? null;
        $adjustmentAmount = round((float) ($data['adjustment_amount'] ?? 0), 2);
        $adjustmentReason = trim((string) ($data['adjustment_reason'] ?? ''));
        $promotionPercent = filled($data['promotion_percent'] ?? null) ? (float) $data['promotion_percent'] : null;

        if ($reason === '' || $lines->isEmpty()) {
            throw ValidationException::withMessages([
                'data.reason' => 'Indica el motivo y conserva al menos un concepto en la nueva versión.',
            ]);
        }

        if ($adjustmentAmount !== 0.0 && (! in_array($adjustmentType, ['descuento', 'recargo', 'correccion'], true) || $adjustmentReason === '')) {
            throw ValidationException::withMessages([
                'data.adjustment_reason' => 'Indica el tipo y el motivo de cualquier ajuste autorizado.',
            ]);
        }

        if ($adjustmentAmount < 0 && $adjustmentType !== 'correccion') {
            throw ValidationException::withMessages([
                'data.adjustment_amount' => 'Solo una corrección puede tener importe negativo.',
            ]);
        }

        return DB::transaction(function () use ($quote, $reason, $lines, $adjustmentType, $adjustmentAmount, $adjustmentReason, $promotionPercent): QuoteVersion {
            $lockedQuote = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            $source = $lockedQuote->versions()->with('lines')->orderByDesc('version_number')->first();

            if (! $source) {
                throw ValidationException::withMessages([
                    'data.quote_id' => 'La cotización todavía no tiene una versión que se pueda conservar.',
                ]);
            }

            $version = $lockedQuote->versions()->create([
                'package_id' => $source->package_id,
                'reason' => $reason,
                'currency_code' => $source->currency_code,
                'advance_percent' => $source->advance_percent,
                'event_type_name_snapshot' => $source->event_type_name_snapshot,
                'event_date_snapshot' => $source->event_date_snapshot,
                'venue_configuration_name_snapshot' => $source->venue_configuration_name_snapshot,
                'total_attendees_snapshot' => $source->total_attendees_snapshot,
                'adult_count_snapshot' => $source->adult_count_snapshot,
                'child_count_snapshot' => $source->child_count_snapshot,
            ]);

            foreach ($lines as $index => $line) {
                $quantity = (float) ($line['quantity'] ?? 0);
                $unitPrice = (float) ($line['internal_unit_price'] ?? 0);

                if ($quantity <= 0 || $unitPrice < 0) {
                    throw ValidationException::withMessages([
                        'data.lines' => 'Cada concepto debe tener cantidad mayor a cero y precio unitario no negativo.',
                    ]);
                }

                $version->lines()->create([
                    'service_id' => filled($line['service_id'] ?? null) ? (int) $line['service_id'] : null,
                    'description_snapshot' => trim((string) ($line['description_snapshot'] ?? '')),
                    'quantity' => $quantity,
                    'internal_unit_price' => $unitPrice,
                    'line_discount' => (float) ($line['line_discount'] ?? 0),
                    'display_quantity_to_customer' => (bool) ($line['display_quantity_to_customer'] ?? true),
                    'sort_order' => (int) ($line['sort_order'] ?? $index),
                ]);
            }

            if ($promotionPercent !== null) {
                $this->applyWeekdayPromotion($version, $promotionPercent, $lockedQuote->event_date?->toDateString());
            }

            if ($adjustmentAmount !== 0.0) {
                $version->adjustments()->create([
                    'adjustment_type' => $adjustmentType,
                    'reason' => $adjustmentReason,
                    'amount' => $adjustmentAmount,
                    'authorized_by' => auth()->id(),
                    'applied_at' => now(),
                ]);
            }

            return $version->refresh();
        });
    }

    public function requiresAdultChildDistribution(?int $eventTypeId): bool
    {
        if (! $eventTypeId) {
            return false;
        }

        $eventName = EventType::query()->whereKey($eventTypeId)->value('name');

        return AttendeeRules::usesAdultChildDistribution($eventName);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function optionalServiceOptions(?int $packageId, ?int $eventTypeId, ?string $eventDate): array
    {
        if (! $packageId || ! $eventTypeId) {
            return [];
        }

        $usesAdultChildDistribution = $this->requiresAdultChildDistribution($eventTypeId);

        return $this->applicablePackageServices($packageId, $eventTypeId)
            ->filter(fn (PackageService $item): bool => $item->is_optional)
            ->filter(fn (PackageService $item): bool => $this->rateFor(
                $item->service,
                $packageId,
                $eventTypeId,
                $eventDate ?? now()->toDateString(),
            ) !== null)
            ->groupBy(fn (PackageService $item): string => $this->categoryLabel($item->service->category, $usesAdultChildDistribution))
            ->map(fn (Collection $items): array => $items->mapWithKeys(fn (PackageService $item): array => [
                $item->service_id => $item->service->name.' ('.$item->service->unit_label.')',
            ])->all())
            ->all();
    }

    public function create(array $data): Quote
    {
        $packageId = (int) ($data['package_id'] ?? 0);
        $eventTypeId = (int) ($data['event_type_id'] ?? 0);
        $advancePercent = (float) ($data['advance_percent'] ?? 0);
        $promotionPercent = filled($data['promotion_percent'] ?? null) ? (float) $data['promotion_percent'] : null;
        $totalAttendees = (int) ($data['total_attendees'] ?? 0);
        $usesAdultChildDistribution = $this->requiresAdultChildDistribution($eventTypeId);
        $selectedServiceIds = collect($data['selected_service_ids'] ?? [])
            ->map(fn (mixed $serviceId): int => (int) $serviceId)
            ->unique()
            ->values();

        if ($advancePercent < 10 || $advancePercent > 30) {
            throw ValidationException::withMessages([
                'data.advance_percent' => 'El adelanto debe estar entre 10% y 30%.',
            ]);
        }

        app(WeekdayPromotion::class)->validate($promotionPercent, filled($data['event_date'] ?? null) ? (string) $data['event_date'] : null);

        if ($usesAdultChildDistribution
            && (int) ($data['adult_count'] ?? 0) + (int) ($data['child_count'] ?? 0) !== $totalAttendees) {
            throw ValidationException::withMessages([
                'data.total_attendees' => 'La suma de adultos y niños debe coincidir con el total de asistentes.',
            ]);
        }

        if (! $usesAdultChildDistribution) {
            $data['adult_count'] = 0;
            $data['child_count'] = 0;
        }

        $items = $this->applicablePackageServices($packageId, $eventTypeId);

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'data.package_id' => 'No hay servicios vigentes para ese paquete y tipo de evento.',
            ]);
        }

        $optionalIds = $items->filter(fn (PackageService $item): bool => $item->is_optional)
            ->pluck('service_id')->map(fn (mixed $id): int => (int) $id);

        if ($selectedServiceIds->diff($optionalIds)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'data.selected_service_ids' => 'Hay servicios seleccionados que no pertenecen al paquete o tipo de evento.',
            ]);
        }

        $selectedItems = $items->filter(fn (PackageService $item): bool => ! $item->is_optional || $selectedServiceIds->contains((int) $item->service_id)
        );

        $selectedItems = $this->removeReplacedServices($selectedItems);
        $this->validateMenuSelections(
            $items,
            $selectedItems,
            (int) ($data['child_count'] ?? 0),
            $usesAdultChildDistribution,
        );

        unset($data['package_id'], $data['advance_percent'], $data['selected_service_ids'], $data['promotion_percent']);

        return DB::transaction(function () use ($data, $packageId, $eventTypeId, $advancePercent, $selectedItems, $promotionPercent): Quote {
            $quote = Quote::query()->create($data);

            $version = $this->createCatalogVersion($quote, $packageId, $eventTypeId, $advancePercent, $selectedItems);
            if ($promotionPercent !== null) {
                $this->applyWeekdayPromotion($version, $promotionPercent, $quote->event_date?->toDateString());
            }

            return $quote;
        });
    }

    public function createVersion(Quote $quote, array $data): QuoteVersion
    {
        $quote->loadMissing(['eventType', 'venueConfiguration']);

        $packageId = (int) ($data['package_id'] ?? 0);
        $eventTypeId = (int) ($quote->event_type_id ?? 0);
        $advancePercent = (float) ($data['advance_percent'] ?? 0);
        $promotionPercent = filled($data['promotion_percent'] ?? null) ? (float) $data['promotion_percent'] : null;
        $selectedServiceIds = collect($data['selected_service_ids'] ?? [])
            ->map(fn (mixed $serviceId): int => (int) $serviceId)
            ->unique()
            ->values();
        $usesAdultChildDistribution = AttendeeRules::usesAdultChildDistribution($quote->eventType?->name);
        $adjustmentType = $data['adjustment_type'] ?? null;
        $adjustmentAmount = round((float) ($data['adjustment_amount'] ?? 0), 2);
        $adjustmentReason = trim((string) ($data['adjustment_reason'] ?? ''));

        if ($advancePercent < 10 || $advancePercent > 30) {
            throw ValidationException::withMessages([
                'data.advance_percent' => 'El adelanto debe estar entre 10% y 30%.',
            ]);
        }

        app(WeekdayPromotion::class)->validate($promotionPercent, $quote->event_date?->toDateString());

        if ($adjustmentAmount !== 0.0 && (! in_array($adjustmentType, ['descuento', 'recargo', 'correccion'], true) || $adjustmentReason === '')) {
            throw ValidationException::withMessages([
                'data.adjustment_reason' => 'Indica el tipo y el motivo de cualquier ajuste autorizado.',
            ]);
        }

        if ($adjustmentAmount < 0 && $adjustmentType !== 'correccion') {
            throw ValidationException::withMessages([
                'data.adjustment_amount' => 'Solo una corrección puede tener importe negativo.',
            ]);
        }

        $items = $this->applicablePackageServices($packageId, $eventTypeId);

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'data.package_id' => 'No hay servicios vigentes para ese paquete y tipo de evento.',
            ]);
        }

        $optionalIds = $items->filter(fn (PackageService $item): bool => $item->is_optional)
            ->pluck('service_id')->map(fn (mixed $id): int => (int) $id);

        if ($selectedServiceIds->diff($optionalIds)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'data.selected_service_ids' => 'Hay servicios seleccionados que no pertenecen al paquete o tipo de evento.',
            ]);
        }

        $selectedItems = $items->filter(fn (PackageService $item): bool => ! $item->is_optional || $selectedServiceIds->contains((int) $item->service_id));
        $selectedItems = $this->removeReplacedServices($selectedItems);
        $childCount = $usesAdultChildDistribution ? (int) $quote->child_count : 0;
        $this->validateMenuSelections($items, $selectedItems, $childCount, $usesAdultChildDistribution);

        return DB::transaction(function () use ($quote, $packageId, $eventTypeId, $advancePercent, $selectedItems, $data, $adjustmentType, $adjustmentAmount, $adjustmentReason, $promotionPercent): QuoteVersion {
            $lockedQuote = Quote::query()->with(['eventType', 'venueConfiguration'])->lockForUpdate()->findOrFail($quote->id);

            $version = $this->createCatalogVersion(
                $lockedQuote,
                $packageId,
                $eventTypeId,
                $advancePercent,
                $selectedItems,
                filled($data['reason'] ?? null) ? trim((string) $data['reason']) : 'Nueva versión desde el catálogo',
            );

            if ($promotionPercent !== null) {
                $this->applyWeekdayPromotion($version, $promotionPercent, $lockedQuote->event_date?->toDateString());
            }

            if ($adjustmentAmount !== 0.0) {
                $version->adjustments()->create([
                    'adjustment_type' => $adjustmentType,
                    'reason' => $adjustmentReason,
                    'amount' => $adjustmentAmount,
                    'authorized_by' => auth()->id(),
                    'applied_at' => now(),
                ]);
            }

            return $version->refresh();
        });
    }

    /**
     * @param  Collection<int, PackageService>  $selectedItems
     */
    private function createCatalogVersion(
        Quote $quote,
        int $packageId,
        int $eventTypeId,
        float $advancePercent,
        Collection $selectedItems,
        ?string $reason = null,
    ): QuoteVersion {
        $quote->loadMissing(['eventType', 'venueConfiguration']);

        $version = $quote->versions()->create([
            'package_id' => $packageId,
            'reason' => $reason,
            'currency_code' => 'PEN',
            'advance_percent' => $advancePercent,
            'event_type_name_snapshot' => $quote->eventType?->name,
            'event_date_snapshot' => $quote->event_date?->toDateString(),
            'venue_configuration_name_snapshot' => $quote->venueConfiguration?->name,
            'total_attendees_snapshot' => $quote->total_attendees,
            'adult_count_snapshot' => $quote->adult_count,
            'child_count_snapshot' => $quote->child_count,
        ]);

        foreach ($selectedItems as $item) {
            $rate = $this->rateFor($item->service, $packageId, $eventTypeId, $quote->event_date->toDateString());

            if (! $rate) {
                throw ValidationException::withMessages([
                    'data.package_id' => 'Falta una tarifa vigente para '.$item->service->name.'. Revisa el catálogo antes de crear la cotización.',
                ]);
            }

            $quantity = $this->quantityFor($item, $quote);

            if ($quantity <= 0) {
                continue;
            }

            $version->lines()->create([
                'service_id' => $item->service_id,
                'description_snapshot' => $item->service->name,
                'quantity' => $quantity,
                'internal_unit_price' => $rate->amount,
                'line_discount' => 0,
                'display_quantity_to_customer' => $item->display_quantity,
                'sort_order' => $item->sort_order,
            ]);
        }

        return $version->refresh();
    }

    private function applyWeekdayPromotion(QuoteVersion $version, float $percent, ?string $eventDate): void
    {
        $promotion = app(WeekdayPromotion::class);
        $promotion->validate($percent, $eventDate);
        $version->load('lines');
        $base = max(0, round($version->lines->sum(fn ($line): float => (float) $line->quantity * (float) $line->internal_unit_price - (float) $line->line_discount), 2));
        $amount = $promotion->amount($base, $percent);

        if ($amount > 0) {
            $version->adjustments()->create([
                'adjustment_type' => 'descuento',
                'reason' => 'Promoción de lunes a jueves ('.rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.').' % sobre el total)',
                'amount' => $amount,
                'authorized_by' => auth()->id(),
                'applied_at' => now(),
            ]);
        }
    }

    /**
     * @return Collection<int, PackageService>
     */
    private function applicablePackageServices(int $packageId, int $eventTypeId): Collection
    {
        $eventName = EventType::query()->whereKey($eventTypeId)->value('name');

        if (! $eventName) {
            return new Collection;
        }

        return PackageService::query()
            ->with(['service.rates'])
            ->where('package_id', $packageId)
            ->orderBy('sort_order')
            ->get()
            ->filter(function (PackageService $item) use ($eventName): bool {
                $eventNames = $item->event_type_names;
                $appliesToEvent = ! is_array($eventNames) || $eventNames === [] || in_array($eventName, $eventNames, true);
                $isQuotedSeparately = Str::contains(Str::lower((string) $item->notes), 'cotizar aparte');

                return $item->service?->is_active && $appliesToEvent && ! $isQuotedSeparately;
            })
            ->values();
    }

    /**
     * @param  Collection<int, PackageService>  $items
     * @return Collection<int, PackageService>
     */
    private function removeReplacedServices(Collection $items): Collection
    {
        $replacedServiceIds = $items->pluck('replaces_service_id')->filter()->map(fn (mixed $id): int => (int) $id);

        return $items->reject(fn (PackageService $item): bool => $replacedServiceIds->contains((int) $item->service_id))->values();
    }

    /**
     * @param  Collection<int, PackageService>  $availableItems
     * @param  Collection<int, PackageService>  $selectedItems
     */
    private function validateMenuSelections(
        Collection $availableItems,
        Collection $selectedItems,
        int $childCount,
        bool $usesAdultChildDistribution,
    ): void {
        $requiredGroups = ['adult_entry', 'adult_main'];

        if ($childCount > 0) {
            $requiredGroups = [...$requiredGroups, 'child_food', 'child_beverage'];
        }

        foreach ($requiredGroups as $group) {
            $groupExists = $availableItems->contains(fn (PackageService $item): bool => $item->service->selection_group === $group);

            if (! $groupExists) {
                continue;
            }

            $selectedCount = $selectedItems->filter(fn (PackageService $item): bool => $item->service->selection_group === $group)->count();

            if ($selectedCount !== 1) {
                $label = match ($group) {
                    'adult_entry' => $usesAdultChildDistribution ? 'una entrada para adultos' : 'una entrada por persona',
                    'adult_main' => $usesAdultChildDistribution ? 'un plato de fondo para adultos' : 'un plato de fondo por persona',
                    'child_food' => 'una opción de comida para niños',
                    'child_beverage' => 'una bebida para niños',
                };

                throw ValidationException::withMessages([
                    'data.selected_service_ids' => 'Selecciona exactamente '.$label.'.',
                ]);
            }
        }
    }

    private function quantityFor(PackageService $item, Quote $quote): float
    {
        $totalAttendees = (int) $quote->total_attendees;
        $ruleValue = (float) ($item->quantity_rule_value ?: 10);

        return match ($item->quantity_rule) {
            'per_person' => (float) $totalAttendees,
            'per_adult' => (float) (AttendeeRules::usesAdultChildDistribution($quote->eventType?->name)
                ? $quote->adult_count
                : $totalAttendees),
            'per_child' => (float) $quote->child_count,
            'tables_of_10' => (float) ceil($totalAttendees / $ruleValue),
            'staff_per_50' => (float) max(2, ceil($totalAttendees / $ruleValue) * 2),
            default => (float) ($item->default_quantity ?? 1),
        };
    }

    private function rateFor(Service $service, int $packageId, int $eventTypeId, string $eventDate): ?ServiceRate
    {
        return $service->rates
            ->filter(function (ServiceRate $rate) use ($packageId, $eventTypeId, $eventDate): bool {
                $validFrom = $rate->valid_from?->toDateString();
                $validUntil = $rate->valid_until?->toDateString();

                return ($validFrom === null || $validFrom <= $eventDate)
                    && ($validUntil === null || $validUntil >= $eventDate)
                    && ($rate->package_id === null || (int) $rate->package_id === $packageId)
                    && ($rate->event_type_id === null || (int) $rate->event_type_id === $eventTypeId);
            })
            ->sortByDesc(fn (ServiceRate $rate): int => (($rate->package_id !== null && (int) $rate->package_id === $packageId) ? 2 : 0)
                + (($rate->event_type_id !== null && (int) $rate->event_type_id === $eventTypeId) ? 1 : 0)
            )
            ->first();
    }

    private function categoryLabel(string $category, bool $usesAdultChildDistribution): string
    {
        if ($usesAdultChildDistribution) {
            return $category;
        }

        return match ($category) {
            'Bebidas adultos' => 'Bebidas por persona',
            default => $category,
        };
    }
}
