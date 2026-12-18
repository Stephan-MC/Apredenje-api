<?php

namespace App\Providers;

use App\Models\Enrollment;
use App\Models\Trainee;
use App\Routing\ApredenjeResourceRegistrar;
use Dedoc\Scramble\Scramble;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\ResourceRegistrar;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ResourceRegistrar::class, ApredenjeResourceRegistrar::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::morphUsingUlids();

        Relation::morphMap([
            'trainee' => Trainee::class,
            'enrollment' => Enrollment::class,
        ]);

        JsonResource::withoutWrapping();

        Scramble::configure()->useConfig([
            'api_path' => '',
            'api_domain' => 'api.'.config('app.domain'),
        ]);

        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            return config('app.frontend_url', config('app.url'))."/password-reset/{$token}?email=".urlencode($notifiable->getEmailForPasswordReset());
        });
    }
}
