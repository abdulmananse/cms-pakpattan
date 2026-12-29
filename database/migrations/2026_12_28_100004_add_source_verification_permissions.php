<?php

use App\Models\Permission;
use App\Models\PermissionGroup;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $lastOrdering = PermissionGroup::orderBy('ordering', 'desc')->first();
        $nextOrdering = $lastOrdering ? $lastOrdering->ordering + 1 : 1;

        $settingsGroup = PermissionGroup::firstOrCreate(
            ['name' => 'Settings'],
            ['ordering' => $nextOrdering++]
        );

        $complaintsGroup = PermissionGroup::firstOrCreate(
            ['name' => 'Complaints'],
            ['ordering' => $nextOrdering++]
        );

        $sourcesIndex = Permission::firstOrCreate(
            ['name' => 'Sources Index', 'guard_name' => 'web'],
            ['permission_group_id' => $settingsGroup->id]
        );

        $sourcesVerifyConfig = Permission::firstOrCreate(
            ['name' => 'Sources Verification Configure', 'guard_name' => 'web'],
            ['permission_group_id' => $settingsGroup->id]
        );

        $complaintsVerify = Permission::firstOrCreate(
            ['name' => 'Complaints Verify Resolution', 'guard_name' => 'web'],
            ['permission_group_id' => $complaintsGroup->id]
        );

        $superAdminRole = Role::where('name', 'Super Admin')->first();
        if ($superAdminRole) {
            foreach ([$sourcesIndex, $sourcesVerifyConfig, $complaintsVerify] as $perm) {
                if (!$superAdminRole->hasPermissionTo($perm->name)) {
                    $superAdminRole->givePermissionTo($perm);
                }
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'Sources Verification Configure',
            'Complaints Verify Resolution',
        ];

        foreach ($permissions as $permName) {
            $perm = Permission::where('name', $permName)->where('guard_name', 'web')->first();
            if ($perm) {
                $perm->roles()->detach();
                $perm->users()->detach();
                $perm->delete();
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
