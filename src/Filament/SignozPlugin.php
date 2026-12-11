<?php

namespace Traineratwot\LaravelSignoz\Filament;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Traineratwot\LaravelSignoz\Support\SignozUrl;

class SignozPlugin implements Plugin
{
    protected bool|Closure $isHidden = false;

    public static function make(): static
    {
        return new static;
    }

    public function hidden(bool|Closure $condition = true): static
    {
        $this->isHidden = $condition;

        return $this;
    }

    public function getId(): string
    {
        return 'traineratwot-signoz';
    }

    public function register(Panel $panel): void
    {
        $baseUrl = trim((string) config('signoz.ui_url', ''));

        if ($baseUrl === '' || ! config('signoz.enabled', true)) {
            return;
        }

        $serviceName = (string) config('signoz.service.name', 'laravel');
        $environment = (string) config('signoz.service.environment', 'production');
        $group = config('signoz.filament.navigation_group', 'Observability');
        $sort = (int) config('signoz.filament.navigation_sort', 5000);
        $items = [];

        if (config('signoz.logs.enabled', true)) {
            $items[] = $this->item('SigNoz Logs', SignozUrl::logs($baseUrl, $serviceName, environment: $environment), Heroicon::DocumentText, $group, $sort);
        }

        if (config('signoz.metrics.enabled', true)) {
            $items[] = $this->item('SigNoz Metrics', SignozUrl::metrics($baseUrl, $serviceName, $environment), Heroicon::ChartBar, $group, $sort + 1);
        }

        if (config('signoz.traces.enabled', true)) {
            $items[] = $this->item('SigNoz Traces', SignozUrl::traces($baseUrl, $serviceName, $environment), Heroicon::ArrowsRightLeft, $group, $sort + 2);
        }

        if (config('signoz.exceptions.enabled', true)) {
            $items[] = $this->item('SigNoz Exceptions', SignozUrl::exceptions($baseUrl, $serviceName, $environment), Heroicon::ExclamationTriangle, $group, $sort + 3);
        }

        $panel->navigationItems($items);
    }

    public function boot(Panel $panel): void {}

    private function item(string $label, string $url, Heroicon $icon, string $group, int $sort): NavigationItem
    {
        return NavigationItem::make($label)
            ->url($url, true)
            ->icon($icon)
            ->group($group)
            ->sort($sort)
            ->hidden($this->isHidden);
    }
}
