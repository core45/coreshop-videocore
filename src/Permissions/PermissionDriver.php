<?php

declare(strict_types=1);

namespace Core45\VideoCore\Permissions;

/**
 * Installs the package's two admin permissions (`videocore_access`, `videocore_manage`) in the shop's
 * permission system. The abilities themselves are always checked through the Gate. Selected by
 * `videocore.permissions.driver` ({@see PermissionDrivers}).
 */
interface PermissionDriver
{
    /** @var list<string> */
    public const array PERMISSIONS = ['videocore_access', 'videocore_manage'];

    public function name(): string;

    /**
     * Creates a missing permission and grants both to the configured roles. Idempotent: never duplicates a
     * permission or a grant and never removes anything.
     *
     * @return array{created: list<string>, granted: int} the permissions created and the role grants added
     */
    public function install(): array;

    /**
     * Removes the two package permissions and their grants, and nothing else. Called with the driver that
     * installed them ({@see PermissionInstallRecord}), not necessarily the one configured now.
     */
    public function uninstall(): void;

    /**
     * @return array{missing: list<string>, unheld: list<string>} permissions that do not exist, and existing
     *                                                            ones that no role holds
     */
    public function problems(): array;

    /**
     * Who receives the grants, for messages (for example "roles holding setting_access").
     */
    public function grantees(): string;
}
