<?php

use App\Support\DemoTelemetry;
use Illuminate\Support\Facades\Artisan;

Artisan::command('demo:telemetry', function (DemoTelemetry $telemetry): void {
    $result = $telemetry->all();

    $this->info('Demo telemetry sent: '.implode(', ', array_keys($result['signals'])));
})->purpose('Send logs, metrics, traces, and an exception to the local SigNoz');
