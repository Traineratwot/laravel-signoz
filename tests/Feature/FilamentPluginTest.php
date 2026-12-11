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
        self::assertStringContainsString('/exceptions?', $items[1]->getUrl());
        self::assertStringNotContainsString('/logs/logs-explorer', $items[1]->getUrl());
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

        foreach ($items as $item) {
            $url = rawurldecode($item->getUrl());
            self::assertStringContainsString('deployment.environment.name', $url);
            self::assertStringContainsString('testing', $url);
        }
    }

    public function test_it_does_not_register_links_without_ui_url_or_when_globally_disabled(): void
    {
        config()->set('signoz.ui_url', null);
        self::assertSame([], $this->navigationItems());

        config()->set('signoz.ui_url', 'http://localhost:18081');
        config()->set('signoz.enabled', false);
        self::assertSame([], $this->navigationItems());
    }

    public function test_it_hides_all_links_when_hidden_condition_is_true(): void
    {
        $items = $this->navigationItems(SignozPlugin::make()->hidden());

        self::assertNotEmpty($items);

        foreach ($items as $item) {
            self::assertTrue($item->isHidden());
        }
    }

    public function test_it_evaluates_hidden_condition_when_navigation_is_built(): void
    {
        $isHidden = false;
        $plugin = SignozPlugin::make()->hidden(static function () use (&$isHidden): bool {
            return $isHidden;
        });

        $items = $this->navigationItems($plugin);

        self::assertTrue($items[0]->isVisible());

        $isHidden = true;

        self::assertFalse($items[0]->isVisible());
    }

    private function navigationItems(?SignozPlugin $plugin = null): array
    {
        $panel = Panel::make();
        ($plugin ?? SignozPlugin::make())->register($panel);

        return $panel->getNavigationItems();
    }

    private function labels(array $items): array
    {
        return array_map(static fn ($item) => $item->getLabel(), $items);
    }
}
