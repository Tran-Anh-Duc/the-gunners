<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        api: __DIR__.'/../routes/api.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // $middleware->append(\App\Http\Middleware\JwtMiddleware::class);
        $middleware->alias([
            'jwt' => \App\Http\Middleware\JwtMiddleware::class,
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'SetLocale' => \App\Http\Middleware\SetLocale::class,
            'ForceJson' => \App\Http\Middleware\ForceJsonResponse::class,
        ]);
        // chạy cho tất cả route nhóm api
        $middleware->group('api', [
            'SetLocale',
            'ForceJson',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $e, $request) {
            $trace = $e->getTrace();
            $firstTrace = $trace[0] ?? null;
            $statusCode = 500;
            $isDebug = (bool) config('app.debug');
            $message = $isDebug
                ? $e->getMessage()
                : 'An unexpected error occurred.';
            $response = [
                'status' => false,
                'http_status' => $statusCode,
                'error' => true,
                'message' => $message,
            ];

            // Validation
            if ($e instanceof ValidationException) {
                $statusCode = 422;
                $message = collect($e->errors())->flatten()->first()
                    ?? 'The provided data is invalid. Please review the highlighted fields.';
                $response['data'] = $e->errors();
            }
            // Unauthenticated
            elseif ($e instanceof AuthenticationException) {
                $statusCode = 401;
            }
            // Các HttpException khác (403, 404, ...)
            elseif ($e instanceof HttpException) {
                $statusCode = $e->getStatusCode();
            }
            // Eloquent not found
            elseif ($e instanceof ModelNotFoundException) {
                $statusCode = 404;
                if (! $isDebug) {
                    $response['message'] = 'The requested resource was not found.';
                }
            }

            $response['http_status'] = $statusCode;
            $response['message'] = $message;

            if ($isDebug) {
                $response['file'] = $firstTrace['file'] ?? $e->getFile();
                $response['line'] = $firstTrace['line'] ?? $e->getLine();
            }

            return response()->json($response, $statusCode);
        });
    })->create();
