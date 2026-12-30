<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\PermissionSet;

/**
 * What the back-office assistant may do: what the person it works for may do, and of that no more than the store's
 * limit per area. The two are separate on purpose - a conversation about a product should not be one misread sentence
 * away from a tax rate, although the person could change it by hand.
 *
 * NEVER, whatever the limit says: PHP code, the system, and the export of personal data. Decisions about requests and
 * the prices of quotes only when the store switched them on.
 *
 * A Claude app somebody connected themselves has no limit of the store; only PHP code stays closed to it.
 */
class AssistantLimit
{
    /** What the assistant may do until a store decides: build the catalogue and explain the settings */
    public const DEFAULT = 'catalog:manage,materials:manage,conversations:manage,settings:view';

    /** Areas that are not offered */
    public const CLOSED_AREAS = ['system', 'code'];

    public const DECISIONS = [Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE, Permissions::QUOTES_PRICE];

    public function __construct(protected AccessCheck $access, protected Permissions $permissions)
    {
    }

    /**
     * The store's limit.
     *
     * @param string|null $setting The setting's value (`ai_admin_areas`); null when nobody ever decided
     * @param bool $decisions Whether it may decide requests and price quotes
     */
    public function getLimit(?string $setting, bool $decisions): PermissionSet
    {
        $offered = $this->getOffered();
        $chosen = \array_map('trim', \explode(',', $setting ?? self::DEFAULT));
        $limit = \array_values(\array_intersect($chosen, $offered));

        return new PermissionSet($decisions ? \array_merge($limit, self::DECISIONS) : $limit);
    }

    /**
     * What the assistant may do for whoever acts in this request.
     *
     * @return list<string>
     */
    public function getPermissions(PermissionSet $limit): array
    {
        return $this->access->getSet()->intersect($limit)->toList();
    }

    /**
     * What a Claude app may do for the person who connected it.
     *
     * @return list<string>
     */
    public function getPermissionsOfOwnApp(): array
    {
        $code = $this->permissions->of('code', Permissions::LEVEL_MANAGE);

        return $this->access->getSet()->without([$code], $this->permissions)->toList();
    }

    /**
     * The permissions a store can choose from for the limit, without the separate rights.
     *
     * @return list<string>
     */
    public function getOffered(): array
    {
        $offered = [];

        foreach ($this->permissions->getAreas() as $area) {
            if (\in_array($area->name, self::CLOSED_AREAS, true)) {
                continue;
            }

            foreach ($area->levels as $level) {
                $offered[] = $this->permissions->of($area->name, $level);
            }
        }

        return $offered;
    }

    /**
     * Whether one of the permissions is a decision: the assistant asks for a yes before every one, whoever it works for.
     *
     * @param list<string> $permissions
     */
    public function isDecision(array $permissions): bool
    {
        return \array_intersect(self::DECISIONS, $permissions) !== [];
    }
}
