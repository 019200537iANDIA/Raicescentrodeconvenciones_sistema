<?php

namespace Tests\Feature;

use App\Actions\Quotes\CreateQuoteVersionFromCatalog;
use App\Models\Client;
use App\Models\EventType;
use App\Models\Inquiry;
use App\Models\Package;
use App\Models\Quote;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\RaicesCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QuotePrintAndClientEncryptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RaicesCatalogSeeder::class);
    }

    public function test_customer_print_view_hides_unit_prices_while_internal_view_shows_them(): void
    {
        $quote = $this->createQuote();
        $version = $quote->versions()->with('lines')->firstOrFail();
        $user = User::factory()->create(['role' => 'gerente', 'is_active' => true]);
        $this->actingAs($user);

        $customerResponse = $this->get(route('quotes.versions.print', [$quote, $version, 'customer']))->assertOk();
        $internalResponse = $this->get(route('quotes.versions.print', [$quote, $version, 'internal']))->assertOk();
        $unitPrice = number_format((float) $version->lines->firstOrFail()->internal_unit_price, 2);

        $customerResponse->assertDontSeeText('Precio unitario')->assertDontSeeText('PEN '.$unitPrice);
        $internalResponse->assertSeeText('Precio unitario')->assertSeeText('PEN '.$unitPrice);
    }

    public function test_client_dni_and_address_are_encrypted_at_rest_and_decrypted_by_the_model(): void
    {
        $dni = '12345678';
        $address = 'Av. Ejemplo 123, Cusco';
        $client = Client::query()->create([
            'full_name' => 'Cliente de prueba',
            'mobile' => '999000111',
            'dni_encrypted' => $dni,
            'address_encrypted' => $address,
        ]);

        $rawDni = DB::table('clients')->where('id', $client->id)->value('dni_encrypted');
        $rawAddress = DB::table('clients')->where('id', $client->id)->value('address_encrypted');

        $this->assertNotSame($dni, $rawDni);
        $this->assertNotSame($address, $rawAddress);
        $this->assertSame($dni, $client->fresh()->dni_encrypted);
        $this->assertSame($address, $client->fresh()->address_encrypted);
    }

    private function createQuote(): Quote
    {
        $eventType = EventType::query()->where('name', 'Cumpleaños')->firstOrFail();
        $package = Package::query()->where('name', 'basico')->firstOrFail();
        $client = Client::query()->create(['full_name' => 'Cliente de impresión', 'mobile' => '999000112']);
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

        return app(CreateQuoteVersionFromCatalog::class)->create([
            'inquiry_id' => $inquiry->id,
            'event_type_id' => $eventType->id,
            'event_date' => '2027-02-01',
            'total_attendees' => 20,
            'adult_count' => 0,
            'child_count' => 0,
            'package_id' => $package->id,
            'advance_percent' => 20,
            'selected_service_ids' => $menuSelections,
        ]);
    }
}
