<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ReportsExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('full_name');
        });
        Schema::create('inquiries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id');
        });
        Schema::create('event_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('quotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inquiry_id');
            $table->string('quote_number');
            $table->foreignId('event_type_id')->nullable();
            $table->date('event_date');
            $table->unsignedInteger('total_attendees');
            $table->string('quote_status');
            $table->softDeletes();
        });
        Schema::create('quote_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_id');
            $table->boolean('is_current');
            $table->unsignedInteger('version_number');
            $table->decimal('total', 10, 2);
        });
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id');
            $table->foreignId('event_type_id')->nullable();
            $table->foreignId('quote_version_id')->nullable();
            $table->date('event_date');
            $table->time('start_time')->nullable();
            $table->string('status');
            $table->timestamp('hold_expires_at')->nullable();
        });
    }

    public function test_three_operational_csv_reports_download_with_headers_and_database_rows(): void
    {
        DB::table('clients')->insert(['id' => 1, 'full_name' => 'Cliente de prueba']);
        DB::table('inquiries')->insert(['id' => 1, 'client_id' => 1]);
        DB::table('event_types')->insert(['id' => 1, 'name' => 'Matrimonio']);
        DB::table('quotes')->insert([
            'id' => 1, 'inquiry_id' => 1, 'quote_number' => 'COT-PRUEBA', 'event_type_id' => 1,
            'event_date' => '2026-12-07', 'total_attendees' => 50, 'quote_status' => 'aceptada',
        ]);
        DB::table('quote_versions')->insert([
            'id' => 1, 'quote_id' => 1, 'is_current' => true, 'version_number' => 2, 'total' => 5000,
        ]);
        DB::table('events')->insert([
            ['id' => 1, 'client_id' => 1, 'event_type_id' => 1, 'quote_version_id' => 1, 'event_date' => '2026-12-07', 'start_time' => '18:00', 'status' => 'pending_advance'],
            ['id' => 2, 'client_id' => 1, 'event_type_id' => 1, 'quote_version_id' => 1, 'event_date' => '2026-12-08', 'start_time' => '19:00', 'status' => 'completed'],
        ]);
        $reports = app(Reports::class);
        $expected = [
            'quotes' => ['cotizaciones-', 'N.° cotización', 'COT-PRUEBA'],
            'reservations' => ['reservas-', 'Fecha', 'Cliente de prueba'],
            'events' => ['eventos-', 'Fecha', 'Cliente de prueba'],
        ];

        foreach ($expected as $type => [$filename, $header, $rowValue]) {
            $response = $reports->downloadReport($type);
            $this->assertStringContainsString($filename, $response->headers->get('content-disposition'));

            ob_start();
            $response->sendContent();
            $csv = (string) ob_get_clean();

            $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
            $this->assertStringContainsString($header, $csv);
            $this->assertStringContainsString($rowValue, $csv);
        }
    }

    public function test_advance_export_is_not_available_in_the_operational_scope(): void
    {
        $this->expectException(NotFoundHttpException::class);

        app(Reports::class)->downloadReport('advances');
    }
}
