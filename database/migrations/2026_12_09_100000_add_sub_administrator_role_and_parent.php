<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sub Administrator: an account the Administrator gives a certificate pool to,
 * which creates Organizer accounts under itself and shares the pool out.
 *
 * users.parent_id records the Sub Administrator an Organizer belongs to (NULL
 * for every existing account, so nothing changes for anyone today). The role
 * starts with everything the Organizer role has, plus the four User Management
 * permissions; App\Support\AccountScope limits those to its own Organizers.
 *
 * users.password_must_change marks a temporary password (one printed in an
 * Organizer's personal guide): the holder is sent to the profile page to set
 * their own before doing anything else.
 */
return new class extends Migration
{
    private const ROLE = 'Sub Administrator';

    private const USER_PERMISSIONS = ['users.read', 'users.create', 'users.update', 'users.delete'];

    public function up(): void
    {
        if (! Schema::hasColumn('users', 'parent_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('parent_id')->nullable()->after('role_id');
                $table->index('parent_id');
            });
        }

        if (! Schema::hasColumn('users', 'password_must_change')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('password_must_change')->default(false)->after('password_changed_at');
            });
        }

        $roleId = DB::table('roles')->where('name', self::ROLE)->where('guard_name', 'web')->value('id');

        if (! $roleId) {
            $roleId = DB::table('roles')->insertGetId([
                'name' => self::ROLE,
                'guard_name' => 'web',
                'description' => 'Holds a certificate pool and manages the Organizer accounts under it',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $organizerId = DB::table('roles')->where('name', 'Organizer')->where('guard_name', 'web')->value('id');

            $permissionIds = $organizerId
                ? DB::table('role_has_permissions')->where('role_id', $organizerId)->pluck('permission_id')->all()
                : [];

            $permissionIds = array_merge(
                $permissionIds,
                DB::table('permissions')->whereIn('name', self::USER_PERMISSIONS)->where('guard_name', 'web')->pluck('id')->all()
            );

            foreach (array_unique($permissionIds) as $permissionId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('name', self::ROLE)->where('guard_name', 'web')->value('id');

        if ($roleId && ! DB::table('model_has_roles')->where('role_id', $roleId)->exists()) {
            DB::table('role_has_permissions')->where('role_id', $roleId)->delete();
            DB::table('roles')->where('id', $roleId)->delete();
        }

        if (Schema::hasColumn('users', 'password_must_change')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('password_must_change');
            });
        }

        if (Schema::hasColumn('users', 'parent_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['parent_id']);
                $table->dropColumn('parent_id');
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
