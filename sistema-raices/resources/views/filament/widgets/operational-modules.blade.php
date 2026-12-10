<x-filament-widgets::widget>
    <div class="space-y-6">
        <header class="rounded-2xl border border-amber-200 bg-gradient-to-r from-amber-50 via-white to-orange-50 px-6 py-7 shadow-sm dark:border-amber-900/60 dark:from-gray-900 dark:via-gray-900 dark:to-amber-950/30 sm:px-8">
            <p class="text-sm font-semibold uppercase tracking-[0.16em] text-amber-700 dark:text-amber-400">
                Centro de Convenciones Raíces
            </p>
            <h1 class="mt-2 text-2xl font-bold tracking-tight text-gray-950 dark:text-white sm:text-3xl">
                Panel operativo
            </h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-gray-600 dark:text-gray-300">
                Selecciona un módulo para continuar con la gestión del evento.
            </p>
        </header>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 2xl:grid-cols-3">
            @php
                $modules = [
                    [
                        'number' => '01',
                        'title' => 'Cotizaciones y tarifas',
                        'description' => 'Elabora cotizaciones con los tipos de evento, paquetes y tarifas del catálogo.',
                        'action' => 'Gestionar cotizaciones',
                        'url' => route('filament.admin.resources.quotes.index'),
                        'icon' => 'heroicon-o-document-text',
                        'accent' => '#d97706',
                        'soft' => '#fff7ed',
                    ],
                    [
                        'number' => '02',
                        'title' => 'Reservas y disponibilidad',
                        'description' => 'Registra reservas y revisa las fechas ocupadas en el calendario.',
                        'action' => 'Gestionar reservas',
                        'url' => route('filament.admin.resources.events.index'),
                        'icon' => 'heroicon-o-calendar-days',
                        'accent' => '#0f766e',
                        'soft' => '#f0fdfa',
                    ],
                    [
                        'number' => '03',
                        'title' => 'Seguimiento de clientes y cotizaciones',
                        'description' => 'Registra y consulta los contactos relacionados con clientes y cotizaciones.',
                        'action' => 'Abrir seguimiento',
                        'url' => route('filament.admin.resources.interactions.index'),
                        'icon' => 'heroicon-o-chat-bubble-left-right',
                        'accent' => '#0369a1',
                        'soft' => '#f0f9ff',
                    ],
                    [
                        'number' => '04',
                        'title' => 'Coordinación de proveedores y personal',
                        'description' => 'Revisa las próximas reservas y organiza sus asignaciones de proveedores y personal.',
                        'action' => 'Revisar coordinación',
                        'url' => route('filament.admin.pages.coordination'),
                        'icon' => 'heroicon-o-user-group',
                        'accent' => '#6d28d9',
                        'soft' => '#f5f3ff',
                    ],
                    [
                        'number' => '05',
                        'title' => 'Reportes operativos',
                        'description' => 'Consulta y descarga información de cotizaciones, reservas y eventos.',
                        'action' => 'Abrir reportes',
                        'url' => route('filament.admin.pages.reports'),
                        'icon' => 'heroicon-o-chart-bar',
                        'accent' => '#be123c',
                        'soft' => '#fff1f2',
                    ],
                ];
            @endphp

            @foreach ($modules as $module)
                <article class="group relative flex min-h-56 flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white p-6 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-md dark:border-gray-700 dark:bg-gray-900">
                    <div class="absolute inset-x-0 top-0 h-1" style="background-color: {{ $module['accent'] }}"></div>

                    <div class="flex items-start justify-between gap-4">
                        <div class="flex h-12 w-12 items-center justify-center rounded-xl ring-1 ring-inset ring-black/5 dark:ring-white/10" style="background-color: {{ $module['soft'] }}; color: {{ $module['accent'] }}">
                            <x-filament::icon :icon="$module['icon']" class="h-6 w-6" />
                        </div>
                        <span class="text-xs font-bold tracking-[0.14em] text-gray-400 dark:text-gray-500">
                            {{ $module['number'] }}
                        </span>
                    </div>

                    <div class="mt-5 flex-1">
                        <h2 class="text-base font-semibold leading-6 text-gray-950 dark:text-white">
                            {{ $module['title'] }}
                        </h2>
                        <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
                            {{ $module['description'] }}
                        </p>
                    </div>

                    <a href="{{ $module['url'] }}" class="mt-5 inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-gray-950 px-4 py-2 text-sm font-semibold text-white transition hover:bg-gray-800 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2 dark:bg-white dark:text-gray-950 dark:hover:bg-gray-200 dark:focus:ring-offset-gray-900">
                        {{ $module['action'] }}
                        <x-filament::icon icon="heroicon-m-arrow-right" class="h-4 w-4" />
                    </a>
                </article>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
