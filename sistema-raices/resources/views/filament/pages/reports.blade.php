<x-filament-panels::page>
    <div class="space-y-6">
        <section class="rounded-2xl border border-rose-200 bg-gradient-to-r from-rose-50 via-white to-orange-50 p-6 shadow-sm dark:border-rose-900/60 dark:from-gray-900 dark:via-gray-900 dark:to-rose-950/30 sm:p-8">
            <p class="text-sm font-semibold uppercase tracking-[0.14em] text-rose-700 dark:text-rose-300">Reportes operativos</p>
            <h2 class="mt-2 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">Resumen para la operación</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-gray-600 dark:text-gray-300">Compara cotizaciones y reservas, y descarga los datos para su revisión.</p>
        </section>

        <section aria-labelledby="report-exports-heading">
            <div class="mb-4">
                <h3 id="report-exports-heading" class="text-lg font-semibold text-gray-950 dark:text-white">Descargar información</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Archivos CSV generados directamente desde los registros del sistema.</p>
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <article class="rounded-xl border border-amber-200 bg-white p-5 shadow-sm dark:border-amber-900/60 dark:bg-gray-900">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300">
                        <x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5" />
                    </div>
                    <h4 class="mt-4 font-semibold text-gray-950 dark:text-white">Cotizaciones</h4>
                    <p class="mt-1 min-h-10 text-sm leading-5 text-gray-600 dark:text-gray-300">Cliente, evento, fecha, estado y total cotizado.</p>
                    <x-filament::button wire:click="downloadReport('quotes')" class="mt-4 w-full" icon="heroicon-o-arrow-down-tray">
                        Descargar cotizaciones
                    </x-filament::button>
                </article>

                <article class="rounded-xl border border-teal-200 bg-white p-5 shadow-sm dark:border-teal-900/60 dark:bg-gray-900">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-teal-50 text-teal-700 dark:bg-teal-950/50 dark:text-teal-300">
                        <x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" />
                    </div>
                    <h4 class="mt-4 font-semibold text-gray-950 dark:text-white">Reservas</h4>
                    <p class="mt-1 min-h-10 text-sm leading-5 text-gray-600 dark:text-gray-300">Fecha, horario, cliente, evento, estado y total cotizado.</p>
                    <x-filament::button wire:click="downloadReport('reservations')" class="mt-4 w-full" color="success" icon="heroicon-o-arrow-down-tray">
                        Descargar reservas
                    </x-filament::button>
                </article>

                <article class="rounded-xl border border-violet-200 bg-white p-5 shadow-sm dark:border-violet-900/60 dark:bg-gray-900">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-violet-50 text-violet-700 dark:bg-violet-950/50 dark:text-violet-300">
                        <x-filament::icon icon="heroicon-o-sparkles" class="h-5 w-5" />
                    </div>
                    <h4 class="mt-4 font-semibold text-gray-950 dark:text-white">Eventos</h4>
                    <p class="mt-1 min-h-10 text-sm leading-5 text-gray-600 dark:text-gray-300">Fechas, clientes, tipos de evento, estados y totales cotizados.</p>
                    <x-filament::button wire:click="downloadReport('events')" class="mt-4 w-full" color="gray" icon="heroicon-o-arrow-down-tray">
                        Descargar eventos
                    </x-filament::button>
                </article>
            </div>
        </section>
    </div>
</x-filament-panels::page>
