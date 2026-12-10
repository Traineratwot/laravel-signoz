<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laravel + SigNoz</title>
    <style>
        :root { color-scheme: dark; font-family: Inter, ui-sans-serif, system-ui, sans-serif; background: #0b1020; color: #e7ebf5; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: radial-gradient(circle at top right, #22336b 0, #0b1020 45%); }
        main { width: min(1050px, calc(100% - 32px)); margin: 0 auto; padding: 56px 0; }
        h1 { margin: 0 0 12px; font-size: clamp(32px, 6vw, 58px); line-height: 1.05; }
        h2 { margin: 0 0 8px; font-size: 18px; }
        p { color: #aebbd5; line-height: 1.6; }
        code, pre { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; }
        code { color: #a8e6cf; }
        .badge { display: inline-block; padding: 6px 10px; margin-bottom: 20px; border: 1px solid #3c528d; border-radius: 999px; color: #b7c9fa; font-size: 13px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin: 30px 0; }
        .card, .panel { background: #131b31e8; border: 1px solid #2b3b63; border-radius: 14px; padding: 20px; }
        .card p { min-height: 52px; font-size: 14px; }
        button, .button { display: inline-flex; align-items: center; justify-content: center; border: 0; border-radius: 8px; padding: 11px 16px; background: #668cff; color: #081027; font-weight: 700; text-decoration: none; cursor: pointer; font-size: 14px; }
        button:hover, .button:hover { background: #8da9ff; }
        button.secondary { background: #293a65; color: #e7ebf5; }
        button:disabled { opacity: .55; cursor: wait; }
        .all { background: #72ddb1; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin: 18px 0; }
        .panel { margin-top: 16px; }
        .credentials { display: grid; grid-template-columns: auto 1fr; gap: 6px 18px; font-size: 14px; }
        .credentials dt { color: #91a2c4; }
        .credentials dd { margin: 0; }
        pre { min-height: 74px; white-space: pre-wrap; word-break: break-word; padding: 14px; border-radius: 8px; background: #090e1c; color: #bdd3f5; font-size: 13px; }
        .muted { font-size: 13px; }
        a { color: #a9c1ff; }
    </style>
</head>
<body>
<main>
    <span class="badge">service.name = {{ config('signoz.service.name') }}</span>
    <h1>Laravel → SigNoz</h1>
    <p>Локальная проверка логов, метрик, трейсов и исключений через OpenTelemetry. Никакие внешние сервисы не используются.</p>

    <div class="actions">
        <button class="all" data-endpoint="{{ route('demo.all') }}">Отправить всё</button>
        <a class="button" href="{{ config('services.signoz.ui_url') }}" target="_blank" rel="noreferrer">Открыть SigNoz</a>
        <a class="button" href="/admin">Открыть Filament</a>
    </div>

    <div class="grid">
        <section class="card">
            <h2>Логи</h2>
            <p>Info и warning с вложенными атрибутами через обычный Laravel <code>Log</code>.</p>
            <button class="secondary" data-endpoint="{{ route('demo.logs') }}">Отправить логи</button>
        </section>
        <section class="card">
            <h2>Метрики</h2>
            <p>Counter и histogram, плюс автоматические HTTP-метрики запроса.</p>
            <button class="secondary" data-endpoint="{{ route('demo.metrics') }}">Отправить метрики</button>
        </section>
        <section class="card">
            <h2>Трейс</h2>
            <p>Вложенный span, запрос к SQLite и исходящий HTTP client span.</p>
            <button class="secondary" data-endpoint="{{ route('demo.trace') }}">Создать трейс</button>
        </section>
        <section class="card">
            <h2>Исключение</h2>
            <p>RuntimeException через штатный <code>report()</code> и событие в активном span.</p>
            <button class="secondary" data-endpoint="{{ route('demo.exception') }}">Создать исключение</button>
        </section>
    </div>

    <section class="panel">
        <h2>Ответ приложения</h2>
        <pre id="output">Нажмите любую кнопку выше.</pre>
    </section>

    <section class="panel">
        <h2>Доступ к SigNoz</h2>
        <dl class="credentials">
            <dt>URL</dt><dd><a href="{{ config('services.signoz.ui_url') }}" target="_blank" rel="noreferrer">{{ config('services.signoz.ui_url') }}</a></dd>
            <dt>Email</dt><dd><code>admin@example.com</code></dd>
            <dt>Пароль</dt><dd><code>Signoz-Demo-2026!</code></dd>
            <dt>Сервис</dt><dd><code>{{ config('signoz.service.name') }}</code></dd>
        </dl>
        <p class="muted">Данные экспортируются пакетами. После действия подождите несколько секунд и обновите представление в SigNoz. Пароль предназначен только для локального демо.</p>
    </section>
</main>
<script>
    const output = document.getElementById('output');

    document.querySelectorAll('[data-endpoint]').forEach((button) => {
        button.addEventListener('click', async () => {
            button.disabled = true;
            output.textContent = 'Отправка телеметрии…';

            try {
                const response = await fetch(button.dataset.endpoint, {
                    headers: {Accept: 'application/json'},
                });
                const data = await response.json();
                output.textContent = JSON.stringify(data, null, 2);
            } catch (error) {
                output.textContent = String(error);
            } finally {
                button.disabled = false;
            }
        });
    });
</script>
</body>
</html>
