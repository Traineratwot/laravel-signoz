<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use Traineratwot\LaravelSignoz\Facades\Signoz;

class DemoTelemetry
{
    public function all(): array
    {
        return $this->flush([
            'status' => 'ok',
            'signals' => [
                'logs' => $this->emitLogs(),
                'metrics' => $this->emitMetrics(),
                'traces' => $this->emitTrace(),
                'exceptions' => $this->emitException(),
            ],
        ]);
    }

    public function logs(): array
    {
        return $this->flush($this->emitLogs());
    }

    public function metrics(): array
    {
        return $this->flush($this->emitMetrics());
    }

    public function trace(): array
    {
        return $this->flush($this->emitTrace());
    }

    public function exception(): array
    {
        return $this->flush($this->emitException());
    }

    private function emitLogs(): array
    {
        Log::info('Demo info log', [
            'demo' => ['action' => 'logs', 'number' => 42],
        ]);
        Log::warning('Demo warning log', ['source' => 'laravel-example']);

        return [
            'messages' => ['Demo info log', 'Demo warning log'],
        ];
    }

    private function emitMetrics(): array
    {
        $meter = Signoz::meter('laravel-signoz-example');
        $duration = random_int(10, 250) / 1000;

        $meter->createCounter('demo.operations', '{operation}', 'Demo operations')->add(1, [
            'operation' => 'custom-metric',
        ]);
        $meter->createHistogram('demo.operation.duration', 's', 'Demo operation duration')->record($duration, [
            'operation' => 'custom-metric',
        ]);

        return [
            'counter' => 'demo.operations',
            'histogram' => 'demo.operation.duration',
            'duration' => $duration,
        ];
    }

    private function emitTrace(): array
    {
        $span = Signoz::tracer('laravel-signoz-example')->spanBuilder('demo.operation')->startSpan();
        $scope = $span->activate();

        try {
            DB::table('demo_entries')->insertOrIgnore([
                'id' => 1,
                'name' => 'SigNoz demo',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $entry = DB::table('demo_entries')->find(1);

            Http::fake([
                'https://demo.test/*' => Http::response(['status' => 'ok']),
            ]);
            $response = Http::get('https://demo.test/trace');

            $span->setAttribute('demo.answer', $entry->name);

            return [
                'span' => 'demo.operation',
                'database' => $entry->name,
                'http_client' => $response->status(),
            ];
        } catch (Throwable $exception) {
            $span->recordException($exception);

            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    private function emitException(): array
    {
        try {
            throw new RuntimeException('Demo exception for SigNoz');
        } catch (RuntimeException $exception) {
            report($exception);
        }

        return [
            'message' => 'Demo exception for SigNoz',
            'reported' => true,
        ];
    }

    private function flush(array $data): array
    {
        if (! Signoz::forceFlush()) {
            throw new RuntimeException('Telemetry export failed');
        }

        return $data;
    }
}
