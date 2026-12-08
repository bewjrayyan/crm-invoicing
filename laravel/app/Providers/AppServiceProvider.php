<?php

namespace App\Providers;

use App\Contracts\DepartmentMailbox;
use App\Infrastructure\Legacy\ReadOnlyQueryGuard;
use App\Infrastructure\Mail\NativeDepartmentMailbox;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DepartmentMailbox::class, NativeDepartmentMailbox::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('legacy-login', function (Request $request): Limit {
            $email = Str::lower((string) $request->input('email'));

            return Limit::perMinute(5)->by(Str::transliterate($email.'|'.$request->ip()));
        });

        RateLimiter::for('password-reset', function (Request $request): Limit {
            $email = Str::lower((string) $request->input('email'));

            return Limit::perMinute(3)->by(Str::transliterate($email.'|'.$request->ip()));
        });

        RateLimiter::for('two-factor', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) $request->session()->get('tfa_staffid', $request->ip()));
        });

        if (! config('legacy.enabled') || ! config('legacy.database.read_only')) {
            return;
        }

        $guard = $this->app->make(ReadOnlyQueryGuard::class);
        $connection = (string) config('legacy.database.connection');

        DB::connection($connection)->beforeExecuting(
            static function (string $query, array $bindings, Connection $database) use ($guard): void {
                $guard->assertReadOnly($query);
            },
        );
    }
}
