<?php

namespace Traineratwot\LaravelSignoz\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Traineratwot\LaravelSignoz\Support\SignozUrl;

class SignozUrlTest extends TestCase
{
    public function test_it_builds_filtered_urls_for_each_signal(): void
    {
        $logs = $this->query(SignozUrl::logs('https://signoz.example.com/', 'orders-api', environment: 'staging'));
        $metrics = $this->query(SignozUrl::metrics('https://signoz.example.com', 'orders-api', 'staging'));
        $traces = $this->query(SignozUrl::traces('https://signoz.example.com', 'orders-api', 'staging'));

        self::assertSame('logs', $logs['builder']['queryData'][0]['dataSource']);
        self::assertSame('metrics', $metrics['builder']['queryData'][0]['dataSource']);
        self::assertSame('traces', $traces['builder']['queryData'][0]['dataSource']);

        foreach ([$logs, $metrics, $traces] as $query) {
            $filters = $query['builder']['queryData'][0]['filters']['items'];
            self::assertCount(2, $filters);
            self::assertSame('service.name', $filters[0]['key']['key']);
            self::assertSame('resource', $filters[0]['key']['type']);
            self::assertSame('in', $filters[0]['op']);
            self::assertSame('orders-api', $filters[0]['value']);
            self::assertSame('deployment.environment.name', $filters[1]['key']['key']);
            self::assertSame('resource', $filters[1]['key']['type']);
            self::assertSame('in', $filters[1]['op']);
            self::assertSame('staging', $filters[1]['value']);
        }
    }

    public function test_it_adds_an_exception_filter_to_logs(): void
    {
        $url = SignozUrl::logs('https://signoz.example.com', 'orders-api', true, 'staging');
        $query = $this->query($url);
        $filters = $query['builder']['queryData'][0]['filters']['items'];

        self::assertStringStartsWith('https://signoz.example.com/logs/logs-explorer?compositeQuery=', $url);
        self::assertCount(3, $filters);
        self::assertSame('deployment.environment.name', $filters[1]['key']['key']);
        self::assertSame('exception.type', $filters[2]['key']['key']);
        self::assertSame('!=', $filters[2]['op']);
        self::assertSame('', $filters[2]['value']);
    }

    public function test_it_builds_an_exceptions_url_with_an_exception_filter(): void
    {
        $url = SignozUrl::exceptions('https://signoz.example.com', 'orders-api', 'staging');
        $query = $this->query($url);
        $queryData = $query['builder']['queryData'][0];
        $filters = $queryData['filters']['items'];

        self::assertStringStartsWith('https://signoz.example.com/exceptions?compositeQuery=', $url);
        self::assertSame('logs', $queryData['dataSource']);
        self::assertSame('orders-api', $filters[0]['value']);
        self::assertSame('deployment.environment.name', $filters[1]['key']['key']);
        self::assertSame('staging', $filters[1]['value']);
        self::assertSame('exception.type', $filters[2]['key']['key']);
        self::assertSame('!=', $filters[2]['op']);
        self::assertSame('', $filters[2]['value']);
    }

    public function test_it_rejects_non_http_urls(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SignozUrl::logs('javascript:alert(1)', 'orders-api');
    }

    private function query(string $url): array
    {
        parse_str(parse_url($url, PHP_URL_QUERY), $parameters);

        return json_decode(
            rawurldecode($parameters['compositeQuery']),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}
