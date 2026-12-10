<?php

namespace App\Providers\Filament;

use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Traineratwot\LaravelSignoz\Filament\SignozPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('Laravel SigNoz')
            ->pages([
                Dashboard::class,
            ])
            ->plugins([
                SignozPlugin::make(),
            ]);
    }
}
