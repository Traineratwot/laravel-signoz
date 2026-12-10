<?php

namespace App\Http\Controllers;

use App\Support\DemoTelemetry;
use Illuminate\Http\JsonResponse;

class DemoController
{
    public function all(DemoTelemetry $telemetry): JsonResponse
    {
        return response()->json($telemetry->all());
    }

    public function logs(DemoTelemetry $telemetry): JsonResponse
    {
        return response()->json($telemetry->logs());
    }

    public function metrics(DemoTelemetry $telemetry): JsonResponse
    {
        return response()->json($telemetry->metrics());
    }

    public function trace(DemoTelemetry $telemetry): JsonResponse
    {
        return response()->json($telemetry->trace());
    }

    public function exception(DemoTelemetry $telemetry): JsonResponse
    {
        return response()->json($telemetry->exception(), 500);
    }
}
