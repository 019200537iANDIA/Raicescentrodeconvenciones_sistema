<?php

namespace Tests\Feature;

use App\Actions\Quotes\CreateQuoteVersionFromCatalog;
use App\Actions\Quotes\ConvertQuoteToEvent;
use App\Models\Client;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Inquiry;
use App\Models\Package;
use App\Models\PackageService;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServiceRate;
use Database\Seeders\RaicesCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CatalogQuoteGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RaicesCatalogSeeder::class);
    }

    public function test_quote_quantities_and_total_follow_attendee_rules_and_catalog_rates(): void
    {
        $quote = $this->createQuote(53, 20);
        $version = $quote->versions()->with('lines.service')->firstOrFail();
        $package = Package::query()->where('name', 'basico')->firstOrFail();
        $tables = PackageService::query()->where('package_id', $package->id)->where('quantity_rule', 'tables_of_10')->firstOrFail();
        $staff = PackageService::query()->where('package_id', $package->id)->where('quantity_rule', 'staff_per_50')->firstOrFail();

        $this->assertSame(6.0, (float) $version->lines->firstWhere('service_id', $tables->service_id)->quantity);
        $this->assertSame(4.0, (float) $version->lines->firstWhere('service_id', $staff->service_id)->quantity);

        foreach ($version->lines as $line) {
            $this->assertTrue(ServiceRate::query()
                ->where('service_id', $line->service_id)
                ->where('amount', $line->internal_unit_price)
                ->whereDate('valid_from', '<=', $quote->event_date)
                ->where(fn ($query) => $query->whereNull('package_id')->orWhere('package_id', $package->id))
                ->where(fn ($query) => $query->whereNull('event_type_id')->orWhere('event_type_id', $quote->event_type_id))
                ->exists());
        }

        $expectedTotal = round($version->lines->sum(fn ($line): float => (float) $line->quantity * (float) $line->internal_unit_price - (float) $line->line_discount), 2);
        $this->assertSame($expectedTotal, (float) $version->total);
    }

    public function test_quote_advance_rejects_values_outside_ten_to_thirty_percent(): void
    {
        foreach ([9, 31] as $advancePercent) {
            try {
                $this->createQuote(20, $advancePercent);
                $this->fail("El adelanto de {$advancePercent}% debió rechazarse.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('data.advance_percent', $exception->errors());
            }
        }
    }

    public function test_quote_accepts_advance_values_of_ten_twenty_and_thirty_percent(): void
    {
        foreach ([10, 20, 30] as $advancePercent) {
            $quote = $this->createQuote(20, $advancePercent);
            $version = $quote->versions()->firstOrFail();

            $this->assertSame((float) $advancePercent, (float) $version->advance_percent);
            $this->assertSame(round((float) $version->total * $advancePercent / 100, 2), (float) $version->advance_amount);
            $this->assertEqualsWithDelta($version->sent_at->copy()->addDays(15)->timestamp, $version->valid_until->timestamp, 2);
        }
    }

    public function test_an_accepted_quote_can_be_converted_to_a_fifteen_day_date_hold(): void
    {
        $quote = $this->createQuote(20, 20);
        $quote->update(['quote_status' => 'aceptada']);

        $event = app(ConvertQuoteToEvent::class)->handle($quote);

        $this->assertSame($quote->id, $event->quote_id);
        $this->assertSame('pending_advance', $event->status);
        $this->assertSame($quote->event_date->toDateString(), $event->event_date->toDateString());
        $this->assertEqualsWithDelta(now()->addDays(15)->timestamp, $event->hold_expires_at->timestamp, 2);
    }

    public function test_a_reservation_can_be_created_directly_without_a_quote(): void
    {
        $client = Client::query()->create(['full_name' => 'Reserva directa', 'mobile' => '999000113']);
        $eventType = EventType::query()->where('name', 'Cumpleaños')->firstOrFail();
        $createdAt = now();

        $event = Event::query()->create([
            'client_id' => $client->id,
            'event_type_id' => $eventType->id,
            'event_date' => '2027-03-01',
        ]);

        $this->assertNull($event->quote_id);
        $this->assertSame('pending_advance', $event->status);
        $this->assertEqualsWithDelta($createdAt->copy()->addDays(15)->timestamp, $event->hold_expires_at->timestamp, 2);
    }

    private function createQuote(int $attendees, int $advancePercent): Quote
    {
        $eventType = EventType::query()->where('name', 'Cumpleaños')->firstOrFail();
        $package = Package::query()->where('name', 'basico')->firstOrFail();
        $client = Client::query()->create(['full_name' => 'Cliente de prueba', 'mobile' => '999000111']);
        $inquiry = Inquiry::query()->create([
            'client_id' => $client->id,
            'event_type_id' => $eventType->id,
            'source_channel' => 'whatsapp',
        ]);
        $menuSelections = Service::query()
            ->whereIn('selection_group', ['adult_entry', 'adult_main'])
            ->orderBy('id')
            ->get()
            ->groupBy('selection_group')
            ->map(fn ($services) => $services->first()->id)
            ->values()
            ->all();
        $staffSelections = PackageService::query()
            ->where('package_id', $package->id)
            ->where('quantity_rule', 'staff_per_50')
            ->pluck('service_id')
            ->all();

        return app(CreateQuoteVersionFromCatalog::class)->create([
            'inquiry_id' => $inquiry->id,
            'event_type_id' => $eventType->id,
            'event_date' => '2027-02-01',
            'total_attendees' => $attendees,
            'adult_count' => 0,
            'child_count' => 0,
            'package_id' => $package->id,
            'advance_percent' => $advancePercent,
            'selected_service_ids' => [...$menuSelections, ...$staffSelections],
        ]);
    }
}
