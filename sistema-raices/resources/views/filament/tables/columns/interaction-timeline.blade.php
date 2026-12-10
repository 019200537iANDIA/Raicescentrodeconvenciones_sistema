@php
    $interaction = $getRecord();
    $channel = match ($interaction->channel) {
        'llamada' => 'Llamada telefónica',
        'whatsapp' => 'WhatsApp',
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'presencial' => 'Reunión presencial',
        'correo' => 'Correo electrónico',
        default => ucfirst($interaction->channel),
    };
    $outcome = match ($interaction->outcome) {
        'sin_respuesta' => 'Sin respuesta',
        'pendiente' => 'Pendiente',
        'interesado' => 'Interesado',
        'acepta' => 'Acepta',
        'rechaza' => 'Rechaza',
        'solicita_cambios' => 'Solicita cambios',
        default => 'Otro resultado',
    };
    $outcomeColor = match ($interaction->outcome) {
        'acepta', 'interesado' => 'bg-emerald-50 text-emerald-800 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
        'rechaza', 'sin_respuesta' => 'bg-rose-50 text-rose-800 ring-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:ring-rose-900',
        'solicita_cambios' => 'bg-amber-50 text-amber-800 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
        default => 'bg-sky-50 text-sky-800 ring-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-900',
    };
@endphp

<div class="raices-interaction-timeline">
    <div class="raices-interaction-timeline__rail">
        <span class="raices-interaction-timeline__dot"></span>
    </div>

    <article class="raices-interaction-timeline__card">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    {{ $interaction->occurred_at?->translatedFormat('l d/m/Y · H:i') }}
                </p>
                <h3 class="mt-1 truncate text-base font-semibold text-gray-950 dark:text-white">
                    {{ $interaction->inquiry?->client?->full_name ?? 'Cliente no disponible' }}
                </h3>
                <p class="mt-0.5 text-sm text-gray-600 dark:text-gray-300">
                    {{ $interaction->inquiry?->eventType?->name ?? 'Consulta' }}
                    @if ($interaction->quote)
                        <span class="text-gray-400">·</span> Cotización {{ $interaction->quote->quote_number }}
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <span class="inline-flex items-center rounded-full bg-teal-50 px-2.5 py-1 text-xs font-semibold text-teal-800 ring-1 ring-inset ring-teal-200 dark:bg-teal-950/40 dark:text-teal-300 dark:ring-teal-900">
                    {{ $channel }}
                </span>
                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset {{ $outcomeColor }}">
                    {{ $outcome }}
                </span>
            </div>
        </div>

        <div class="mt-4 rounded-lg bg-gray-50 px-4 py-3 dark:bg-gray-800/70">
            <p class="text-[0.68rem] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Nota interna</p>
            <p class="mt-1 whitespace-pre-line text-sm leading-6 text-gray-800 dark:text-gray-200">{{ $interaction->notes }}</p>
        </div>

        @if ($interaction->next_action || $interaction->next_action_at)
            <div class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                <span class="font-semibold text-amber-800 dark:text-amber-300">Próximo contacto:</span>
                <span class="text-gray-800 dark:text-gray-200">{{ $interaction->next_action ?: 'Actividad por definir' }}</span>
                @if ($interaction->next_action_at)
                    <span class="text-gray-500 dark:text-gray-400">· {{ $interaction->next_action_at->translatedFormat('d/m/Y · H:i') }}</span>
                @endif
            </div>
        @endif

        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
            Responsable: {{ $interaction->user?->name ?? 'Sin asignar' }}
        </p>
    </article>
</div>
