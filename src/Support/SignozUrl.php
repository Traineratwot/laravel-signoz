<?php

namespace Traineratwot\LaravelSignoz\Support;

use InvalidArgumentException;

class SignozUrl
{
    public static function logs(string $baseUrl, string $serviceName, bool $exceptionsOnly = false): string
    {
        $filters = [self::serviceFilter($serviceName)];

        if ($exceptionsOnly) {
            $filters[] = self::exceptionFilter();
        }

        return self::explorer($baseUrl, 'logs/logs-explorer', 'logs', $filters);
    }

    public static function exceptions(string $baseUrl, string $serviceName): string
    {
        return self::explorer($baseUrl, 'exceptions', 'logs', [
            self::serviceFilter($serviceName),
            self::exceptionFilter(),
        ]);
    }

    public static function metrics(string $baseUrl, string $serviceName): string
    {
        return self::explorer($baseUrl, 'metrics-explorer/explorer', 'metrics', [
            self::serviceFilter($serviceName),
        ]);
    }

    public static function traces(string $baseUrl, string $serviceName): string
    {
        return self::explorer($baseUrl, 'traces-explorer', 'traces', [
            self::serviceFilter($serviceName),
        ]);
    }

    private static function explorer(string $baseUrl, string $path, string $signal, array $filters): string
    {
        $baseUrl = rtrim($baseUrl, '/');
        $parts = parse_url($baseUrl);

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true) || empty($parts['host'])) {
            throw new InvalidArgumentException('SIGNOZ_UI_URL must be an absolute HTTP(S) URL.');
        }

        $queryData = [
            'dataSource' => $signal,
            'queryName' => 'A',
            'aggregateAttribute' => [
                'id' => '----',
                'dataType' => '',
                'key' => '',
                'type' => '',
            ],
            'timeAggregation' => 'rate',
            'spaceAggregation' => 'sum',
            'filter' => ['expression' => ''],
            'aggregations' => $signal === 'metrics'
                ? [[
                    'metricName' => '',
                    'temporality' => '',
                    'timeAggregation' => 'avg',
                    'spaceAggregation' => 'sum',
                    'reduceTo' => 'avg',
                ]]
                : [['expression' => 'count() ']],
            'functions' => [],
            'filters' => [
                'items' => $filters,
                'op' => 'AND',
            ],
            'expression' => 'A',
            'disabled' => false,
            'stepInterval' => null,
            'having' => ['expression' => ''],
            'limit' => null,
            'orderBy' => [],
            'groupBy' => [],
            'legend' => '',
            'reduceTo' => 'avg',
            'source' => '',
        ];

        if ($signal !== 'metrics') {
            $queryData['aggregateOperator'] = 'count';
        }

        $query = [
            'queryType' => 'builder',
            'builder' => [
                'queryData' => [$queryData],
                'queryFormulas' => [],
                'queryTraceOperator' => [],
            ],
            'promql' => [[
                'name' => 'A',
                'query' => '',
                'legend' => '',
                'disabled' => false,
            ]],
            'clickhouse_sql' => [[
                'name' => 'A',
                'legend' => '',
                'disabled' => false,
                'query' => '',
            ]],
            'id' => self::uuid(),
            'unit' => '',
        ];
        $json = json_encode($query, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $baseUrl.'/'.$path.'?compositeQuery='.rawurlencode(rawurlencode($json));
    }

    private static function exceptionFilter(): array
    {
        return [
            'id' => self::uuid(),
            'op' => '!=',
            'key' => [
                'id' => 'exception.type',
                'key' => 'exception.type',
                'dataType' => 'string',
                'type' => 'tag',
            ],
            'value' => '',
        ];
    }

    private static function serviceFilter(string $serviceName): array
    {
        return [
            'id' => self::uuid(),
            'op' => 'in',
            'key' => [
                'id' => 'service.name',
                'key' => 'service.name',
                'dataType' => 'string',
                'type' => 'resource',
            ],
            'value' => $serviceName,
        ];
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20),
        );
    }
}
