<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsSellerOrAdmin;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->validateCsrfTokens(except: [
            'razorpay/webhook',
        ]);
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'seller_or_admin' => EnsureUserIsSellerOrAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $e, Request $request) {
            $isCsrfMismatch = $e instanceof TokenMismatchException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419);

            if ($isCsrfMismatch && !$request->expectsJson()) {
                if ($request->hasSession()) {
                    $request->session()->regenerateToken();
                }

                $target = $request->is('login') ? route('login') : url()->previous();

                return redirect($target)
                    ->withInput($request->except(['password', 'password_confirmation']))
                    ->with('error', 'Page session expired. A fresh security token has been generated — please try again.');
            }

            return null;
        });
    })->create();
