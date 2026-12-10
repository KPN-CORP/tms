<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Satu instance per request, supaya memoisasi di dalamnya (SidebarBuilder::$cache)
        // benar-benar berlaku. Tanpa ini setiap app(SidebarBuilder::class) membuat
        // instance baru dan cache-nya tidak pernah terpakai.
        $this->app->scoped(\App\Support\Navigation\SidebarBuilder::class);

        // Idem: RoleScopeService memoisasi scope per (user, dimensi) dan per
        // (role, dimensi). Memoisasi itu hanya berguna bila instance-nya sama
        // sepanjang request -- scopeVisibleTo() memanggilnya tiga kali.
        $this->app->scoped(\App\Services\RBAC\RoleScopeService::class);

        // Idem: memoisasi isLastLayerCommittee() per (ide, user), diisi sekaligus
        // oleh warmLastLayerCommittee() sebelum daftar project dipetakan.
        $this->app->scoped(\App\Services\Idea\IdeaWorkflowService::class);

        // Peta id user -> nama dari hcis, dibagi seluruh penulis audit trail dalam
        // satu request. Nama tetap di-snapshot saat kejadian; yang dihemat hanya
        // pembacaan berulang untuk id yang sama.
        $this->app->scoped(\App\Support\UserNames::class);
    }

    public function boot(): void
    {
        if (! $this->app->environment('local')) {
            URL::forceScheme('https');
        }
        
        // Super Admin otomatis lolos SEMUA izin tanpa perlu didaftarkan satu per satu.
        Gate::before(function ($user, $ability) {
            return $user->hasRole('Super Admin') ? true : null;
        });
    }
}
