<?php

namespace Traineratwot\LaravelSignoz\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\Contrib\Instrumentation\Laravel\Propagators\HeadersPropagator;
use OpenTelemetry\SemConv\Attributes\ClientAttributes;
use OpenTelemetry\SemConv\Attributes\HttpAttributes;
use OpenTelemetry\SemConv\Attributes\NetworkAttributes;
use OpenTelemetry\SemConv\Attributes\ServerAttributes;
use OpenTelemetry\SemConv\Attributes\UrlAttributes;
use OpenTelemetry\SemConv\Attributes\UserAgentAttributes;
use OpenTelemetry\SemConv\Incubating\Attributes\HttpIncubatingAttributes;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Traineratwot\LaravelSignoz\Telemetry;

class TraceHttpMiddleware
{
    public function __construct(private readonly Telemetry $telemetry) {}

    public function handle(Request $request, Closure $next): Response
    {
        $parent = $this->telemetry->propagator->extract($request, HeadersPropagator::instance());
        $span = $this->telemetry->tracer('laravel-signoz.http')
            ->spanBuilder($request->method())
            ->setParent($parent)
            ->setSpanKind(SpanKind::KIND_SERVER)
            ->setAttributes([
                UrlAttributes::URL_FULL => $request->fullUrl(),
                UrlAttributes::URL_PATH => $request->getBaseUrl().$request->getPathInfo(),
                UrlAttributes::URL_SCHEME => $request->getScheme(),
                UrlAttributes::URL_QUERY => $request->getQueryString(),
                HttpAttributes::HTTP_REQUEST_METHOD => $request->method(),
                HttpIncubatingAttributes::HTTP_REQUEST_BODY_SIZE => $request->header('Content-Length'),
                NetworkAttributes::NETWORK_PROTOCOL_VERSION => $request->getProtocolVersion(),
                NetworkAttributes::NETWORK_PEER_ADDRESS => $request->server('REMOTE_ADDR'),
                ServerAttributes::SERVER_ADDRESS => $request->getHost(),
                ServerAttributes::SERVER_PORT => $request->getPort(),
                ClientAttributes::CLIENT_ADDRESS => $request->ip(),
                ClientAttributes::CLIENT_PORT => $request->server('REMOTE_PORT'),
                UserAgentAttributes::USER_AGENT_ORIGINAL => $request->userAgent(),
            ])
            ->startSpan();
        $request->attributes->set(SpanInterface::class, $span);
        $scope = $span->storeInContext($parent)->activate();

        try {
            $response = $next($request);
            $this->finishRequest($request, $span, $response->getStatusCode());

            return $response;
        } catch (Throwable $exception) {
            if ($this->telemetry->enabled('exceptions')) {
                $span->recordException($exception);
            }

            $span->setStatus(StatusCode::STATUS_ERROR, $exception->getMessage());

            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    private function finishRequest(Request $request, SpanInterface $span, int $status): void
    {
        $route = $request->route();

        if ($route instanceof Route) {
            $span->updateName($request->method().' /'.ltrim($route->uri(), '/'));
            $span->setAttribute(HttpAttributes::HTTP_ROUTE, $route->uri());
        }

        $span->setAttribute(HttpAttributes::HTTP_RESPONSE_STATUS_CODE, $status);

        if ($status >= 500) {
            $span->setStatus(StatusCode::STATUS_ERROR);
        }
    }
}
