<?php

namespace Traineratwot\LaravelSignoz\Tests\Feature;

use Filament\Panel;
use Traineratwot\LaravelSignoz\Filament\SignozPlugin;
use Traineratwot\LaravelSignoz\Tests\TestCase;

class FilamentPluginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('signoz.ui_url', 'http://localhost:18081');
    }

    public function test_it_registers_only_enabled_signal_links(): void
    {
        $items = $this->navigationItems();

        self::assertSame(['SigNoz Logs', 'SigNoz Exceptions'], $this->labels($items));
        self::assertTrue($items[0]->shouldOpenUrlInNewTab());
        self::assertSame('Observability', $items[0]->getGroup());
        self::assertStringContainsString('logs/logs-explorer', $items[0]->getUrl());
        self::assertStringContainsString('exception.type', rawurldecode($items[1]->getUrl()));
    }

    public function test_it_registers_all_signal_links_when_enabled(): void
    {
        config()->set('signoz.metrics.enabled', true);
        config()->set('signoz.traces.enabled', true);

        $items = $this->navigationItems();

        self::assertSame([
            'SigNoz Logs',
            'SigNoz Metrics',
            'SigNoz Traces',
            'SigNoz Exceptions',
        ], $this->labels($items));
        self::assertStringContainsString('metrics-explorer/explorer', $items[1]->getUrl());
        self::assertStringContainsString('traces-explorer', $items[2]->getUrl());
    }

    public function test_it_does_not_register_links_without_ui_url_or_when_globally_disabled(): void
    {
        config()->set('signoz.ui_url', null);
        self::assertSame([], $this->navigationItems());

        config()->set('signoz.ui_url', 'http://localhost:18081');
        config()->set('signoz.enabled', false);
        self::assertSame([], $this->navigationItems());
    }

    private function navigationItems(): array
    {
        $panel = Panel::make();
        SignozPlugin::make()->register($panel);

        return $panel->getNavigationItems();
    }

    private function labels(array $items): array
    {
        return array_map(static fn ($item) => $item->getLabel(), $items);
    }
}
