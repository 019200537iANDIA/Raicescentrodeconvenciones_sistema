<?php

namespace App\Console\Commands;

use App\Models\Event;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('events:release-expired-holds')]
#[Description('Libera las fechas retenidas por reservas sin adelanto cuyo plazo ya venció.')]
class ReleaseExpiredEventHolds extends Command
{
    public function handle(): int
    {
        $released = Event::query()
            ->where('status', 'pending_advance')
            ->whereNull('advance_paid_at')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->update(['status' => 'released', 'released_at' => now(), 'updated_at' => now()]);

        $this->info("Fechas liberadas: {$released}.");

        return self::SUCCESS;
    }
}
