<?php

namespace JeffersonGoncalves\Filament\ScannerGuard;

use Filament\Support\Assets\Css;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class ScannerGuardServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('filament-scanner-guard')
            ->hasTranslations()
            ->hasViews();
    }

    public function packageBooted(): void
    {
        // The fleet map's layout and edges (FleetMapPage); every class is prefixed sg-map.
        FilamentAsset::register([
            Css::make('filament-scanner-guard', __DIR__.'/../resources/dist/filament-scanner-guard.css'),
            Js::make('filament-scanner-guard', __DIR__.'/../resources/js/filament-scanner-guard.js'),
        ], 'jeffersongoncalves/filament-scanner-guard');
    }
}
