<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;

class EditorialAccessProvisioner
{
    private const JOURNALIST_PERMISSIONS = [
        'articles.create',
        'articles.update',
        'articles.submit',
        'media.read',
        'media.create',
    ];

    private const RESTRICTED_JOURNALIST_PERMISSIONS = [
        'articles.publish',
        'articles.review',
        'journalists.manage',
        'delegations.manage',
        'audit.view',
    ];

    private const EDITOR_PERMISSIONS = [
        'articles.create',
        'articles.update',
        'articles.delete',
        'articles.submit',
        'articles.publish',
        'articles.review',
        'journalists.manage',
        'delegations.manage',
        'audit.view',
        'media.read',
        'media.create',
    ];

    public function provision(): void
    {
        $this->provisionJournalistRole();
        $this->provisionEditorInChiefRole();
    }

    public function provisionJournalistRole(): Role
    {
        $role = Role::firstOrCreate(
            ['name' => 'journalist'],
            ['label' => 'Journaliste', 'description' => 'Journalist account'],
        );

        $this->attachPermissions($role, self::JOURNALIST_PERMISSIONS);

        $restrictedPermissionIds = Permission::query()
            ->whereIn('name', self::RESTRICTED_JOURNALIST_PERMISSIONS)
            ->pluck('id');

        if ($restrictedPermissionIds->isNotEmpty()) {
            $role->permissions()->detach($restrictedPermissionIds);
        }

        return $role;
    }

    public function provisionEditorInChiefRole(): Role
    {
        $role = Role::firstOrCreate(
            ['name' => 'editor-in-chief'],
            ['label' => 'Rédacteur en chef', 'description' => 'Editorial administrator'],
        );

        $this->attachPermissions($role, self::EDITOR_PERMISSIONS);

        return $role;
    }

    private function attachPermissions(Role $role, array $permissionNames): void
    {
        $permissionIds = [];
        foreach ($permissionNames as $permissionName) {
            $permission = Permission::firstOrCreate(
                ['name' => $permissionName],
                ['label' => $permissionName],
            );
            $permissionIds[] = $permission->id;
        }

        $role->permissions()->syncWithoutDetaching($permissionIds);
    }
}
