# Laravel + SigNoz Demo

Изолированное демо для проверки `traineratwot/laravel-signoz`. Пакет подключён как path repository из родительского каталога. Внешний SigNoz, production-серверы и соседние проекты не используются.

## Что запускается

- Laravel 13 + PHP 8.4 + SQLite;
- Filament-панель с `SignozPlugin`;
- `ext-opentelemetry` и `ext-protobuf`;
- SigNoz UI;
- SigNoz OTel Collector с OTLP gRPC/HTTP;
- ClickHouse и ZooKeeper;
- одноразовый `smoke-test`, который отправляет все типы телеметрии после готовности сервисов.

В демо логи, метрики, трейсы и исключения включены специально для проверки. По умолчанию пакет включает только логи и исключения; метрики и трейсы отключены, чтобы не добавлять overhead на обычном production.

Node.js, локальный PHP, Composer и локальный SigNoz не требуются. Нужны только Docker и Docker Compose.

## Запуск одной командой

Из корня пакета:

```bash
composer run dev
```

То же самое работает и из каталога `example/`. Команда собирает приложение, запускает весь стек и оставляет логи в терминале. Первая загрузка образов и сборка расширений может занять несколько минут. Остановка — `Ctrl+C`.

| Сервис | URL |
| --- | --- |
| Демо-сайт | http://localhost:18080 |
| Filament | http://localhost:18080/admin |
| SigNoz UI | http://localhost:18081 |
| OTLP gRPC | localhost:14317 |
| OTLP HTTP | localhost:14318 |

Вход в SigNoz:

- email: `admin@example.com`
- пароль: `Signoz-Demo-2026!`

Эти ключи и пароль предназначены только для локальной демонстрации. В SigNoz выберите сервис `laravel-signoz-example`.

На странице `/admin` доступна Filament-панель без отдельного входа (только для локального демо). В группе **Observability** находятся ссылки на Logs, Metrics, Traces и Exceptions с фильтром `service.name=laravel-signoz-example`; ссылка Exceptions дополнительно фильтрует записи по `exception.type != ''`.

## Проверка компонента

На главной странице есть отдельные кнопки для логов, метрик, трейса и исключения, а также кнопка **«Отправить всё»**. Каждое действие показывает JSON-ответ приложения.

- **Логи:** `Demo info log` и `Demo warning log` с атрибутами.
- **Метрики:** `demo.operations`, `demo.operation.duration`, `http.server.request.count` и `http.server.request.duration`.
- **Трейсы:** HTTP server span, вложенный `demo.operation`, SQLite query и исходящий HTTP client span. Внешний HTTP-запрос заменён локальным fake, интернет не нужен.
- **Исключения:** `Demo exception for SigNoz` через штатный Laravel `report()`.

После действия подождите несколько секунд и обновите данные в SigNoz. Первый набор создаётся автоматически после запуска.

Повторить генерацию вручную:

```bash
docker compose -f example/docker-compose.yml exec app php artisan demo:telemetry
```

Отдельные маршруты:

```text
GET /demo/logs
GET /demo/metrics
GET /demo/trace
GET /demo/exception
GET /demo/all
```

## Остановка и сброс

Остановить с сохранением данных SigNoz:

```bash
docker compose -f example/docker-compose.yml down
```

Удалить локальные volumes вместе с сохранённой телеметрией:

```bash
docker compose -f example/docker-compose.yml down -v
```

Порты можно переопределить переменными окружения `APP_PORT`, `SIGNOZ_PORT`, `OTLP_GRPC_PORT` и `OTLP_HTTP_PORT`.

## Изменения в пакете

`composer run dev` каждый раз пересобирает приложение из текущих `src/`, `config/` и `composer.json` родительского пакета. После изменения компонента достаточно повторить ту же команду.

## Тесты демо

```bash
composer install
composer test
```

Тесты отключают экспорт, используют SQLite в памяти и не обращаются к SigNoz или другим внешним сервисам.
