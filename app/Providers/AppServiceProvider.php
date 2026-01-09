<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Tenant;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Template;
use App\Models\Sender;
use App\Observers\TenantObserver;
use App\Policies\CampaignPolicy;
use App\Policies\ContactPolicy;
use App\Policies\TemplatePolicy;
use App\Policies\SenderPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Policies mapping
     */
    protected array $policies = [
        Campaign::class => CampaignPolicy::class,
        Contact::class => ContactPolicy::class,
        Template::class => TemplatePolicy::class,
        Sender::class => SenderPolicy::class,
    ];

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
        // Register observers
        Tenant::observe(TenantObserver::class);

        // Register policies
        foreach ($this->policies as $model => $policy) {
            Gate::policy($model, $policy);
        }
    }
}
