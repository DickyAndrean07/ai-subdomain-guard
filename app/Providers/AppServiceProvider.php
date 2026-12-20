<?php

namespace App\Providers;

use App\Network\DnsResolver;
use App\Network\FixtureFetcher;
use App\Network\FixtureTransport;
use App\Network\HttpsFetcher;
use App\Network\PinnedHttpsTransport;
use App\Network\PinnedTlsCertificateInspector;
use App\Network\SystemDnsResolver;
use App\Network\TlsCertificateInspector;
use App\Scanning\ExtractedDocumentBuffer;
use App\Scanning\PublicNetworkConfigLoader;
use App\Scanning\Reservation\RequestMutex;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(FixtureTransport::class, function ($app): FixtureTransport {
            return new FixtureTransport(
                $app['config']->get('fixture-transport.host'),
                $app['config']->get('fixture-transport.port'),
                $app['config']->get('fixture-transport.path'),
            );
        });
        $this->app->bind(FixtureFetcher::class, FixtureTransport::class);
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);
        $this->app->bind(HttpsFetcher::class, PinnedHttpsTransport::class);
        $this->app->bind(TlsCertificateInspector::class, PinnedTlsCertificateInspector::class);
        $this->app->singleton(ExtractedDocumentBuffer::class, fn (): ExtractedDocumentBuffer => new ExtractedDocumentBuffer);
        $this->app->bind(PublicNetworkConfigLoader::class, fn (): PublicNetworkConfigLoader => new PublicNetworkConfigLoader);
        $this->app->bind(RequestMutex::class, function ($app): RequestMutex {
            $approval = $app->make(PublicNetworkConfigLoader::class)->resolve()['approval'];
            $delay = is_array($approval) && is_int($approval['delay_seconds'] ?? null) ? $approval['delay_seconds'] : 2;

            return new RequestMutex(
                (string) config('scanning.mutex_path'),
                max(2, $delay),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        if ($this->app->environment('testing') || getenv('GUARD_TEST_NETWORK') === '1') {
            Http::preventStrayRequests();
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
