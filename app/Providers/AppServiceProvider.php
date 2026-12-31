<?php

namespace App\Providers;

use App\Models\Domain;
use App\Models\DomainRegistrar;
use App\Models\User;
use App\Models\VkAccount;
use App\Policies\DomainPolicy;
use App\Policies\DomainRegistrarPolicy;
use App\Policies\UserPolicy;
use App\Policies\VkAccountPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        foreach (['vk-tokens'=>'token_checks_per_minute','vk-stats'=>'stats_checks_per_minute'] as $name=>$key) {
            \Illuminate\Support\Facades\RateLimiter::for($name, fn () => \Illuminate\Cache\RateLimiting\Limit::perMinute(max(1,min(120,(int)config('vk_monitor.'.$key))))->by('vk-global'));
        }
        Gate::policy(\App\Models\RegistrarAccount::class, \App\Policies\RegistrarAccountPolicy::class);
        Gate::policy(\App\Models\EmailDomain::class, \App\Policies\EmailDomainPolicy::class);
        Gate::policy(\App\Models\EmailAccount::class, \App\Policies\EmailAccountPolicy::class);
        Gate::policy(\App\Models\PhoneNumber::class, \App\Policies\PhoneNumberPolicy::class);
        Gate::policy(\App\Models\VpsHoster::class, \App\Policies\VpsHosterPolicy::class);
        Gate::policy(\App\Models\VpsServer::class, \App\Policies\VpsServerPolicy::class);
        Gate::policy(\App\Models\VpsServerAccount::class, \App\Policies\VpsServerAccountPolicy::class);
        Gate::policy(\App\Models\Person::class, \App\Policies\PersonPolicy::class);
        Gate::policy(\App\Models\MobileDevice::class, \App\Policies\MobileDevicePolicy::class);
        Gate::policy(\App\Models\MobileDeviceSlot::class, \App\Policies\MobileDeviceSlotPolicy::class);
        Gate::policy(\App\Models\Website::class, \App\Policies\WebsitePolicy::class);
        Gate::policy(\App\Models\WebsiteAccount::class, \App\Policies\WebsiteAccountPolicy::class);
        Gate::policy(\App\Models\WebsiteDatabase::class, \App\Policies\WebsiteDatabasePolicy::class);
        Gate::policy(\App\Models\CmsPlatform::class, \App\Policies\CmsPlatformPolicy::class);
        Gate::policy(Domain::class, DomainPolicy::class);
        Gate::policy(\App\Models\VkApplication::class, \App\Policies\VkApplicationPolicy::class);
        Gate::policy(\App\Models\VkAccountToken::class, \App\Policies\VkAccountTokenPolicy::class);
        Gate::policy(\App\Models\VkAccountGroup::class, \App\Policies\VkAccountGroupPolicy::class);
        Gate::policy(\App\Models\TelegramAccount::class, \App\Policies\TelegramAccountPolicy::class);
        Gate::policy(\App\Models\TelegramCommunity::class, \App\Policies\TelegramCommunityPolicy::class);
        Gate::policy(\App\Models\TelegramBot::class, \App\Policies\TelegramBotPolicy::class);
        Gate::policy(\App\Models\OkAccount::class, \App\Policies\OkAccountPolicy::class);
        Gate::policy(\App\Models\OkApplication::class, \App\Policies\OkApplicationPolicy::class);
        Gate::policy(\App\Models\OkAccountToken::class, \App\Policies\OkAccountTokenPolicy::class);
        Gate::policy(VkAccount::class, VkAccountPolicy::class);
        Gate::policy(DomainRegistrar::class, DomainRegistrarPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
    }
}
