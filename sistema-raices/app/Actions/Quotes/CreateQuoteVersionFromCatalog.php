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
use Illuminate\Support\Collection as SupportCollection;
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
     * @return array<int, string>
     */
    public function optionalServiceOptions(?int $packageId, ?int $eventTypeId, ?string $eventDate): array
    {
        return collect($this->optionalServiceOptionGroups($packageId, $eventTypeId, $eventDate))
            ->flatMap(fn (array $options): array => $options)
            ->all();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function optionalServiceOptionGroups(?int $packageId, ?int $eventTypeId, ?string $eventDate): array
    {
        if (! $packageId || ! $eventTypeId) {
            return [];
        }

        $usesAdultChildDistribution = $this->requiresAdultChildDistribution($eventTypeId);
        $eventDate ??= now()->toDateString();
        $groups = [];

        foreach ($this->applicablePackageServices($packageId, $eventTypeId)->where('is_optional', true) as $item) {
            $rate = $this->rateFor($item->service, $packageId, $eventTypeId, $eventDate);

            if (! $rate) {
                continue;
            }

            $category = $this->categoryLabel($item->service->category, $usesAdultChildDistribution);
            $groups[$category][$item->service_id] = $item->service->name.' ('.$item->service->unit_label.') · S/ '.number_format((float) $rate->amount, 2);
        }

        foreach ($groups as &$options) {
            uasort($options, fn (string $first, string $second): int => strnatcasecmp($first, $second));
        }
        unset($options);

        uksort($groups, fn (string $first, string $second): int => $this->categoryOrder($first) <=> $this->categoryOrder($second));

        return $groups;
    }

    /**
     * @return array<int, array{item: PackageService, rate: ?ServiceRate, quantity: float, quantity_editable: bool}>
     */
    public function packageServiceFormOptions(
        ?int $packageId,
        ?int $eventTypeId,
        ?string $eventDate,
        int $totalAttendees,
        int $adultCount,
        int $childCount,
    ): array {
        if (! $packageId || ! $eventTypeId) {
            return [];
        }

        $allItems = $this->applicablePackageServices($packageId, $eventTypeId);
        $includedItems = $this->removeReplacedServices($allItems->filter(fn (PackageService $item): bool => ! $item->is_optional));
        $replacedByIncluded = $includedItems->pluck('replaces_service_id')->filter()->map(fn (mixed $id): int => (int) $id);
        $optionalItems = $allItems->filter(fn (PackageService $item): bool => $item->is_optional
            && ! $replacedByIncluded->contains((int) $item->service_id));
        $items = $includedItems->concat($optionalItems)->unique('service_id')->values();
        $eventType = EventType::query()->find($eventTypeId);
        $quote = new Quote([
            'event_date' => $eventDate ?? now()->toDateString(),
            'total_attendees' => $totalAttendees,
            'adult_count' => $adultCount,
            'child_count' => $childCount,
        ]);
        $quote->setRelation('eventType', $eventType);
        $hasValidAttendeeCounts = $totalAttendees > 0
            && (! AttendeeRules::usesAdultChildDistribution($eventType?->name) || $adultCount + $childCount === $totalAttendees);

        $items = $items->sort(function (PackageService $first, PackageService $second): int {
            $firstCategory = $this->categoryLabel($first->service->category, true);
            $secondCategory = $this->categoryLabel($second->service->category, true);

            return ($this->categoryOrder($firstCategory) <=> $this->categoryOrder($secondCategory))
                ?: strnatcasecmp($first->service->name, $second->service->name);
        })->values();

        return $items->map(function (PackageService $item) use ($packageId, $eventTypeId, $eventDate, $quote, $hasValidAttendeeCounts): array {
            $rate = $this->rateFor($item->service, $packageId, $eventTypeId, $eventDate ?? now()->toDateString());
            $quantityNeedsAttendees = in_array($item->quantity_rule, ['per_person', 'per_adult', 'per_child', 'tables_of_10', 'staff_per_50'], true);
            $quantity = $quantityNeedsAttendees && ! $hasValidAttendeeCounts
                ? (float) ($item->default_quantity ?? 1)
                : $this->quantityFor($item, $quote);

            return [
                'item' => $item,
                'rate' => $rate,
                'quantity' => $quantity,
                'quantity_editable' => $item->quantity_rule !== 'fixed' || $item->display_quantity,
            ];
        })->all();
    }

    /**
     * @param  array<int, int|string>  $selectedServiceIds
     * @param  array<int|string, array{selected?: mixed, quantity?: mixed, unit_price?: mixed}>  $catalogOverrides
     * @return array{lines: array<int, array{name: string, category: string, selection_group: ?string, included: bool, selected: bool, quantity: ?float, unit_price: ?float, total: ?float}>, pricing_ready: bool, subtotal: ?float, discount: ?float, total: ?float, advance: ?float, per_adult: ?float, per_child: ?float, missing_rates: array<int, string>}
     */
    public function quotePreview(
        ?int $packageId,
        ?int $eventTypeId,
        ?string $eventDate,
        int $totalAttendees,
        int $adultCount,
        int $childCount,
        array $selectedServiceIds,
        ?float $promotionPercent,
        float $advancePercent,
        array $catalogOverrides = [],
    ): array {
        $empty = ['lines' => [], 'pricing_ready' => false, 'subtotal' => null, 'discount' => null, 'total' => null, 'advance' => null, 'per_adult' => null, 'per_child' => null, 'missing_rates' => []];

        if (! $packageId || ! $eventTypeId) {
            return $empty;
        }

        $selectedIds = collect($selectedServiceIds)->map(fn (mixed $id): int => (int) $id);
        $availableItems = $this->applicablePackageServices($packageId, $eventTypeId);
        $selectedItems = $availableItems->filter(function (PackageService $item) use ($selectedIds, $catalogOverrides): bool {
            $override = $catalogOverrides[$item->service_id] ?? $catalogOverrides[(string) $item->service_id] ?? null;

            return is_array($override) && array_key_exists('selected', $override)
                ? (bool) $override['selected']
                : (! $item->is_optional || $selectedIds->contains((int) $item->service_id));
        });
        $selectedItems = $this->removeReplacedServices($selectedItems);
        $replacedBySelectedItems = $selectedItems->pluck('replaces_service_id')->filter()->map(fn (mixed $id): int => (int) $id);
        $unselectedOptions = $availableItems
            ->filter(fn (PackageService $item): bool => $item->is_optional
                && ! $selectedItems->contains(fn (PackageService $selectedItem): bool => (int) $selectedItem->service_id === (int) $item->service_id)
                && ! $replacedBySelectedItems->contains((int) $item->service_id));
        $items = $selectedItems->concat($unselectedOptions)->unique('service_id')->values();
        $eventType = EventType::query()->find($eventTypeId);
        $usesAdultChildDistribution = AttendeeRules::usesAdultChildDistribution($eventType?->name);
        $hasValidAttendeeCounts = $totalAttendees > 0
            && (! $usesAdultChildDistribution || ($adultCount + $childCount === $totalAttendees));
        $pricingReady = $hasValidAttendeeCounts && filled($eventDate);
        $quote = new Quote([
            'event_date' => $eventDate ?? now()->toDateString(),
            'total_attendees' => $totalAttendees,
            'adult_count' => $adultCount,
            'child_count' => $childCount,
        ]);
        $quote->setRelation('eventType', $eventType);
        $lines = [];
        $missingRates = [];

        foreach ($items as $item) {
            $override = $catalogOverrides[$item->service_id] ?? $catalogOverrides[(string) $item->service_id] ?? [];
            $selected = is_array($override) && array_key_exists('selected', $override)
                ? (bool) $override['selected']
                : (! $item->is_optional || $selectedIds->contains((int) $item->service_id));
            $rate = $this->rateFor($item->service, $packageId, $eventTypeId, $eventDate ?? now()->toDateString());

            if (! $rate && blank($override['unit_price'] ?? null)) {
                if ($selected) {
                    $missingRates[] = $item->service->name;
                }
            }

            $quantityNeedsAttendeeCount = in_array($item->quantity_rule, ['per_person', 'per_adult', 'per_child', 'tables_of_10', 'staff_per_50'], true);
            $quantity = filled($override['quantity'] ?? null)
                ? (float) $override['quantity']
                : (($quantityNeedsAttendeeCount && ! $hasValidAttendeeCounts) ? null : $this->quantityFor($item, $quote));
            $unitPrice = filled($override['unit_price'] ?? null)
                ? (float) $override['unit_price']
                : ($rate ? (float) $rate->amount : null);
            $lines[] = [
                'category' => $this->categoryLabel($item->service->category, $usesAdultChildDistribution),
                'name' => $item->service->name,
                'selection_group' => $item->service->selection_group,
                'included' => ! $item->is_optional,
                'selected' => $selected,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total' => ($quantity !== null && $unitPrice !== null) ? round($quantity * $unitPrice, 2) : null,
            ];
        }

        usort($lines, fn (array $first, array $second): int => ($this->categoryOrder($first['category']) <=> $this->categoryOrder($second['category']))
            ?: strnatcasecmp($first['name'], $second['name']));
        if (! $pricingReady || $missingRates !== []) {
            return [
                'lines' => $lines,
                'pricing_ready' => false,
                'subtotal' => null,
                'discount' => null,
                'total' => null,
                'advance' => null,
                'per_adult' => null,
                'per_child' => null,
                'missing_rates' => $missingRates,
            ];
        }

        $selectedLines = array_values(array_filter($lines, fn (array $line): bool => $line['selected']));
        $subtotal = round(array_sum(array_map(fn (array $line): float => (float) $line['total'], $selectedLines)), 2);
        $discount = 0.0;
        if ($promotionPercent !== null && $promotionPercent >= 20 && $promotionPercent <= 30 && strtotime($eventDate) !== false
            && in_array((int) date('N', strtotime($eventDate)), [1, 2, 3, 4], true)) {
            $discount = app(WeekdayPromotion::class)->amount($subtotal, $promotionPercent);
        }
        $total = max(0, round($subtotal - $discount, 2));
        $adultMenuTotal = array_sum(array_map(fn (array $line): float => str_starts_with((string) $line['selection_group'], 'adult_') ? (float) $line['total'] : 0.0, $selectedLines));
        $childMenuTotal = array_sum(array_map(fn (array $line): float => str_starts_with((string) $line['selection_group'], 'child_') ? (float) $line['total'] : 0.0, $selectedLines));
        $sharedPerPerson = max(0, $total - $adultMenuTotal - $childMenuTotal) / max(1, $totalAttendees);
        $perAdult = $usesAdultChildDistribution
            ? ($adultCount > 0 ? round($sharedPerPerson + ($adultMenuTotal / $adultCount), 2) : null)
            : round($total / $totalAttendees, 2);
        $perChild = $usesAdultChildDistribution && $childCount > 0
            ? round($sharedPerPerson + ($childMenuTotal / $childCount), 2)
            : null;

        return [
            'lines' => $lines,
            'pricing_ready' => true,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $total,
            'advance' => round($total * $advancePercent / 100, 2),
            'per_adult' => $perAdult,
            'per_child' => $perChild,
            'missing_rates' => $missingRates,
        ];
    }

    public function create(array $data): Quote
    {
        $packageId = (int) ($data['package_id'] ?? 0);
        $eventTypeId = (int) ($data['event_type_id'] ?? 0);
        $advancePercent = (float) ($data['advance_percent'] ?? 0);
        $promotionPercent = filled($data['promotion_percent'] ?? null) ? (float) $data['promotion_percent'] : null;
        $totalAttendees = (int) ($data['total_attendees'] ?? 0);
        $usesAdultChildDistribution = $this->requiresAdultChildDistribution($eventTypeId);
        $selectedServiceIds = $this->selectedServiceIdsFromData($data);
        $catalogOverrides = (array) ($data['catalog_items'] ?? []);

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

        $selectedItems = $items->filter(function (PackageService $item) use ($selectedServiceIds, $catalogOverrides): bool {
            $override = $catalogOverrides[$item->service_id] ?? $catalogOverrides[(string) $item->service_id] ?? null;

            return is_array($override) && array_key_exists('selected', $override)
                ? (bool) $override['selected']
                : (! $item->is_optional || $selectedServiceIds->contains((int) $item->service_id));
        });

        $selectedItems = $this->removeReplacedServices($selectedItems);
        $this->validateSingleChoiceMenus($selectedItems);

        $data['quote_status'] = 'enviada';
        unset($data['package_id'], $data['advance_percent'], $data['selected_service_ids'], $data['selected_service_groups'], $data['catalog_items'], $data['promotion_percent']);

        return DB::transaction(function () use ($data, $packageId, $eventTypeId, $advancePercent, $selectedItems, $promotionPercent, $catalogOverrides): Quote {
            $quote = Quote::query()->create($data);

            $version = $this->createCatalogVersion($quote, $packageId, $eventTypeId, $advancePercent, $selectedItems, null, $catalogOverrides);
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
        $selectedServiceIds = $this->selectedServiceIdsFromData($data);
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
        $this->validateSingleChoiceMenus($selectedItems);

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
        array $catalogOverrides = [],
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
            $override = $catalogOverrides[$item->service_id] ?? $catalogOverrides[(string) $item->service_id] ?? [];
            $rate = $this->rateFor($item->service, $packageId, $eventTypeId, $quote->event_date->toDateString());
            $unitPrice = filled($override['unit_price'] ?? null) ? (float) $override['unit_price'] : ($rate ? (float) $rate->amount : null);

            if ($unitPrice === null) {
                throw ValidationException::withMessages([
                    'data.package_id' => 'Falta una tarifa vigente para '.$item->service->name.'. Revisa el catálogo antes de crear la cotización.',
                ]);
            }

            if ($unitPrice < 0) {
                throw ValidationException::withMessages([
                    'data.catalog_items.'.$item->service_id.'.unit_price' => 'El precio no puede ser negativo.',
                ]);
            }

            $quantity = filled($override['quantity'] ?? null)
                ? (float) $override['quantity']
                : $this->quantityFor($item, $quote);

            if ($quantity <= 0) {
                if (filled($override['quantity'] ?? null)) {
                    throw ValidationException::withMessages([
                        'data.catalog_items.'.$item->service_id.'.quantity' => 'La cantidad debe ser mayor que cero.',
                    ]);
                }

                continue;
            }

            $version->lines()->create([
                'service_id' => $item->service_id,
                'description_snapshot' => $item->service->name,
                'quantity' => $quantity,
                'internal_unit_price' => $unitPrice,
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

    private function categoryOrder(string $category): int
    {
        $order = [
            'LOCAL' => 0,
            'DECORACION SALON' => 1,
            'DECORACION CEREMONIA BODA CIVIL' => 2,
            'MOBILIARIO' => 3,
            'MENAJERIA' => 4,
            'CRISTALERIA' => 5,
            'BEBIDAS' => 6,
            'PERSONAL DE SERVICIO' => 7,
            'EXTRAS DEL PAQUETE' => 8,
            'OTROS SERVICIOS' => 9,
            'ENTRADA' => 10,
            'PLATO DE FONDO' => 11,
            'POSTRE' => 12,
            'BEBIDAS POR PERSONA' => 13,
            'BEBIDAS ADULTOS' => 13,
            'BOCADITOS INFANTILES' => 14,
            'BEBIDAS INFANTILES' => 15,
        ];

        return $order[mb_strtoupper($category)] ?? 99;
    }

    /** @param Collection<int, PackageService> $selectedItems */
    private function validateSingleChoiceMenus(Collection $selectedItems): void
    {
        foreach (['adult_entry' => 'una entrada', 'adult_main' => 'un plato de fondo'] as $group => $label) {
            if ($selectedItems->filter(fn (PackageService $item): bool => $item->service->selection_group === $group)->count() > 1) {
                throw ValidationException::withMessages([
                    'data.selected_service_ids' => 'Puedes seleccionar como máximo '.$label.'.',
                ]);
            }
        }
    }

    /** @return SupportCollection<int, int> */
    private function selectedServiceIdsFromData(array $data): SupportCollection
    {
        $serviceIds = collect($data['selected_service_ids'] ?? []);

        foreach ((array) ($data['selected_service_groups'] ?? []) as $groupServiceIds) {
            $serviceIds = $serviceIds->concat((array) $groupServiceIds);
        }

        return $serviceIds->map(fn (mixed $serviceId): int => (int) $serviceId)->unique()->values();
    }
}
