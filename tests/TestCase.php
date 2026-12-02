<?php

namespace Tests;

use App\Scanning\Reservation\RequestMutex;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        if ($app->environment() !== 'testing'
            || $app['config']->get('database.default') !== 'sqlite'
            || $app['config']->get('database.connections.sqlite.database') !== ':memory:'
            || $app['config']->get('database.connections.sqlite.url')) {
            throw new \RuntimeException('Tests require the testing environment and an in-memory SQLite database. Clear cached configuration before testing.');
        }

        // Unit/feature tests fake time. Real mutex tests instantiate the concrete
        // implementation; worker/scheduler subprocesses use the production binding.
        $app->instance(RequestMutex::class, new class('', 2) extends RequestMutex
        {
            public function run(\Closure $request): mixed
            {
                return $request();
            }
        });

        return $app;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
