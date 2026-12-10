<x-filament-panels::page>
    <div class="space-y-6">
        <section class="rounded-2xl border border-violet-200 bg-gradient-to-r from-violet-50 via-white to-indigo-50 p-6 shadow-sm dark:border-violet-900/60 dark:from-gray-900 dark:via-gray-900 dark:to-violet-950/30 sm:p-8">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.14em] text-violet-700 dark:text-violet-300">Coordinación de proveedores y personal</p>
                    <h2 class="mt-2 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">Preparación de eventos</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-gray-600 dark:text-gray-300">Revisa las próximas reservas y completa las asignaciones desde cada evento.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-filament::button tag="a" :href="route('filament.admin.resources.suppliers.index')" color="gray" icon="heroicon-o-truck">
                        Proveedores
                    </x-filament::button>
                    <x-filament::button tag="a" :href="route('filament.admin.resources.staff.index')" color="gray" icon="heroicon-o-user-group">
                        Personal
                    </x-filament::button>
                </div>
            </div>
        </section>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Próximos eventos</p>
                <p class="mt-2 text-3xl font-bold text-gray-950 dark:text-white">{{ $upcomingCount }}</p>
            </div>
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 shadow-sm dark:border-amber-900/60 dark:bg-amber-950/30">
                <p class="text-sm font-medium text-amber-900 dark:text-amber-200">Sin proveedor asignado</p>
                <p class="mt-2 text-3xl font-bold text-amber-950 dark:text-amber-100">{{ $withoutSuppliersCount }}</p>
            </div>
            <div class="rounded-xl border border-sky-200 bg-sky-50 p-5 shadow-sm dark:border-sky-900/60 dark:bg-sky-950/30">
                <p class="text-sm font-medium text-sky-900 dark:text-sky-200">Sin personal asignado</p>
                <p class="mt-2 text-3xl font-bold text-sky-950 dark:text-sky-100">{{ $withoutStaffCount }}</p>
            </div>
        </div>

        <x-filament::section heading="Reservas próximas" description="Abre una reserva para revisar o completar sus asignaciones.">
            <div class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($events as $event)
                    @php
                        $status = match ($event->status) {
                            'pending_advance' => ['Separada', 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200'],
                            default => ['Confirmada', 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200'],
                        };
                    @endphp
                    <article class="flex flex-col gap-4 py-4 first:pt-0 last:pb-0 md:flex-row md:items-center md:justify-between">
                        <div class="flex min-w-0 items-start gap-4">
                            <div class="w-16 shrink-0 rounded-xl bg-violet-50 px-2 py-2 text-center dark:bg-violet-950/50">
                                <span class="block text-xs font-semibold uppercase text-violet-700 dark:text-violet-300">{{ $event->event_date->translatedFormat('M') }}</span>
                                <span class="block text-2xl font-bold leading-7 text-gray-950 dark:text-white">{{ $event->event_date->format('d') }}</span>
                            </div>
                            <div class="min-w-0">
                                <h3 class="truncate font-semibold text-gray-950 dark:text-white">{{ $event->client?->full_name ?? 'Cliente no disponible' }}</h3>
                                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                                    {{ $event->eventType?->name ?? 'Evento' }}
                                    @if ($event->start_time)
                                        <span class="text-gray-400">·</span> {{ substr((string) $event->start_time, 0, 5) }}
                                    @endif
                                    @if ($event->venueConfiguration)
                                        <span class="text-gray-400">·</span> {{ $event->venueConfiguration->name }}
                                    @endif
                                </p>
                                <div class="mt-2 flex flex-wrap gap-2 text-xs font-medium">
                                    <span class="rounded-full bg-violet-50 px-2.5 py-1 text-violet-800 dark:bg-violet-950/50 dark:text-violet-200">{{ $event->supplier_assignments_count }} proveedores</span>
                                    <span class="rounded-full bg-sky-50 px-2.5 py-1 text-sky-800 dark:bg-sky-950/50 dark:text-sky-200">{{ $event->staff_assignments_count }} personal</span>
                                    <span class="rounded-full px-2.5 py-1 {{ $status[1] }}">{{ $status[0] }}</span>
                                </div>
                            </div>
                        </div>

                        <x-filament::button
                            tag="a"
                            :href="\App\Filament\Resources\Events\EventResource::getUrl('index', ['tableAction' => 'edit', 'tableActionRecord' => $event->getKey()])"
                            color="primary"
                            icon="heroicon-o-pencil-square"
                        >
                            Revisar asignaciones
                        </x-filament::button>
                    </article>
                @empty
                    <div class="rounded-xl border border-dashed border-gray-300 px-6 py-12 text-center dark:border-gray-700">
                        <p class="font-semibold text-gray-900 dark:text-white">No hay reservas próximas</p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Las próximas reservas aparecerán aquí para coordinar sus recursos.</p>
                    </div>
                @endforelse
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
