<?php

namespace Traineratwot\LaravelSignoz\Facades;

use Illuminate\Support\Facades\Facade;
use Traineratwot\LaravelSignoz\Telemetry;

class Signoz extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Telemetry::class;
    }
}
