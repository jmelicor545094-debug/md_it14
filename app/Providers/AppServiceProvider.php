<?php

namespace App\Providers;

use App\Models\User;
use App\PermissionGrant;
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
        Gate::define('active', fn (User $user) => $user->active);
        Gate::define('admin', fn (User $user) => $user->active && $user->role === 'admin');
        Gate::define('staff', fn (User $user) => $user->active && $user->role === 'staff');
        Gate::define(PermissionGrant::VIEW_ADJUSTMENTS, fn (User $user) => $user->active && in_array($user->role, ['admin', 'staff'], true));
        Gate::define(PermissionGrant::CREATE_PURCHASE_ORDERS, [PermissionGrant::class, 'canCreatePurchaseOrders']);
    }
}
