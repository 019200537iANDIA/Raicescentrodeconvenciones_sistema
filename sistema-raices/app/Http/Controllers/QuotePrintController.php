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

        $quote->load(['inquiry.client', 'eventType', 'venueConfiguration']);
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

        return view('quotes.print', [
            'quote' => $quote,
            'version' => $version,
            'audience' => $audience,
            'eventTypeName' => $eventTypeName,
            'eventDate' => $eventDate,
            'attendeeDescription' => $attendeeDescription,
            'usesAdultChildDistribution' => $usesAdultChildDistribution,
            'linesByCategory' => $version->lines->sortBy('sort_order')->groupBy(
                fn ($line): string => $line->service?->category ?? 'Otros servicios',
            ),
        ]);
    }
}
