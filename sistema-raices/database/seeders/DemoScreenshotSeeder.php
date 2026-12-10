<?php

namespace Database\Seeders;

use App\Actions\Events\CancelEvent;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Event;
use App\Models\EventTask;
use App\Models\EventType;
use App\Models\Inquiry;
use App\Models\Interaction;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\QuoteAdjustment;
use App\Models\QuoteLine;
use App\Models\QuoteVersion;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAssignment;
use App\Models\Supplier;
use App\Models\SupplierAssignment;
use App\Models\User;
use App\Models\VenueConfiguration;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class DemoScreenshotSeeder extends Seeder
{
    public function run(): void
    {
        $demoPassword = Hash::make('RaicesDemo2026!');
        $owner = User::query()->updateOrCreate(
            ['email' => 'demo.propietario@example.test'],
            ['name' => 'Propietario Demo', 'password' => $demoPassword, 'role' => 'propietario', 'is_active' => true],
        );
        $manager = User::query()->updateOrCreate(
            ['email' => 'demo.gerente@example.test'],
            ['name' => 'Gerente Demo', 'password' => $demoPassword, 'role' => 'gerente', 'is_active' => true],
        );
        User::query()->updateOrCreate(
            ['email' => 'demo.inactivo@example.test'],
            ['name' => 'Cuenta Inactiva Demo', 'password' => $demoPassword, 'role' => 'gerente', 'is_active' => false],
        );

        $client = Client::query()->updateOrCreate(
            ['mobile' => '900000001'],
            [
                'full_name' => 'Cliente Demo Raíces',
                'dni_encrypted' => '00000001',
                'address_encrypted' => 'Calle Ficticia 123, Cusco',
                'district' => 'Cusco',
                'client_type' => 'nuevo',
                'notes' => 'Registro ficticio creado para capturas de tesis.',
                'created_by' => $manager->id,
            ],
        );

        $eventType = EventType::query()->where('name', 'Baby Shower')->firstOrFail();
        $venueConfiguration = VenueConfiguration::query()->first();
        $package = Package::query()->where('name', 'estandar')->firstOrFail();
        $inquiry = Inquiry::query()->updateOrCreate(
            ['client_id' => $client->id, 'summary' => 'Consulta ficticia para capturas de tesis.'],
            [
                'event_type_id' => $eventType->id,
                'source_channel' => 'whatsapp',
                'event_date_requested' => '2026-12-03',
                'budget_reference' => 7000,
                'status' => 'cotizada',
                'assigned_user_id' => $manager->id,
            ],
        );
        $quote = Quote::query()->updateOrCreate(
            ['inquiry_id' => $inquiry->id, 'event_date' => '2026-12-03'],
            [
                'event_type_id' => $eventType->id,
                'total_attendees' => 65,
                'adult_count' => 50,
                'child_count' => 15,
                'venue_configuration_id' => $venueConfiguration?->id,
                'quote_status' => 'enviada',
                'created_by' => $manager->id,
            ],
        );
        $version = QuoteVersion::query()->firstOrCreate(
            ['quote_id' => $quote->id, 'version_number' => 1],
            [
                'package_id' => $package->id,
                'created_by' => $manager->id,
                'reason' => 'Versión preparada para demostración con promoción opcional autorizada.',
                'currency_code' => 'PEN',
                'subtotal' => 6150,
                'discount_total' => 0,
                'total' => 6150,
                'advance_percent' => 20,
                'advance_amount' => 1230,
                'event_type_name_snapshot' => 'Baby Shower',
                'event_date_snapshot' => '2026-12-03',
                'venue_configuration_name_snapshot' => $venueConfiguration?->name,
                'total_attendees_snapshot' => 65,
                'adult_count_snapshot' => 50,
                'child_count_snapshot' => 15,
                'valid_until' => now()->addDays(15),
                'is_current' => true,
            ],
        );

        $lineItems = [
            ['Alquiler Centro de Convenciones Raíces', 1, 2500, 1],
            ['Decoración Salón Principal — personalizada', 1, 2000, 2],
            ['Chiriuchu Raíces', 50, 30, 3],
            ['Pizzetas', 15, 10, 4],
        ];
        foreach ($lineItems as [$description, $quantity, $unitPrice, $sortOrder]) {
            $serviceId = Service::query()->where('name', $description)->value('id');
            QuoteLine::query()->firstOrCreate(
                ['quote_version_id' => $version->id, 'sort_order' => $sortOrder],
                [
                    'service_id' => $serviceId,
                    'description_snapshot' => $description,
                    'quantity' => $quantity,
                    'internal_unit_price' => $unitPrice,
                    'line_discount' => 0,
                    'line_total' => $quantity * $unitPrice,
                    'display_quantity_to_customer' => true,
                ],
            );
        }
        QuoteAdjustment::query()->firstOrCreate(
            ['quote_version_id' => $version->id, 'reason' => 'Promoción opcional de lunes a jueves, autorizada para demostración.'],
            [
                'adjustment_type' => 'descuento',
                'amount' => 1537.50,
                'authorized_by' => $owner->id,
                'applied_at' => now(),
            ],
        );
        $version->refresh();

        Interaction::query()->firstOrCreate(
            ['inquiry_id' => $inquiry->id, 'next_action' => 'Confirmar selección del paquete'],
            [
                'quote_id' => $quote->id,
                'user_id' => $manager->id,
                'occurred_at' => now()->subDay(),
                'channel' => 'WhatsApp',
                'outcome' => 'interesado',
                'notes' => 'La persona solicitó revisar el detalle y consultar con su familia.',
                'next_action_at' => now()->addDay(),
            ],
        );

        $mainEvent = Event::query()->firstOrCreate(
            ['client_id' => $client->id, 'event_date' => '2026-12-03'],
            [
                'quote_id' => $quote->id,
                'quote_version_id' => $version->id,
                'event_type_id' => $eventType->id,
                'venue_configuration_id' => $venueConfiguration?->id,
                'start_time' => '17:00:00',
                'end_time' => '22:00:00',
                'adult_count' => 50,
                'child_count' => 15,
                'status' => 'pending_advance',
                'hold_expires_at' => now()->addDays(10),
                'created_by' => $manager->id,
            ],
        );
        Payment::query()->firstOrCreate(
            ['event_id' => $mainEvent->id, 'notes' => 'Pago parcial ficticio de demostración.'],
            [
                'payment_type' => 'adelanto',
                'amount' => round((float) $version->advance_amount / 2, 2),
                'currency_code' => 'PEN',
                'method' => 'Transferencia',
                'paid_at' => now()->subHours(2),
                'recorded_by' => $manager->id,
                'status' => 'registrado',
            ],
        );

        $supplier = Supplier::query()->firstOrCreate(
            ['name' => 'Decoraciones Demo'],
            ['service_type' => 'Decoración', 'contact_name' => 'Contacto Ficticio', 'contact_phone' => '900000002', 'is_active' => true],
        );
        $staff = Staff::query()->firstOrCreate(
            ['full_name' => 'Personal Demo Uno'],
            ['function_name' => 'Coordinación', 'phone' => '900000003', 'is_active' => true],
        );
        SupplierAssignment::query()->firstOrCreate(
            ['event_id' => $mainEvent->id, 'supplier_id' => $supplier->id],
            [
                'item_or_service' => 'Arco decorativo y mesa principal',
                'specification' => 'Tonos crema y verde; muestra ficticia de coordinación.',
                'quantity' => 1,
                'order_deadline' => '2026-11-30 17:00:00',
                'delivery_at' => '2026-12-03 15:00:00',
                'work_schedule' => '15:00–16:30',
                'status' => 'confirmado',
                'assigned_by' => $manager->id,
            ],
        );
        StaffAssignment::query()->firstOrCreate(
            ['event_id' => $mainEvent->id, 'staff_id' => $staff->id],
            ['event_role' => 'Coordinación de salón', 'status' => 'confirmado', 'assigned_by' => $manager->id],
        );
        EventTask::query()->firstOrCreate(
            ['event_id' => $mainEvent->id, 'title' => 'Confirmar montaje de demostración'],
            [
                'task_type' => 'preparacion',
                'description' => 'Revisar distribución de mesas antes del evento ficticio.',
                'responsible_user_id' => $manager->id,
                'due_at' => '2026-12-02 17:00:00',
                'status' => 'pendiente',
            ],
        );
        Contract::query()->updateOrCreate(
            ['event_id' => $mainEvent->id, 'version_number' => 1],
            [
                'status' => 'borrador',
                'terms_snapshot' => ['nota' => 'Contrato ficticio para capturas de tesis.'],
                'total_amount' => $version->total,
                'issued_at' => now()->subDay(),
                'created_by' => $manager->id,
            ],
        );

        $calendarEvents = [
            ['2026-12-05', 'reserved', null],
            ['2026-12-08', 'in_preparation', null],
            ['2026-12-10', 'completed', null],
            ['2026-12-12', 'cancelled', null],
            ['2026-12-15', 'pending_advance', now()->subDay()],
        ];
        foreach ($calendarEvents as [$date, $status, $holdExpiresAt]) {
            $initialStatus = $status === 'cancelled' ? 'reserved' : $status;
            $event = $this->createCalendarEvent($client, $eventType, $date, $initialStatus, $manager, $holdExpiresAt);
            $this->populateCalendarEvent($event, $client, $eventType, $venueConfiguration, $package, $owner, $manager, $date, $status);
        }
    }

    private function createCalendarEvent(
        Client $client,
        EventType $eventType,
        string $date,
        string $status,
        User $user,
        ?Carbon $holdExpiresAt = null,
    ): Event {
        $event = Event::query()->firstOrCreate(
            ['client_id' => $client->id, 'event_date' => $date],
            [
                'event_type_id' => $eventType->id,
                'start_time' => '16:00:00',
                'end_time' => '21:00:00',
                'adult_count' => 30,
                'child_count' => 10,
                'status' => $status,
                'hold_expires_at' => $holdExpiresAt ?? now()->addDays(10),
                'created_by' => $user->id,
            ],
        );

        if ($event->status === 'cancelled' || $event->status === 'released') {
            return $event;
        }

        $event->forceFill([
            'event_type_id' => $eventType->id,
            'start_time' => '16:00:00',
            'end_time' => '21:00:00',
            'adult_count' => 30,
            'child_count' => 10,
            'status' => $status,
            'hold_expires_at' => $holdExpiresAt ?? now()->addDays(10),
            'created_by' => $user->id,
        ])->save();

        return $event->refresh();
    }

    private function populateCalendarEvent(
        Event $event,
        Client $client,
        EventType $eventType,
        ?VenueConfiguration $venueConfiguration,
        Package $package,
        User $owner,
        User $manager,
        string $date,
        string $status,
    ): void {
        $inquiry = Inquiry::query()->updateOrCreate(
            ['client_id' => $client->id, 'summary' => 'Consulta ficticia para el evento del '.$date.'.'],
            [
                'event_type_id' => $eventType->id,
                'source_channel' => 'whatsapp',
                'event_date_requested' => $date,
                'budget_reference' => 5000,
                'status' => 'cotizada',
                'assigned_user_id' => $manager->id,
            ],
        );
        $quote = Quote::query()->updateOrCreate(
            ['inquiry_id' => $inquiry->id, 'event_date' => $date],
            [
                'event_type_id' => $eventType->id,
                'total_attendees' => 40,
                'adult_count' => 30,
                'child_count' => 10,
                'venue_configuration_id' => $venueConfiguration?->id,
                'quote_status' => 'enviada',
                'created_by' => $manager->id,
            ],
        );
        $version = QuoteVersion::query()->firstOrCreate(
            ['quote_id' => $quote->id, 'version_number' => 1],
            [
                'package_id' => $package->id,
                'created_by' => $manager->id,
                'reason' => 'Cotización ficticia vinculada a la reserva de demostración.',
                'currency_code' => 'PEN',
                'subtotal' => 4500,
                'discount_total' => 0,
                'total' => 4500,
                'advance_percent' => 20,
                'advance_amount' => 900,
                'event_type_name_snapshot' => $eventType->name,
                'event_date_snapshot' => $date,
                'venue_configuration_name_snapshot' => $venueConfiguration?->name,
                'total_attendees_snapshot' => 40,
                'adult_count_snapshot' => 30,
                'child_count_snapshot' => 10,
                'valid_until' => now()->addDays(15),
                'is_current' => true,
            ],
        );

        $lineItems = [
            ['Alquiler Centro de Convenciones Raíces', 1, 2500, 1],
            ['Decoración Salón Principal — básica', 1, 1000, 2],
            ['Chiriuchu Raíces', 30, 30, 3],
            ['Pizzetas', 10, 10, 4],
        ];
        foreach ($lineItems as [$description, $quantity, $unitPrice, $sortOrder]) {
            QuoteLine::query()->updateOrCreate(
                ['quote_version_id' => $version->id, 'sort_order' => $sortOrder],
                [
                    'service_id' => Service::query()->where('name', $description)->value('id'),
                    'description_snapshot' => $description,
                    'quantity' => $quantity,
                    'internal_unit_price' => $unitPrice,
                    'line_discount' => 0,
                    'line_total' => $quantity * $unitPrice,
                    'display_quantity_to_customer' => true,
                ],
            );
        }

        $dayOfWeek = Carbon::parse($date)->dayOfWeekIso;
        if ($dayOfWeek <= 4) {
            QuoteAdjustment::query()->firstOrCreate(
                ['quote_version_id' => $version->id, 'reason' => 'Promoción opcional entre semana, autorizada para demostración.'],
                [
                    'adjustment_type' => 'descuento',
                    'amount' => 900,
                    'authorized_by' => $owner->id,
                    'applied_at' => now(),
                ],
            );
        }
        $version->refresh();

        $event->forceFill([
            'quote_id' => $quote->id,
            'quote_version_id' => $version->id,
            'event_type_id' => $eventType->id,
            'venue_configuration_id' => $venueConfiguration?->id,
            'adult_count' => 30,
            'child_count' => 10,
        ])->save();

        $contractStatus = match ($status) {
            'cancelled' => 'cancelado',
            'pending_advance' => 'borrador',
            default => 'vigente',
        };
        Contract::query()->updateOrCreate(
            ['event_id' => $event->id, 'version_number' => 1],
            [
                'status' => $contractStatus,
                'terms_snapshot' => ['nota' => 'Contrato ficticio para capturas de tesis.'],
                'total_amount' => $version->total,
                'issued_at' => now()->subDay(),
                'created_by' => $manager->id,
            ],
        );

        if (in_array($status, ['reserved', 'in_preparation', 'completed'], true)) {
            Payment::query()->firstOrCreate(
                ['event_id' => $event->id, 'notes' => 'Adelanto ficticio completo de demostración.'],
                [
                    'payment_type' => 'adelanto',
                    'amount' => (float) $version->advance_amount,
                    'currency_code' => 'PEN',
                    'method' => 'Transferencia',
                    'paid_at' => now()->subDay(),
                    'recorded_by' => $manager->id,
                    'status' => 'registrado',
                ],
            );
        }
        if ($status === 'completed') {
            Payment::query()->firstOrCreate(
                ['event_id' => $event->id, 'notes' => 'Saldo ficticio completado para demostración.'],
                [
                    'payment_type' => 'saldo',
                    'amount' => max(1, (float) $version->total - (float) $version->advance_amount),
                    'currency_code' => 'PEN',
                    'method' => 'Transferencia',
                    'paid_at' => now(),
                    'recorded_by' => $manager->id,
                    'status' => 'registrado',
                ],
            );
        }
        if ($status === 'cancelled') {
            $payment = Payment::query()->firstOrCreate(
                ['event_id' => $event->id, 'notes' => 'Adelanto ficticio del evento cancelado.'],
                [
                    'payment_type' => 'adelanto',
                    'amount' => 300,
                    'currency_code' => 'PEN',
                    'method' => 'Efectivo',
                    'paid_at' => now()->subDay(),
                    'recorded_by' => $manager->id,
                    'status' => 'registrado',
                ],
            );
            if ($event->status !== 'cancelled') {
                app(CancelEvent::class)->handle($event, 'Cambio de planes — registro ficticio de demostración.');
            }
            $event->refresh();
            if (! $event->refunds()->where('status', 'solicitada')->exists()) {
                $event->refunds()->firstOrCreate(
                    ['source_payment_id' => $payment->id],
                    ['amount' => 300, 'reason' => 'Devolución ficticia por cancelación.', 'status' => 'solicitada'],
                );
            }
        }

        $supplier = Supplier::query()->firstOrCreate(
            ['name' => 'Decoraciones Demo'],
            ['service_type' => 'Decoración', 'contact_name' => 'Contacto Ficticio', 'contact_phone' => '900000002', 'is_active' => true],
        );
        $staff = Staff::query()->firstOrCreate(
            ['full_name' => 'Personal Demo Uno'],
            ['function_name' => 'Coordinación', 'phone' => '900000003', 'is_active' => true],
        );
        $supplierStatus = match ($status) {
            'cancelled' => 'cancelado',
            'completed' => 'entregado',
            'pending_advance' => 'pendiente',
            default => 'confirmado',
        };
        SupplierAssignment::query()->updateOrCreate(
            ['event_id' => $event->id, 'supplier_id' => $supplier->id],
            [
                'item_or_service' => 'Decoración y mesa principal',
                'specification' => 'Tonos crema y verde; coordinación de demostración.',
                'quantity' => 1,
                'order_deadline' => Carbon::parse($date)->subDays(3),
                'delivery_at' => Carbon::parse($date)->setTime(15, 0),
                'work_schedule' => '15:00–16:30',
                'status' => $supplierStatus,
                'assigned_by' => $manager->id,
            ],
        );
        $staffStatus = match ($status) {
            'cancelled' => 'cancelado',
            'completed' => 'completado',
            'pending_advance' => 'propuesto',
            default => 'confirmado',
        };
        StaffAssignment::query()->updateOrCreate(
            ['event_id' => $event->id, 'staff_id' => $staff->id],
            ['event_role' => 'Coordinación de salón', 'status' => $staffStatus, 'assigned_by' => $manager->id],
        );
        $taskStatus = match ($status) {
            'cancelled' => 'cancelada',
            'completed' => 'completada',
            'in_preparation' => 'en_proceso',
            default => 'pendiente',
        };
        EventTask::query()->updateOrCreate(
            ['event_id' => $event->id, 'title' => 'Confirmar montaje de demostración'],
            [
                'task_type' => 'preparacion',
                'description' => 'Revisar distribución de mesas antes del evento ficticio.',
                'responsible_user_id' => $manager->id,
                'due_at' => Carbon::parse($date)->subDay()->setTime(17, 0),
                'status' => $taskStatus,
            ],
        );

        $event->refresh();
        if (! in_array($event->status, ['cancelled', 'released'], true)) {
            Event::query()->whereKey($event->id)->update(['status' => $status, 'updated_at' => now()]);
        }
    }
}
