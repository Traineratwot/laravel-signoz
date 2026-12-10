<?php

namespace Traineratwot\LaravelSignoz\Listeners;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use OpenTelemetry\API\Metrics\CounterInterface;
use OpenTelemetry\API\Metrics\HistogramInterface;
use OpenTelemetry\SemConv\Attributes\ErrorAttributes;
use OpenTelemetry\SemConv\Attributes\HttpAttributes;
use OpenTelemetry\SemConv\Attributes\UrlAttributes;
use Traineratwot\LaravelSignoz\Telemetry;

class HttpMetricsListener
{
    private ?CounterInterface $requests = null;

    private ?HistogramInterface $duration = null;

    private ?int $lastExport = null;

    public function __construct(
        private readonly Telemetry $telemetry,
        private readonly Repository $config,
    ) {}

    public function handle(RequestHandled $event): void
    {
        $route = $this->route($event->request);

        foreach ($this->config->get('signoz.metrics.http.except', []) as $pattern) {
            if (Str::is($pattern, ltrim($route, '/'))) {
                return;
            }
        }

        $attributes = [
            HttpAttributes::HTTP_REQUEST_METHOD => $event->request->method(),
            HttpAttributes::HTTP_RESPONSE_STATUS_CODE => $event->response->getStatusCode(),
            HttpAttributes::HTTP_ROUTE => $route,
            UrlAttributes::URL_SCHEME => $event->request->getScheme(),
        ];

        if ($event->response->getStatusCode() >= 500) {
            $attributes[ErrorAttributes::ERROR_TYPE] = (string) $event->response->getStatusCode();
        }

        $meter = $this->telemetry->meter('laravel-signoz.http');
        $this->requests ??= $meter->createCounter(
            'http.server.request.count',
            '{request}',
            'Number of completed HTTP requests',
        );
        $this->duration ??= $meter->createHistogram(
            'http.server.request.duration',
            's',
            'Duration of HTTP requests',
        );

        $this->requests->add(1, $attributes);
        $this->duration->record($this->duration($event->request), $attributes);
        $this->flushWhenDue();
    }

    private function route(Request $request): string
    {
        $route = $request->route();

        if ($route instanceof Route) {
            return '/'.ltrim($route->uri(), '/');
        }

        return '/'.ltrim($request->path(), '/');
    }

    private function duration(Request $request): float
    {
        $startedAt = defined('LARAVEL_START')
            ? LARAVEL_START
            : $request->server->get('REQUEST_TIME_FLOAT', microtime(true));

        return max(0, microtime(true) - $startedAt);
    }

    private function flushWhenDue(): void
    {
        $interval = max(0, (int) $this->config->get('signoz.metrics.export_interval', 10000));
        $now = hrtime(true);

        if ($this->lastExport !== null && ($now - $this->lastExport) / 1e6 < $interval) {
            return;
        }

        $this->telemetry->flushMetrics();
        $this->lastExport = $now;
    }
}
