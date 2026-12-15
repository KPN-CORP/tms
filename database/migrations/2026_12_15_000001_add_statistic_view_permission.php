<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission 'statistic.view' untuk halaman Report → Statistic (dashboard
 * metrik lama yang dipindah dari /dashboard).
 *
 * Deploy cPanel tidak menjalankan seeder, jadi permission-nya dibuat di sini dan
 * langsung diberikan ke role yang selama ini memegang 'dashboard.act-as' (Admin,
 * Super Admin) — merekalah yang dulu melihat dashboard dalam cakupan Admin.
 * RolesAndPermissionsSeeder tetap mencantumkannya sebagai source of truth.
 */
return new class extends Migration
{
    private const NAME = 'statistic.view';

    public function up(): void
    {
        $db = DB::connection('mysql');
        $now = now();

        $permissionId = $db->table('permissions')
            ->where('name', self::NAME)->where('guard_name', 'web')->value('id');

        if (! $permissionId) {
            $permissionId = $db->table('permissions')->insertGetId([
                'name' => self::NAME,
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $roleIds = $db->table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.name', 'dashboard.act-as')
            ->pluck('role_has_permissions.role_id')
            ->merge($db->table('roles')->whereIn('name', ['Admin', 'Super Admin'])->pluck('id'))
            ->unique();

        foreach ($roleIds as $roleId) {
            $db->table('role_has_permissions')->insertOrIgnore([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $db = DB::connection('mysql');
        $id = $db->table('permissions')->where('name', self::NAME)->value('id');

        if ($id) {
            $db->table('role_has_permissions')->where('permission_id', $id)->delete();
            $db->table('model_has_permissions')->where('permission_id', $id)->delete();
            $db->table('permissions')->where('id', $id)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
