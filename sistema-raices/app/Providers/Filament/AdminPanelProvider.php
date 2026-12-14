<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\BusinessOverview;
use App\Filament\Widgets\MonthlyRevenueChart;
use App\Filament\Widgets\OperationalModules;
use App\Filament\Widgets\RaicesCalendar;
use Asignua\FilamentThemes\Themes\Dracula;
use Asignua\FilamentThemes\Themes\Forest;
use Asignua\FilamentThemes\Themes\Nord;
use Asignua\FilamentThemes\Themes\Ocean;
use Asignua\FilamentThemes\Themes\Sunset;
use Asignua\FilamentThemes\ThemesPlugin;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Leandrocfe\FilamentApexCharts\FilamentApexChartsPlugin;
use Saade\FilamentFullCalendar\FilamentFullCalendarPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        CreateAction::configureUsing(fn (CreateAction $action) => $action->successNotificationTitle('Se guardó exitosamente'));
        EditAction::configureUsing(fn (EditAction $action) => $action->successNotificationTitle('Se guardó exitosamente'));
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->maxContentWidth(Width::Full)
            ->brandName('Centro de Convenciones Raíces')
            ->brandLogo(asset('images/raices-logo.svg'))
            ->brandLogoHeight('2.5rem')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->navigationGroups([
                NavigationGroup::make()->label('Cotizaciones y tarifas')->collapsed(),
                NavigationGroup::make()->label('Reservas y disponibilidad')->collapsed(),
                NavigationGroup::make()->label('Seguimiento de clientes y cotizaciones')->collapsed(),
                NavigationGroup::make()->label('Coordinación de proveedores y personal')->collapsed(),
                NavigationGroup::make()->label('Reportes')->collapsed(),
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                BusinessOverview::class,
                MonthlyRevenueChart::class,
                OperationalModules::class,
                RaicesCalendar::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->plugins([
                FilamentApexChartsPlugin::make(),
                FilamentFullCalendarPlugin::make()->locale('es')->timezone('America/Lima'),
                ThemesPlugin::make()
                    ->themes([Sunset::class, Ocean::class, Forest::class, Nord::class, Dracula::class])
                    ->default(Sunset::class)
                    ->defaultColor('amber')
                    ->userMenu(false)
                    ->navigation(false)
                    ->canChangeTheme(false),
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
