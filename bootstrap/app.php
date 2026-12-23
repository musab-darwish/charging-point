<?php

use App\Http\Middleware\CompressPage;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\StayOnPage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Tailscale serves HTTPS on this same machine and passes requests on.
        $middleware->trustProxies(at: '127.0.0.1');

        // On every response, error pages included (those match no route group).
        $middleware->append([SecurityHeaders::class, CompressPage::class]);

        $middleware->web(append: [
            EnsureUserIsActive::class,
            StayOnPage::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // Two phones adding the same name at once: the database lets one in.
        $exceptions->render(fn (UniqueConstraintViolationException $exception, Request $request) => $request->isMethodSafe()
            ? null
            : back()->withInput()->with('error', 'لم يُحفظ شيء: سُجّل الاسم نفسه الآن من جهاز آخر. أعد المحاولة واختره من البحث.'));
    })->create();
