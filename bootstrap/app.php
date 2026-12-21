<?php

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\Headers;
use App\Http\Middleware\LocalDemo;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(EnsureInstalled::class);
        $middleware->web(append: [LocalDemo::class]);
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: LocalDemo::class,
        );
        $middleware->append(Headers::class);
    })->withExceptions(function () {})->create();
