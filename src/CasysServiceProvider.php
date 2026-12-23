<?php

declare(strict_types=1);

namespace Kalimero\Casys;

use Illuminate\Support\ServiceProvider;
use Kalimero\Casys\Interfaces\PaymentCompletionInterface;
use Kalimero\Casys\Interfaces\RecurringPaymentInterface;
use Kalimero\Casys\Service\PaymentCompletion;
use Kalimero\Casys\Service\RecurringPayment;

class CasysServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap the application events.
     */
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/resources/views', 'casys');
        $this->loadRoutesFrom(__DIR__ . '/routes/casys.php');

        $this->publishes([
            __DIR__ . '/resources/views' => resource_path('views/vendor/casys'),
            __DIR__ . '/config/casys.php' => config_path('casys.php'),
        ]);
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->registerConfig();

        $this->app->singleton(RecurringPaymentInterface::class, RecurringPayment::class);
        $this->app->singleton(PaymentCompletionInterface::class, PaymentCompletion::class);
    }

    /**
     * Register package config.
     */
    protected function registerConfig(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/config/casys.php', 'casys');
    }
}
