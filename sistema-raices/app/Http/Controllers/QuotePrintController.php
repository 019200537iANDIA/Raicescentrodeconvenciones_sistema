<?php

namespace App\Http\Controllers;

use App\Models\Quote;
use App\Models\QuoteVersion;
use App\Support\Quotes\AttendeeRules;
use Illuminate\View\View;

class QuotePrintController extends Controller
{
    public function show(Quote $quote, QuoteVersion $version, string $audience): View
    {
        abort_unless($version->quote_id === $quote->id, 404);
        abort_unless(in_array($audience, ['customer', 'internal'], true), 404);

        $quote->load(['client', 'inquiry.client', 'eventType', 'venueConfiguration']);
        $version->load(['package', 'lines.service', 'adjustments.authorizedBy']);

        $eventTypeName = $version->event_type_name_snapshot ?? $quote->eventType?->name;
        $eventDate = $version->event_date_snapshot ?? $quote->event_date;
        $totalAttendees = (int) ($version->total_attendees_snapshot ?? $quote->total_attendees ?? 0);
        $adultCount = (int) ($version->adult_count_snapshot ?? $quote->adult_count ?? 0);
        $childCount = (int) ($version->child_count_snapshot ?? $quote->child_count ?? 0);
        $usesAdultChildDistribution = AttendeeRules::usesAdultChildDistribution($eventTypeName);
        $attendeeDescription = $usesAdultChildDistribution
            ? $adultCount.' adultos · '.$childCount.' niños ('.$totalAttendees.' personas)'
            : $totalAttendees.' personas';
        $categoryOrder = array_flip([
            'LOCAL',
            'DECORACION SALON',
            'DECORACION CEREMONIA BODA CIVIL',
            'MOBILIARIO',
            'MENAJERIA',
            'CRISTALERIA',
            'BEBIDAS',
            'PERSONAL DE SERVICIO',
            'EXTRAS DEL PAQUETE',
            'OTROS SERVICIOS',
            'ENTRADA',
            'PLATO DE FONDO',
            'POSTRE',
            'BEBIDAS ADULTOS',
            'BOCADITOS INFANTILES',
            'BEBIDAS INFANTILES',
        ]);
        $linesByCategory = $version->lines
            ->groupBy(fn ($line): string => $line->service?->category ?? 'Otros servicios')
            ->map(fn ($lines) => $lines->sort(fn ($first, $second): int => strnatcasecmp(
                $first->description_snapshot,
                $second->description_snapshot,
            ))->values())
            ->sort(function ($firstLines, $secondLines) use ($categoryOrder): int {
                $firstCategory = mb_strtoupper((string) ($firstLines->first()?->service?->category ?? 'Otros servicios'));
                $secondCategory = mb_strtoupper((string) ($secondLines->first()?->service?->category ?? 'Otros servicios'));
                $firstOrder = $categoryOrder[$firstCategory] ?? 999;
                $secondOrder = $categoryOrder[$secondCategory] ?? 999;

                return ($firstOrder <=> $secondOrder) ?: strnatcasecmp($firstCategory, $secondCategory);
            });

        return view('quotes.print', [
            'quote' => $quote,
            'version' => $version,
            'audience' => $audience,
            'eventTypeName' => $eventTypeName,
            'eventDate' => $eventDate,
            'attendeeDescription' => $attendeeDescription,
            'usesAdultChildDistribution' => $usesAdultChildDistribution,
            'linesByCategory' => $linesByCategory,
        ]);
    }
}
