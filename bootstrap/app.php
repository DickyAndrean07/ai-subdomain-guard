<?php

use App\Scanning\FixtureScheduler;
use Illuminate\Console\Scheduling\Schedule;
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
    ->withSchedule(function (Schedule $schedule): void {
        if (! config('fixture-scheduler.enabled')) {
            return;
        }

        $targetId = config('fixture-scheduler.target_id');
        $interval = config('fixture-scheduler.interval');
        if ((! is_int($targetId) && (! is_string($targetId) || ! ctype_digit($targetId)))
            || ! in_array($interval, ['everyMinute', 'everyFiveMinutes'], true)) {
            return;
        }

        $event = $schedule->call(
            fn (): null => app(FixtureScheduler::class)->dispatch((int) $targetId),
        )->name('fixture scan target '.(int) $targetId);
        if ($interval === 'everyFiveMinutes') {
            $event->everyFiveMinutes();
        } else {
            $event->everyMinute();
        }
        $event->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
