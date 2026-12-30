<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use Rovexo\CbxCore\Access\Permissions;

/**
 * What a role that could open CBX before 4.2 gets for the everyday work, given what the host's old permissions said.
 *
 * With Commerce, orders and payments are part of the everyday work. The classic checkout has old permissions of its own
 * for them: where a store sells with that one, orders and payments come from the old permissions alone.
 * A no stays a no in both.
 */
class RightsBefore
{
    public const EVERYDAY = ['catalog:manage', 'materials:manage', 'quotes:manage', 'orders:manage', 'payments:manage', 'customers:manage'];

    /** What the classic checkout asked an old permission for */
    protected const ASKED_BY_CLASSIC = ['orders:manage', 'payments:manage'];

    /**
     * @return list<string>
     */
    public function getEveryday(bool $sellsWithCommerce): array
    {
        return $sellsWithCommerce ? self::EVERYDAY : \array_values(\array_diff(self::EVERYDAY, self::ASKED_BY_CLASSIC));
    }

    /**
     * Takes away what an old permission said no to. Without View there is no Manage; without Manage, View stays.
     *
     * @param array<array-key, string> $wanted
     * @param array<array-key, string> $denied
     * @return list<string>
     */
    public function withoutDenied(array $wanted, array $denied): array
    {
        $left = [];

        foreach ($wanted as $permission) {
            [$area, $level] = Permissions::parse($permission) ?? ['', ''];
            $view = $area . Permissions::SEPARATOR . Permissions::LEVEL_VIEW;

            if ($level === Permissions::LEVEL_MANAGE && \in_array($view, $denied, true)) {
                continue;
            }

            if (!\in_array($permission, $denied, true)) {
                $left[] = $permission;
            } elseif ($level === Permissions::LEVEL_MANAGE) {
                $left[] = $view;
            }
        }

        return \array_values(\array_unique($left));
    }
}
