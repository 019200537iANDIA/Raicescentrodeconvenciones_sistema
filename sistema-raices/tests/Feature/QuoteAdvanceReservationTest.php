<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Support\Quotes\WeekdayPromotion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class QuoteAdvanceReservationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('quote_versions', function (Blueprint $table): void {
            $table->id();
            $table->decimal('advance_amount', 10, 2);
        });
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_version_id')->nullable();
            $table->string('status');
            $table->timestamp('hold_expires_at')->nullable();
            $table->timestamp('advance_paid_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id');
            $table->string('payment_type');
            $table->string('status');
            $table->decimal('amount', 10, 2);
            $table->timestamp('paid_at')->nullable();
        });
    }

    public function test_partial_quote_advance_does_not_reserve_until_agreed_amount_is_paid(): void
    {
        $versionId = DB::table('quote_versions')->insertGetId(['advance_amount' => 300]);
        $eventId = DB::table('events')->insertGetId([
            'quote_version_id' => $versionId,
            'status' => 'pending_advance',
            'hold_expires_at' => now()->addDays(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payments')->insert([
            'event_id' => $eventId, 'payment_type' => 'adelanto', 'status' => 'registrado', 'amount' => 250,
            'paid_at' => now()->subDay(),
        ]);

        $event = Event::query()->findOrFail($eventId);
        $event->syncReservationPaymentState();
        $this->assertSame('pending_advance', $event->fresh()->status);
        $this->assertNull($event->fresh()->advance_paid_at);

        DB::table('payments')->insert([
            'event_id' => $eventId, 'payment_type' => 'adelanto', 'status' => 'registrado', 'amount' => 50,
            'paid_at' => now(),
        ]);
        $event->syncReservationPaymentState();

        $this->assertSame('reserved', $event->fresh()->status);
        $this->assertNotNull($event->fresh()->advance_paid_at);
    }

    public function test_expired_hold_command_releases_only_pending_events_without_an_advance(): void
    {
        $expiredId = DB::table('events')->insertGetId([
            'status' => 'pending_advance', 'hold_expires_at' => now()->subMinute(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $currentId = DB::table('events')->insertGetId([
            'status' => 'pending_advance', 'hold_expires_at' => now()->addDay(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('events:release-expired-holds')->expectsOutput('Fechas liberadas: 1.')->assertSuccessful();

        $this->assertSame('released', Event::query()->findOrFail($expiredId)->status);
        $this->assertNotNull(Event::query()->findOrFail($expiredId)->released_at);
        $this->assertSame('pending_advance', Event::query()->findOrFail($currentId)->status);
    }

    public function test_weekday_promotion_is_a_percentage_of_the_full_quote_total(): void
    {
        $promotion = app(WeekdayPromotion::class);
        $promotion->validate(25, '2026-11-23');

        $this->assertSame(308.63, $promotion->amount(1234.50, 25));
        $this->expectException(ValidationException::class);
        $promotion->validate(25, '2026-11-27');
    }
}
