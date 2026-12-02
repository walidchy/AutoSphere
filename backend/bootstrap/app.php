<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->statefulApi();
        $middleware->append(\App\Http\Middleware\RequestId::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->respond(function (Response $response) {
            $response->headers->set('X-Request-Id', request()->attributes->get('request_id') ?? Str::uuid()->toString());
            if (request()->is('api/*') && ($response->isClientError() || $response->isServerError())) {
                $body = json_decode((string) $response->getContent(), true);
                if (is_array($body)) {
                    $status = $response->getStatusCode();
                    $message = match (true) {
                        $response->isServerError() => __('autosphere.api_failure'),
                        $status === 404 => __('autosphere.api_missing'),
                        default => $body['message'] ?? 'Request could not be completed.',
                    };
                    $safe = ['message' => $message];
                    if ($status === 422 && isset($body['errors'])) {
                        $safe['errors'] = $body['errors'];
                    }
                    $response->setContent(json_encode($safe, JSON_THROW_ON_ERROR));
                }
            }
            return $response;
        });
    })->create();
