<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardAndQuotesPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('gerente');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('quotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inquiry_id');
            $table->string('quote_number');
            $table->foreignId('event_type_id')->nullable();
            $table->date('event_date')->nullable();
            $table->unsignedSmallInteger('adult_count')->default(0);
            $table->unsignedSmallInteger('child_count')->default(0);
            $table->unsignedSmallInteger('total_attendees')->default(0);
            $table->string('quote_status')->default('borrador');
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('event_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_type_id')->nullable();
            $table->date('event_date');
            $table->string('status');
        });

        Schema::create('theme_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('panel_id', 64);
            $table->string('subject_type', 120)->default('');
            $table->string('subject_id', 64)->default('');
            $table->string('theme', 64)->nullable();
            $table->string('color', 32)->nullable();
            $table->timestamps();
        });
    }

    public function test_dashboard_shows_the_five_named_first_version_modules(): void
    {
        $user = User::factory()->create([
            'role' => 'gerente',
            'is_active' => true,
        ]);
        $this->assertTrue($user->is_active);
        $this->actingAs($user);

        $response = $this->get('/admin');
        $response
            ->assertOk()
            ->assertSeeText('Cotizaciones y tarifas')
            ->assertSeeText('Reservas y disponibilidad')
            ->assertSeeText('Seguimiento de clientes y cotizaciones')
            ->assertSeeText('Coordinación de proveedores y personal')
            ->assertSeeText('Reportes');
        $response
            ->assertSee('/admin/quotes')
            ->assertSee('/admin/events')
            ->assertSee('/admin/interactions')
            ->assertSee('/admin/coordination')
            ->assertSee('/admin/reports');
    }

    public function test_quotes_list_page_loads_for_an_active_panel_user(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => 'gerente',
            'is_active' => true,
        ]));

        $this->get('/admin/quotes')->assertOk();
    }

    public function test_active_owner_has_the_same_panel_entry_as_an_active_manager(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => 'propietario',
            'is_active' => true,
        ]));

        $this->get('/admin')->assertOk();
    }

    public function test_reports_page_shows_operational_charts_and_in_scope_exports(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => 'gerente',
            'is_active' => true,
        ]));

        $this->get('/admin/reports')
            ->assertOk()
            ->assertSeeText('Informes')
            ->assertSeeText('Cotizaciones por estado')
            ->assertSeeText('Reservas por mes')
            ->assertSeeText('Reservas por tipo de evento')
            ->assertSeeText('Descargar cotizaciones')
            ->assertSeeText('Descargar reservas')
            ->assertSeeText('Descargar eventos')
            ->assertDontSeeText('Descargar adelantos');
    }

    public function test_inactive_panel_user_cannot_access_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => 'gerente',
            'is_active' => false,
        ]));

        $this->get('/admin')->assertForbidden();
    }
}
