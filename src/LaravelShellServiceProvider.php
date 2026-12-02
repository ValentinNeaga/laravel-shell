<?php

namespace Jakyeru\LaravelShell;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class LaravelShellServiceProvider extends ServiceProvider
{
    /**
     * The current version of Laravel Shell.
     */
    const string VERSION = '4.1.0';

    /**
     * The name of the gate that controls access to Laravel Shell.
     */
    const string GATE = 'viewLaravelShell';

    /**
     * Register the application services.
     */
    public function register(): void
    {
        $this->mergeConfig();
    }

    /**
     * Bootstrap the application services.
     */
    public function boot(): void
    {
        $this->publishConfig();

        if (config('laravel-shell.enabled')) {
            $this->registerGate();
            $this->registerRoutes();
            $this->registerViews();
            $this->registerLivewireComponents();
        }
    }

    /**
     * Register the package config.
     */
    protected function mergeConfig(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/laravel-shell.php', 'laravel-shell');
    }

    /**
     * Publish the package config.
     */
    protected function publishConfig(): void
    {
        $this->publishes([
            __DIR__.'/config/laravel-shell.php' => config_path('laravel-shell.php'),
        ], 'config');
    }

    /**
     * Register the default access gate.
     */
    protected function registerGate(): void
    {
        if (Gate::has(self::GATE)) {
            return;
        }

        Gate::define(self::GATE, fn (?Authenticatable $user = null): bool => $this->app->environment('local'));
    }

    /**
     * Register the package routes.
     */
    protected function registerRoutes(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');
    }

    /**
     * Register the package views.
     */
    protected function registerViews(): void
    {
        $this->loadViewsFrom(__DIR__.'/resources/views', 'laravel-shell');
    }

    /**
     * Register the livewire components.
     */
    protected function registerLivewireComponents(): void
    {
        Livewire::component('laravel-shell.terminal', \Jakyeru\LaravelShell\Http\Livewire\Terminal::class);
    }
}
