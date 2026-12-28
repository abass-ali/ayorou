<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        Gate::define('edit-data', fn (User $u) => $u->canEditData());
        Gate::define('admin', fn (User $u) => $u->isAdmin());
    }
}
