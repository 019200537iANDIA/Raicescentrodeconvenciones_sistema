<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\EventType;
use App\Models\Inquiry;
use App\Models\Package;
use App\Models\Quote;
use App\Models\QuoteVersion;
use DOMDocument;
use DOMXPath;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ZipArchive;

#[Signature('raices:import-legacy-quotes {archive?} {--apply : Importa los registros en la base de datos}')]
#[Description('Previsualiza o importa cotizaciones históricas desde las vistas HTML de gerente.')]
class ImportLegacyQuotes extends Command
{
    private int $duplicateHtmlCount = 0;

    private int $unreadableHtmlCount = 0;

    private int $createdClientCount = 0;

    private int $createdInquiryCount = 0;

    private int $createdQuoteCount = 0;

    /** @var array<string, Client> */
    private array $clientCache = [];

    /** @var array<string, Inquiry> */
    private array $inquiryCache = [];

    public function handle(): int
    {
        if (! class_exists(ZipArchive::class)) {
            $this->error('La extensión PHP zip no está habilitada.');

            return self::FAILURE;
        }

        $archivePath = $this->argument('archive') ?: base_path('../RAICES_COTIZACIONES_PDF-20261124T235257Z-1-001.zip');

        if (! is_file($archivePath)) {
            $this->error('No se encontró el ZIP indicado.');

            return self::FAILURE;
        }

        $records = $this->readRecords($archivePath);

        if ($records === []) {
            $this->error('No se encontraron cotizaciones HTML legibles en la carpeta Vista gerente.');

            return self::FAILURE;
        }

        $sourceHashes = array_keys($records);
        $alreadyImported = QuoteVersion::query()->whereIn('legacy_source_hash', $sourceHashes)->count();
        $contactKeys = collect($records)->map(fn (array $record): string => $this->contactKey($record['client_name'], $record['mobile']))->unique()->count();
        $lineCount = collect($records)->sum(fn (array $record): int => count($record['lines']));
        $menuLineCount = collect($records)->sum(fn (array $record): int => $record['menu_line_count']);
        $reconciliationRecords = collect($records)->filter(function (array $record): bool {
            $lineTotal = collect($record['lines'])->sum('line_total');

            return abs(round($record['total'] - $lineTotal, 2)) >= 0.01;
        });
        $reconciliationAmount = $reconciliationRecords->sum(function (array $record): float {
            $lineTotal = collect($record['lines'])->sum('line_total');

            return abs(round($record['total'] - $lineTotal, 2));
        });
        $pdfCount = $this->countFiles($archivePath, '.pdf');

        $this->table(['Resumen', 'Cantidad'], [
            ['HTML de gerente legibles', count($records) + $this->duplicateHtmlCount],
            ['Cotizaciones distintas detectadas', count($records)],
            ['Duplicados exactos omitidos', $this->duplicateHtmlCount],
            ['HTML no legibles omitidos', $this->unreadableHtmlCount],
            ['Clientes probables por nombre y teléfono', $contactKeys],
            ['Conceptos históricos leídos', $lineCount],
            ['Selecciones de menú con tarifa histórica aplicada', $menuLineCount],
            ['Cotizaciones con diferencia sin desglose', $reconciliationRecords->count()],
            ['Suma absoluta de ajustes históricos sin desglose', 'S/ '.number_format($reconciliationAmount, 2)],
            ['Cotizaciones ya importadas', $alreadyImported],
            ['Nuevas para importar', count($records) - $alreadyImported],
            ['PDFs reservados para OCR/revisión posterior', $pdfCount],
        ]);

        if (! $this->option('apply')) {
            $this->info('Simulación únicamente: no se modificó la base de datos.');
            $this->line('Solo se leen las vistas HTML de gerente. Los PDF y las cotizaciones en papel quedan fuera de esta primera carga.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($records): void {
            foreach ($records as $sourceHash => $record) {
                if (QuoteVersion::query()->where('legacy_source_hash', $sourceHash)->exists()) {
                    continue;
                }

                $this->importRecord($record, $sourceHash);
            }
        });

        $this->info('Importación completada. Las fuentes ya procesadas se omiten en futuras ejecuciones.');
        $this->line('Registros creados: '.$this->createdClientCount.' clientes, '.$this->createdInquiryCount.' consultas y '.$this->createdQuoteCount.' cotizaciones.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readRecords(string $archivePath): array
    {
        $archive = new ZipArchive;

        if ($archive->open($archivePath) !== true) {
            $this->error('No se pudo abrir el archivo ZIP.');

            return [];
        }

        $records = [];

        for ($index = 0; $index < $archive->numFiles; $index++) {
            $entryName = $archive->getNameIndex($index);

            if (! is_string($entryName)
                || ! str_ends_with(Str::lower($entryName), '.html')
                || ! Str::contains(Str::lower($entryName), 'vista gerente')) {
                continue;
            }

            $html = $archive->getFromIndex($index);

            if (! is_string($html)) {
                $this->unreadableHtmlCount++;

                continue;
            }

            $record = $this->parseRecord($html);

            if ($record === null) {
                $this->unreadableHtmlCount++;

                continue;
            }

            $sourceHash = hash('sha256', $html);

            if (isset($records[$sourceHash])) {
                $this->duplicateHtmlCount++;

                continue;
            }

            $record['source_entry'] = $entryName;
            $records[$sourceHash] = $record;
        }

        $archive->close();

        return $records;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseRecord(string $html): ?array
    {
        $document = new DOMDocument;
        $previousErrorMode = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);

        if (! $loaded) {
            return null;
        }

        $xpath = new DOMXPath($document);
        $value = fn (string $id): string => trim($xpath->query('//*[@id="'.$id.'"]')->item(0)?->textContent ?? '');
        $legacyQuoteNumber = $value('pvNum');

        if ($legacyQuoteNumber === '') {
            $title = trim($document->getElementsByTagName('title')->item(0)?->textContent ?? '');
            preg_match('/COT-[A-Z0-9-]+/i', $title, $matches);
            $legacyQuoteNumber = $matches[0] ?? '';
        }

        $clientName = $value('pvCli');
        $mobile = trim($value('pvTel'));
        $eventName = $value('pvEvt');
        $eventDate = $this->parseSpanishDate($value('pvFec'));
        $issuedAt = $this->parseSpanishDate($value('pvFecCot'));
        $validUntil = $this->parseSpanishDate($value('pvVal'));
        $packageName = $this->packageName($value('pvBadge'));

        if ($legacyQuoteNumber === '' || $clientName === '' || $mobile === '' || $eventName === ''
            || $eventDate === null || $issuedAt === null || $packageName === null) {
            return null;
        }

        $attendees = $this->attendeeCounts($value('pvLblPersTotal'), $value('pvPer'));
        $menuSelections = [];
        $menuLines = [];

        foreach (['pvMenu', 'pvItemsNinos'] as $menuTableId) {
            foreach ($xpath->query('//*[@id="'.$menuTableId.'"]//tr') as $row) {
                $cells = $xpath->query('./td', $row);

                if ($cells->length >= 2) {
                    $category = trim($cells->item(0)?->textContent ?? '');
                    $selection = trim($cells->item(1)?->textContent ?? '');

                    if ($category !== '' && $selection !== '') {
                        $menuSelections[] = $category.': '.$selection;
                        $menuPrice = $this->menuPrice($category, $selection, $attendees['adults'], $attendees['children']);

                        if ($menuPrice !== null && $menuPrice['quantity'] > 0) {
                            $menuLines[] = [
                                'description' => 'Menú histórico ('.$category.'): '.$selection,
                                'quantity' => $menuPrice['quantity'],
                                'unit_price' => $menuPrice['unit_price'],
                                'line_total' => round($menuPrice['quantity'] * $menuPrice['unit_price'], 2),
                                'display_quantity' => false,
                            ];
                        }
                    }
                }
            }
        }

        $lines = [];

        foreach ($xpath->query('//*[@id="pvItems"]//tr') as $row) {
            $cells = $xpath->query('./td', $row);

            if ($cells->length < 4) {
                continue;
            }

            $description = trim($cells->item(0)?->textContent ?? '');
            $quantityText = trim($cells->item(1)?->textContent ?? '');
            $unitPriceText = trim($cells->item(2)?->textContent ?? '');
            $lineTotal = $this->parseAmount($cells->item(3)?->textContent ?? '');
            $quantity = $quantityText === '' ? 1 : max(0.01, $this->parseAmount($quantityText));
            $unitPrice = $unitPriceText === '' ? $lineTotal / $quantity : $this->parseAmount($unitPriceText);

            if ($description === '') {
                continue;
            }

            $lines[] = [
                'description' => $description,
                'quantity' => $quantity,
                'unit_price' => round($unitPrice, 2),
                'line_total' => round($lineTotal > 0 ? $lineTotal : $quantity * $unitPrice, 2),
                'display_quantity' => $quantityText !== '',
            ];
        }

        return [
            'legacy_quote_number' => $legacyQuoteNumber,
            'client_name' => $clientName,
            'mobile' => $mobile,
            'event_name' => $eventName,
            'event_date' => $eventDate,
            'issued_at' => $issuedAt,
            'valid_until' => $validUntil ?? $issuedAt->copy()->addDays(15),
            'package_name' => $packageName,
            'adult_count' => $attendees['adults'],
            'child_count' => $attendees['children'],
            'total_attendees' => $attendees['adults'] + $attendees['children'],
            'total' => $this->parseAmount($value('pvTot')),
            'price_per_adult' => $this->parseAmount($value('pvPorPers')),
            'price_per_child' => $attendees['children'] > 0 ? $this->parseAmount($value('pvPorNino')) : null,
            'advance_percent' => $this->parseAmount($value('pvAdPct')),
            'advance_amount' => $this->parseAmount($value('pvAd')),
            'menu_selections' => $menuSelections,
            'lines' => [...$lines, ...$menuLines],
            'menu_line_count' => count($menuLines),
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function importRecord(array $record, string $sourceHash): void
    {
        $client = $this->findOrCreateClient($record['client_name'], $record['mobile']);
        $eventType = EventType::query()->firstOrCreate(
            ['name' => $record['event_name']],
            ['is_active' => true],
        );
        $inquiry = $this->findOrCreateInquiry($client, $eventType, $record);
        $validUntil = $record['valid_until']->copy()->endOfDay();
        $quote = Quote::query()->create([
            'client_id' => $client->id,
            'inquiry_id' => $inquiry->id,
            'event_type_id' => $eventType->id,
            'event_date' => $record['event_date']->toDateString(),
            'total_attendees' => $record['total_attendees'],
            'adult_count' => $record['adult_count'],
            'child_count' => $record['child_count'],
            'quote_status' => $validUntil->isPast() ? 'vencida' : 'enviada',
        ]);
        $this->createdQuoteCount++;
        $safeLegacyCode = Str::upper(preg_replace('/[^A-Z0-9-]/i', '', $record['legacy_quote_number']) ?? 'COT');
        $quote->forceFill([
            'quote_number' => 'HIST-'.Str::limit($safeLegacyCode, 16, '').'-'.substr($sourceHash, 0, 12),
            'created_at' => $record['issued_at'],
            'updated_at' => $record['issued_at'],
        ])->saveQuietly();

        $package = Package::query()->where('name', $record['package_name'])->first();
        $menuSummary = implode('; ', $record['menu_selections']);
        $version = $quote->versions()->create([
            'legacy_quote_number' => $record['legacy_quote_number'],
            'legacy_source_hash' => $sourceHash,
            'package_id' => $package?->id,
            'currency_code' => 'PEN',
            'event_type_name_snapshot' => $record['event_name'],
            'event_date_snapshot' => $record['event_date']->toDateString(),
            'venue_configuration_name_snapshot' => null,
            'total_attendees_snapshot' => $record['total_attendees'],
            'adult_count_snapshot' => $record['adult_count'],
            'child_count_snapshot' => $record['child_count'],
            'total' => $record['total'],
            'price_per_adult' => $record['price_per_adult'],
            'price_per_child' => $record['price_per_child'],
            'advance_percent' => $record['advance_percent'],
            'advance_amount' => $record['advance_amount'],
            'sent_at' => $record['issued_at'],
            'valid_until' => $validUntil,
            'reason' => Str::limit('Importación histórica de HTML de gerente. Menú: '.$menuSummary, 490),
        ]);

        $sortOrder = 0;
        $lineTotalSum = 0.0;

        foreach ($record['lines'] as $line) {
            $this->createSnapshotLine($version, $line, $sortOrder++);
            $lineTotalSum += $line['line_total'];
        }

        $difference = round($record['total'] - $lineTotalSum, 2);

        if (abs($difference) >= 0.01) {
            $version->lines()->create([
                'service_id' => null,
                'description_snapshot' => 'Ajuste histórico sin detalle en la fuente',
                'quantity' => 1,
                'internal_unit_price' => abs($difference),
                'line_discount' => $difference < 0 ? abs($difference) : 0,
                'display_quantity_to_customer' => false,
                'sort_order' => $sortOrder,
            ]);
        }

        $version->forceFill([
            'subtotal' => $version->lines()->sum(DB::raw('quantity * internal_unit_price')),
            'discount_total' => $version->lines()->sum('line_discount'),
            'total' => $record['total'],
            'advance_amount' => $record['advance_amount'],
        ])->saveQuietly();
    }

    private function findOrCreateClient(string $name, string $mobile): Client
    {
        $key = $this->contactKey($name, $mobile);

        if (isset($this->clientCache[$key])) {
            return $this->clientCache[$key];
        }

        $normalizedName = $this->normalizeName($name);
        $normalizedMobile = preg_replace('/[^0-9+]/', '', $mobile) ?? $mobile;
        $client = Client::query()->where('mobile', $normalizedMobile)->get()
            ->first(fn (Client $candidate): bool => $this->normalizeName($candidate->full_name) === $normalizedName);

        $client ??= Client::query()->create([
            'full_name' => $name,
            'mobile' => $normalizedMobile,
            'client_type' => 'nuevo',
        ]);

        if ($client->wasRecentlyCreated) {
            $this->createdClientCount++;
        }

        return $this->clientCache[$key] = $client;
    }

    /** @param array<string, mixed> $record */
    private function findOrCreateInquiry(Client $client, EventType $eventType, array $record): Inquiry
    {
        $key = $client->getKey().'|'.$eventType->getKey().'|'.$record['event_date']->toDateString();

        if (isset($this->inquiryCache[$key])) {
            return $this->inquiryCache[$key];
        }

        $inquiry = Inquiry::query()
            ->where('client_id', $client->id)
            ->where('event_type_id', $eventType->id)
            ->whereDate('event_date_requested', $record['event_date']->toDateString())
            ->first();

        $inquiry ??= Inquiry::query()->create([
            'client_id' => $client->id,
            'event_type_id' => $eventType->id,
            'source_channel' => 'otro',
            'event_date_requested' => $record['event_date']->toDateString(),
            'budget_reference' => $record['total'],
            'summary' => 'Consulta reconstruida desde una cotización histórica. Código anterior: '.$record['legacy_quote_number'].'.',
            'status' => 'cotizada',
        ]);

        if ($inquiry->wasRecentlyCreated) {
            $this->createdInquiryCount++;
        }

        return $this->inquiryCache[$key] = $inquiry;
    }

    /** @param array<string, mixed> $line */
    private function createSnapshotLine(QuoteVersion $version, array $line, int $sortOrder): void
    {
        $quantity = max(0.01, (float) $line['quantity']);
        $lineTotal = max(0, (float) $line['line_total']);
        $unitPrice = max(0, (float) $line['unit_price']);
        $gross = round($quantity * $unitPrice, 2);

        if ($gross < $lineTotal) {
            $unitPrice = round($lineTotal / $quantity, 2);
            $gross = round($quantity * $unitPrice, 2);
        }

        $version->lines()->create([
            'description_snapshot' => Str::limit($line['description'], 500, ''),
            'quantity' => $quantity,
            'internal_unit_price' => $unitPrice,
            'line_discount' => max(0, round($gross - $lineTotal, 2)),
            'display_quantity_to_customer' => $line['display_quantity'],
            'sort_order' => $sortOrder,
        ]);
    }

    /**
     * @return array{adults: int, children: int}
     */
    private function attendeeCounts(string $split, string $totalText): array
    {
        if (preg_match('/(\d+)\s*adultos?\D+(\d+)\s*niños?/iu', $split, $matches) === 1) {
            return ['adults' => (int) $matches[1], 'children' => (int) $matches[2]];
        }

        return ['adults' => (int) $this->parseAmount($totalText), 'children' => 0];
    }

    private function packageName(string $label): ?string
    {
        $label = Str::lower(Str::ascii($label));

        foreach (['basico', 'estandar', 'premium'] as $packageName) {
            if (Str::contains($label, $packageName)) {
                return $packageName;
            }
        }

        return null;
    }

    private function parseSpanishDate(string $value): ?Carbon
    {
        $value = Str::lower(Str::ascii($value));

        if (preg_match('/(\d{1,2})\s+de\s+([a-z]+)\s+de\s+(\d{4})/u', $value, $matches) !== 1) {
            return null;
        }

        $months = [
            'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4,
            'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8,
            'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
        ];

        if (! isset($months[$matches[2]])) {
            return null;
        }

        return Carbon::create((int) $matches[3], $months[$matches[2]], (int) $matches[1])->startOfDay();
    }

    private function parseAmount(string $value): float
    {
        $amount = preg_replace('/[^0-9,.\-]/u', '', $value) ?? '';
        $amount = str_replace(',', '', $amount);

        return is_numeric($amount) ? round((float) $amount, 2) : 0;
    }

    /**
     * @return array{quantity: int, unit_price: float}|null
     */
    private function menuPrice(string $category, string $selection, int $adultCount, int $childCount): ?array
    {
        $category = Str::lower(Str::ascii($category));
        $selection = Str::lower(Str::ascii($selection));

        if (Str::contains($category, 'entrada')) {
            return ['quantity' => $adultCount, 'unit_price' => 8];
        }

        if (Str::contains($category, 'fondo')) {
            return ['quantity' => $adultCount, 'unit_price' => 30];
        }

        if (Str::contains($category, 'postre')) {
            return ['quantity' => $adultCount, 'unit_price' => 8];
        }

        if (Str::contains($category, 'bebida caliente') || Str::contains($category, 'bebidas adultos')) {
            $unitPrice = match (true) {
                Str::contains($selection, ['brasilena', 'pina colada', 'frutos']) => 5,
                Str::contains($selection, 'jugo') => 4,
                default => 3,
            };

            return ['quantity' => $adultCount, 'unit_price' => $unitPrice];
        }

        if (Str::contains($category, ['bocaditos', 'menu nino', 'infantil'])) {
            $unitPrice = match (true) {
                Str::contains($selection, ['pizzeta', 'conito']) => 10,
                Str::contains($selection, 'alita') => 12,
                default => 8,
            };

            return ['quantity' => $childCount, 'unit_price' => $unitPrice];
        }

        if (Str::contains($category, 'bebida') && (Str::contains($category, 'alcohol') || Str::contains($category, 'nino'))) {
            $unitPrice = match (true) {
                Str::contains($selection, 'jugo') => 4,
                Str::contains($selection, ['coctel', 'cocktail']) => 5,
                Str::contains($selection, ['gaseosa']) => 4,
                default => 3,
            };

            return ['quantity' => $childCount, 'unit_price' => $unitPrice];
        }

        return null;
    }

    private function contactKey(string $name, string $mobile): string
    {
        return hash('sha256', $this->normalizeName($name).'|'.preg_replace('/\D/', '', $mobile));
    }

    private function normalizeName(string $name): string
    {
        return Str::lower(Str::ascii(Str::squish($name)));
    }

    private function countFiles(string $archivePath, string $extension): int
    {
        $archive = new ZipArchive;

        if ($archive->open($archivePath) !== true) {
            return 0;
        }

        $count = 0;

        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = $archive->getNameIndex($index);

            if (is_string($name) && str_ends_with(Str::lower($name), $extension)) {
                $count++;
            }
        }

        $archive->close();

        return $count;
    }
}
