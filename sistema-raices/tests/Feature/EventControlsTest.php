<?php

namespace Tests\Feature;

use App\Actions\Events\CancelEvent;
use App\Models\Event;
use App\Models\Interaction;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EventControlsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->date('event_date');
            $table->string('status');
            $table->date('active_event_date')->storedAs("CASE WHEN status IN ('cancelled','released','completed') THEN NULL ELSE event_date END");
            $table->unique('active_event_date', 'events_one_active_reservation_per_date');
            $table->timestamp('hold_expires_at')->nullable();
            $table->timestamp('advance_paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id');
            $table->string('status');
            $table->decimal('amount', 10, 2);
        });
        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id');
            $table->foreignId('source_payment_id')->nullable();
            $table->decimal('amount', 10, 2);
            $table->text('reason');
            $table->string('status');
            $table->foreignId('requested_by')->nullable();
            $table->foreignId('approved_by')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->string('receipt_path')->nullable();
            $table->timestamps();
        });
        Schema::create('interactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inquiry_id');
            $table->foreignId('quote_id')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->timestamp('occurred_at');
            $table->string('channel');
            $table->string('outcome');
            $table->text('notes');
            $table->string('next_action')->nullable();
            $table->timestamp('next_action_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_database_rejects_two_active_events_on_the_same_date_and_reuses_cancelled_date(): void
    {
        $existing = Event::query()->create([
            'event_date' => '2026-12-07',
            'status' => 'pending_advance',
        ]);

        try {
            Event::query()->create([
                'event_date' => '2026-12-07',
                'status' => 'pending_advance',
            ]);
            $this->fail('La base permitió dos eventos activos para la misma fecha.');
        } catch (QueryException) {
            $this->assertDatabaseCount('events', 1);
        }

        $existing->update(['status' => 'cancelled']);
        $newReservation = Event::query()->create([
            'event_date' => '2026-12-07',
            'status' => 'pending_advance',
        ]);

        $this->assertSame('pending_advance', $newReservation->status);
        $this->assertDatabaseCount('events', 2);
    }

    public function test_cancelling_event_requests_refund_of_registered_payments_net_of_paid_refunds(): void
    {
        $event = Event::query()->create([
            'event_date' => '2026-12-07',
            'status' => 'reserved',
        ]);
        DB::table('payments')->insert([
            'event_id' => $event->id,
            'status' => 'registrado',
            'amount' => 800,
        ]);
        DB::table('refunds')->insert([
            'event_id' => $event->id,
            'amount' => 100,
            'reason' => 'Devolución parcial anterior',
            'status' => 'pagada',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CancelEvent::class)->handle($event, 'El cliente canceló el evento.');

        $this->assertSame('cancelled', $event->fresh()->status);
        $this->assertDatabaseHas('refunds', [
            'event_id' => $event->id,
            'amount' => 700,
            'status' => 'solicitada',
        ]);
    }

    public function test_follow_up_interaction_keeps_notes_and_next_contact_date(): void
    {
        $nextContactAt = now()->addDays(2)->startOfMinute();
        $interaction = Interaction::query()->create([
            'inquiry_id' => 12,
            'occurred_at' => now(),
            'channel' => 'whatsapp',
            'outcome' => 'pendiente',
            'notes' => 'Se enviará una propuesta actualizada.',
            'next_action' => 'Llamar para confirmar recepción',
            'next_action_at' => $nextContactAt,
        ]);

        $this->assertSame('Se enviará una propuesta actualizada.', $interaction->fresh()->notes);
        $this->assertSame('Llamar para confirmar recepción', $interaction->fresh()->next_action);
        $this->assertSame($nextContactAt->toDateTimeString(), $interaction->fresh()->next_action_at->toDateTimeString());
    }
}
