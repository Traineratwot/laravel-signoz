# Laravel SigNoz

Composer-пакет для Laravel 11–13: отправляет логи, метрики, трейсы и исключения в SigNoz через стандартный OpenTelemetry Protocol (OTLP). Используются официальные OpenTelemetry PHP SDK и Laravel-инструментация, а не отдельный HTTP API SigNoz.

## Возможности

- Обычные вызовы `Log::*` и штатный `report($exception)` работают без дополнительного канала логирования.
- Автоматические HTTP-трейсы, запросы к БД и Eloquent, исходящие вызовы Laravel HTTP Client, кэш, очереди и Artisan.
- Встроенные метрики количества и длительности HTTP-запросов.
- Исключения экспортируются как структурированные логи и добавляются в активный span.
- Каждый сигнал отключается отдельно; есть общий выключатель.
- OTLP/HTTP JSON и protobuf, отдельные endpoint'ы для сигналов, заголовки, сжатие, повторы и TLS.
- Пакетная отправка и сброс буферов при завершении запроса и процесса, включая долгоживущие workers.
- Пользовательские counter, histogram, gauge, span и logger через facade `Signoz`.

## Требования

- PHP 8.2+
- Laravel 11, 12 или 13
- обязательный `ext-opentelemetry`;
- рекомендованный, но необязательный `ext-protobuf`. Без него автоматически используется чистый PHP fallback из транзитивного пакета `google/protobuf`.

```bash
pecl install opentelemetry
pecl install protobuf # опционально, для производительности
```

## Установка

```bash
composer require traineratwot/laravel-signoz
php artisan vendor:publish --tag=signoz-config
```

Service provider и HTTP middleware регистрируются автоматически. Отдельный автозагрузчик OpenTelemetry включать не нужно: пакет сам инициализирует SDK после загрузки конфигурации Laravel и `.env`.

```dotenv
OTEL_PHP_AUTOLOAD_ENABLED=false
```

## Быстрый старт

```dotenv
SIGNOZ_ENABLED=true
OTEL_SERVICE_NAME=Template
OTEL_EXPORTER_OTLP_ENDPOINT=https://otel.example.com
OTEL_EXPORTER_OTLP_PROTOCOL=http/json

SIGNOZ_LOGS_ENABLED=true
SIGNOZ_METRICS_ENABLED=false
SIGNOZ_TRACES_ENABLED=false
SIGNOZ_EXCEPTIONS_ENABLED=true
```

В общем OTLP/HTTP endpoint не указывайте `/v1/logs`, `/v1/metrics` или `/v1/traces`: нужный путь добавляется автоматически. Например, `https://otel.example.com` превращается в `https://otel.example.com/v1/logs`.

Существующий код менять не требуется:

```php
use Illuminate\Support\Facades\Log;

Log::warning('Платёж задержан', ['order_id' => 42]);
```

Добавлять `otel` в `LOG_STACK` не нужно. Локальные каналы `single`, `daily` и остальные продолжают работать независимо.

## Независимое отключение

```dotenv
SIGNOZ_ENABLED=true
SIGNOZ_LOGS_ENABLED=true
SIGNOZ_METRICS_ENABLED=false
SIGNOZ_TRACES_ENABLED=false
SIGNOZ_EXCEPTIONS_ENABLED=true
```

По умолчанию **логи и исключения включены, а метрики и трейсы отключены**. Это рекомендуемый режим для обычного production: пакет не регистрирует tracing middleware/hooks и не собирает и не экспортирует метрики, поэтому основной overhead инструментации отсутствует. Включайте `SIGNOZ_METRICS_ENABLED=true` и `SIGNOZ_TRACES_ENABLED=true` только когда готовы к дополнительным расходам на сбор и экспорт телеметрии. Для трейсов при необходимости уменьшите долю выборки через `OTEL_TRACES_SAMPLER_ARG`.

Любой сигнал можно выключить, не затрагивая остальные. `SIGNOZ_ENABLED=false` отключает всё.

Исключения не зависят от обычных логов. При `SIGNOZ_LOGS_ENABLED=false` и `SIGNOZ_EXCEPTIONS_ENABLED=true` отправляются только исключения. Если исключения выключены, обычные сообщения по-прежнему могут экспортироваться без exception-атрибутов.

## Настройка экспорта

```dotenv
OTEL_EXPORTER_OTLP_ENDPOINT=https://otel.example.com
OTEL_EXPORTER_OTLP_PROTOCOL=http/json
OTEL_EXPORTER_OTLP_HEADERS="Authorization=Bearer token,X-Tenant=main"
OTEL_EXPORTER_OTLP_COMPRESSION=none
OTEL_EXPORTER_OTLP_TIMEOUT=10000
SIGNOZ_EXPORT_RETRY_DELAY=100
SIGNOZ_EXPORT_MAX_RETRIES=3
```

Поддерживаются `http/json` (по умолчанию) и `http/protobuf`. gRPC пакетом не включается. Таймаут и задержка повторов указываются в миллисекундах.

Endpoint конкретного сигнала имеет приоритет и используется как есть, без добавления пути:

```dotenv
OTEL_EXPORTER_OTLP_LOGS_ENDPOINT=https://otel.example.com/custom/logs
OTEL_EXPORTER_OTLP_METRICS_ENDPOINT=https://otel.example.com/custom/metrics
OTEL_EXPORTER_OTLP_TRACES_ENDPOINT=https://otel.example.com/custom/traces
```

Опциональные TLS-параметры:

```dotenv
OTEL_EXPORTER_OTLP_CERTIFICATE=/path/to/ca.pem
OTEL_EXPORTER_OTLP_CLIENT_CERTIFICATE=/path/to/client.pem
OTEL_EXPORTER_OTLP_CLIENT_KEY=/path/to/client-key.pem
```

### Переход с `changole/otel-logging`

Удалите старый `otel`-канал и пакет, чтобы не отправлять логи дважды. Замените нестандартную переменную endpoint на общий OTLP endpoint:

```dotenv
# Было
# OTEL_EXPORTER_ENDPOINT=https://otel.example.com/v1/logs
# LOG_STACK=daily,otel

# Стало
OTEL_EXPORTER_OTLP_ENDPOINT=https://otel.example.com
LOG_STACK=daily
```

`OTEL_SERVICE_NAME` можно оставить прежним.

## Логи

Пакет обрабатывает событие Laravel `MessageLogged`:

```php
Log::info('Заказ принят', [
    'order' => ['id' => 42, 'paid' => false],
]);
```

По умолчанию вложенный контекст преобразуется в атрибуты `order.id` и `order.paid`. При `SIGNOZ_LOG_FLATTEN_ATTRIBUTES=false` контекст сохраняется одним JSON-атрибутом.

```dotenv
SIGNOZ_LOG_LEVEL=warning
SIGNOZ_LOG_FLATTEN_ATTRIBUTES=true
```

`SIGNOZ_LOG_LEVEL` ограничивает только OTLP-экспорт и не меняет поведение остальных каналов приложения.

## Исключения

Поддерживаются штатный `report($exception)` и запись `Log::error(..., ['exception' => $exception])`:

```php
try {
    $this->charge($order);
} catch (Throwable $exception) {
    report($exception);
}
```

Запись содержит `exception.type`, `exception.message` и `exception.stacktrace`. Если активен span и трейсы включены, исключение также добавляется в него событием. Естественные ошибки инструментируемых операций отражаются в их spans; отдельный флаг исключений управляет их самостоятельным структурированным логом.

## Метрики

При `SIGNOZ_METRICS_HTTP_ENABLED=true` для каждого неисключённого HTTP-запроса создаются:

- `http.server.request.count`;
- `http.server.request.duration` в секундах.

Атрибуты включают HTTP-метод, шаблон маршрута, статус ответа и схему URL. Исключения и интервал экспорта настраиваются в `config/signoz.php`:

```php
'metrics' => [
    'http' => [
        'except' => ['up', 'health*'],
    ],
    'export_interval' => 10000,
],
```

Интервал `0` означает экспорт после каждого запроса. Данные также сбрасываются при завершении приложения и процесса.

Пользовательские инструменты создаются через facade:

```php
use Traineratwot\LaravelSignoz\Facades\Signoz;

$meter = Signoz::meter('orders');
$meter->createCounter('orders.accepted', '{order}')->add(1, ['source' => 'api']);
$meter->createHistogram('orders.amount', 'USD')->record(129.90, ['currency' => 'USD']);
```

Meter OpenTelemetry также поддерживает up/down counter, синхронный gauge и асинхронные инструменты.

## Трейсы

HTTP middleware добавляется в начало стека автоматически. Также подключаются официальные hooks Laravel для:

- SQL-запросов и Eloquent;
- исходящих запросов Laravel HTTP Client;
- событий кэша и Redis (для Redis нужен `Redis::enableEvents()`);
- jobs и queue workers;
- Artisan-команд.

Трейсинг CLI по умолчанию выключен:

```dotenv
SIGNOZ_TRACES_CLI_ENABLED=false
OTEL_TRACES_SAMPLER_ARG=1.0
```

Используется parent-based sampler с долей корневых трейсов от `0.0` до `1.0`. Входящий заголовок `traceparent` учитывается.

Для пользовательских spans обязательно закрывайте scope и span:

```php
use Traineratwot\LaravelSignoz\Facades\Signoz;

$span = Signoz::tracer('orders')->spanBuilder('orders.charge')->startSpan();
$scope = $span->activate();

try {
    $this->charge($order);
} catch (Throwable $exception) {
    $span->recordException($exception);
    throw $exception;
} finally {
    $scope->detach();
    $span->end();
}
```

В тестах и на явных границах доставки используйте `Signoz::forceFlush()`. В обычном приложении вручную закрывать providers не требуется.

## Filament (опционально)

Filament не является обязательной зависимостью пакета. Если он установлен, зарегистрируйте plugin в нужной панели:

```php
use Traineratwot\LaravelSignoz\Filament\SignozPlugin;

->plugins([
    SignozPlugin::make(),
])
```

Чтобы скрывать все ссылки плагина по условию, передайте в `hidden()` boolean или closure. Closure вычисляется при построении навигации Filament. Например, чтобы показывать ссылки только администраторам:

```php
SignozPlugin::make()
    ->hidden(fn (): bool => ! auth()->user()?->isAdmin())
```

Задайте URL веб-интерфейса SigNoz:

```dotenv
SIGNOZ_UI_URL=http://localhost:18081
SIGNOZ_FILAMENT_NAVIGATION_GROUP=Observability
SIGNOZ_FILAMENT_NAVIGATION_SORT=5000
```

В меню появятся внешние ссылки **SigNoz Logs**, **SigNoz Metrics**, **SigNoz Traces** и **SigNoz Exceptions**. Регистрируются только ссылки для включённых сигналов. Exceptions открывает страницу `/exceptions`. Каждая ссылка содержит фильтры по `service.name` и `deployment.environment.name`; Exceptions дополнительно содержит `exception.type != ''`. Все ссылки открываются в новой вкладке. Если `SIGNOZ_UI_URL` не задан или `SIGNOZ_ENABLED=false`, меню не изменяется.

## Атрибуты сервиса

```dotenv
OTEL_SERVICE_NAME=Template
OTEL_SERVICE_NAMESPACE=production-apps
OTEL_SERVICE_INSTANCE_ID=worker-1
APP_VERSION=1.4.0
APP_ENV=production
```

`APP_ENV` отправляется как `deployment.environment.name` в общем ресурсе логов, метрик, трейсов и исключений. Это также значение `service.version` по умолчанию; задайте `APP_VERSION`, чтобы вместо него использовать явную версию приложения. Значения `local`, `testing` и `production` позволяют разделять окружения в SigNoz.

Дополнительные resource-атрибуты задаются в `config/signoz.php`:

```php
'service' => [
    'attributes' => [
        'host.name' => gethostname(),
    ],
],
```

## Пакетная отправка

```dotenv
SIGNOZ_BATCH_MAX_QUEUE_SIZE=2048
SIGNOZ_BATCH_SCHEDULE_DELAY=5000
SIGNOZ_BATCH_EXPORT_TIMEOUT=30000
SIGNOZ_BATCH_MAX_EXPORT_SIZE=512
```

Настройки применяются к пакетам логов и трейсов. Ошибки экспорта обрабатывает OpenTelemetry SDK; они не отправляются рекурсивно обратно в обработчик Laravel.

Для тестов или другого транспорта замените класс `signoz.exporters` собственной реализацией `Traineratwot\LaravelSignoz\Exporters\TelemetryExporters`.

## Безопасность

Контекст логов, URL и query-параметры, SQL-запросы и сообщения исключений могут содержать секреты и персональные данные. Перед включением на production проверьте эти данные. Пакет не пытается угадывать прикладные поля, которые нужно маскировать.

## Локальное демо с SigNoz

В каталоге `example/` находятся Laravel-приложение и полностью изолированный Docker Compose с SigNoz, OTel Collector, ClickHouse и ZooKeeper. Из корня пакета выполните:

```bash
composer run dev
```

Демо-сайт откроется на `http://localhost:18080`, SigNoz UI — на `http://localhost:18081`. Вход: `admin@example.com` / `Signoz-Demo-2026!`. Все типы телеметрии автоматически отправляются при первом запуске, а на сайте есть кнопки для повторной проверки. Подробности — в `example/README.md`.

## Тестирование

```bash
composer install
composer test
```

Тесты используют Testbench и in-memory exporters. CI запускает их на PHP 8.2, 8.3, 8.4 и 8.5. Для релиза из `master` измените `version` в `composer.json`: workflow создаст соответствующий tag и GitHub release.
