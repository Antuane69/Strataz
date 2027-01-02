<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        Gate::define('manage-content', fn (User $user): bool => (bool) $user->is_admin || (bool) $user->es_admin);
        RateLimiter::for('public-match-refresh', function (Request $request): array {
            $ip = $request->ip();
            $limits = [Limit::perMinute(5)->by('ip-minute:'.$ip), Limit::perHour(20)->by('ip-hour:'.$ip)];
            if ($request->user()) {
                $limits[] = Limit::perMinute(5)->by('user-minute:'.$request->user()->id);
                $limits[] = Limit::perHour(20)->by('user-hour:'.$request->user()->id);
            }

            return $limits;
        });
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

        Password::defaults(function (): Password {
            $password = Password::min(12)->mixedCase()->letters()->numbers()->symbols();

            return app()->isProduction() ? $password->uncompromised() : $password;
        });
    }
}
