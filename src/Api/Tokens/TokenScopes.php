<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use KText;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What a key may do, in the words of the permissions (Access\Permissions): `catalog:view`, `orders:manage`,
 * `quotes:price`. One vocabulary for staff roles, keys, AI tools, the API and the command line.
 *
 *   1. Within an area, manage covers view (ScopeGrants::includes()).
 *   2. Across areas, nothing covers anything. The separate rights (`quotes:price`, `customers:approve` ...) are in
 *      no area's manage.
 *   3. The BASIC LISTS are the floor: every key of the store reads currencies, tax classes, countries, units and
 *      the names of methods (`lists:view`, EntityAreas::BASIC_LISTS). Nobody grants it.
 *   4. code:manage is never enough on its own: writing a calculation as PHP needs catalog:manage as well.
 *
 * THE AREAS THAT ACT AS ONE PERSON (getPartyAreas()) are for customers: `shop` shops as a named customer, so prices
 * follow that customer's group; `account` is that person's own quotes, orders and addresses, `company` their
 * company, `partner` a sales partner's customers. A key holds permissions of these areas OR of the store, never
 * both (ScopeLists::normalise() refuses the mix, ScopeGrants::includes() never crosses the line).
 * `company:approve` exists for people only: no key may hold it.
 */
class TokenScopes
{
    public const AREA_CATALOG = 'catalog';

    public const AREA_MATERIALS = 'materials';

    public const AREA_QUOTES = 'quotes';

    public const AREA_ORDERS = 'orders';

    public const AREA_PAYMENTS = 'payments';

    public const AREA_CUSTOMERS = 'customers';

    public const AREA_CONVERSATIONS = 'conversations';

    public const AREA_SETTINGS = 'settings';

    /** Keys, webhooks, PunchOut accounts, system accesses. In no preset */
    public const AREA_CONNECTIONS = 'connections';

    public const AREA_SYSTEM = 'system';

    public const AREA_CODE = 'code';

    /** The basic lists, which every key of the store reads. Asked for, never granted */
    public const AREA_LISTS = 'lists';

    /** Shopping as a named customer: the configurator and the cart */
    public const AREA_SHOP = 'shop';

    /** One person's own quotes, orders and addresses */
    public const AREA_ACCOUNT = 'account';

    /** The person's company: its people and documents */
    public const AREA_COMPANY = 'company';

    /** For a person of a sales partner: the partner's customers and their quotes and orders */
    public const AREA_PARTNER = 'partner';

    public const LEVEL_VIEW = Permissions::LEVEL_VIEW;

    public const LEVEL_MANAGE = Permissions::LEVEL_MANAGE;

    /**
     * Shop only: commit the customer to a purchase (accept a quote, place an order). Above manage: it covers manage
     * and view. A level of its own because "may fill my cart" and "may buy in my name" are different things to
     * consent to.
     */
    public const LEVEL_ORDER = 'order';

    /** Between the area and the level */
    public const SEPARATOR = Permissions::SEPARATOR;

    /** The add-on an area needs on top of `ai` (the API itself is `ai`): area => add-on */
    public const AREA_ADDONS = [
        self::AREA_MATERIALS => 'bom',
        self::AREA_PARTNER => 'portal',
    ];

    public function __construct(protected Permissions $permissions)
    {
    }

    /**
     * The areas: what a key can touch, with the levels it can be given at. The areas of the store come from
     * Permissions, those a store added included; a separate right is a level of its area.
     *
     * @return array<string, array{label: string, holds: string, levels: list<string>}>
     */
    #[LegacyName('ConfigboxApiTokenHelper::getAreas')]
    public function getAreas(): array
    {
        $areas = [];

        foreach ($this->permissions->getAreas() as $area) {
            $areas[$area->name] = ['label' => $area->label, 'holds' => $area->covers, 'levels' => $area->levels];
        }

        foreach ($this->permissions->getSeparateRights() as $permission => $right) {
            $parsed = $this->parse($permission);

            if ($parsed !== null && isset($areas[$parsed[0]])) {
                $areas[$parsed[0]]['levels'][] = $parsed[1];
            }
        }

        return $areas + $this->getAreasOfPersons();
    }

    /**
     * @return array<string, array{label: string, holds: string, levels: list<string>}>
     */
    protected function getAreasOfPersons(): array
    {
        return [
            self::AREA_SHOP => [
                'label'  => KText::_('PERMISSION_AREA_SHOP', 'Shop'),
                'holds'  => KText::_('PERMISSION_AREA_SHOP_COVERS', 'As one customer: see products at their prices, configure them, fill a cart and request quotes.'),
                'levels' => [self::LEVEL_VIEW, self::LEVEL_MANAGE, self::LEVEL_ORDER],
            ],
            self::AREA_ACCOUNT => [
                'label'  => KText::_('PERMISSION_AREA_ACCOUNT', 'Own account'),
                'holds'  => KText::_('PERMISSION_AREA_ACCOUNT_COVERS', 'As one customer: their own quotes, orders, addresses and webhooks.'),
                'levels' => [self::LEVEL_VIEW, self::LEVEL_MANAGE],
            ],
            self::AREA_COMPANY => [
                'label'  => KText::_('PERMISSION_AREA_COMPANY', 'Own company'),
                'holds'  => KText::_('PERMISSION_AREA_COMPANY_COVERS', 'As one customer: their company, its people and its quotes and orders.'),
                'levels' => [self::LEVEL_VIEW],
            ],
            self::AREA_PARTNER => [
                'label'  => KText::_('PERMISSION_AREA_PARTNER', 'Sales partner'),
                'holds'  => KText::_('PERMISSION_AREA_PARTNER_COVERS', 'As one person of a sales partner: the partner\'s customers and their quotes and orders.'),
                'levels' => [self::LEVEL_VIEW, self::LEVEL_MANAGE],
            ],
        ];
    }

    /**
     * @param string $area One of the AREA_ constants
     * @param string $level One of the LEVEL_ constants
     * @return string The scope, "orders:view"
     */
    #[LegacyName('ConfigboxApiTokenHelper::scope')]
    public function of(string $area, string $level): string
    {
        return $area . self::SEPARATOR . $level;
    }

    /**
     * @return array{0: string, 1: string}|null Area and level; null for a text that is no scope
     */
    #[LegacyName('ConfigboxApiTokenHelper::parseScope')]
    public function parse(string $scope): ?array
    {
        $parts = \explode(self::SEPARATOR, $scope, 2);

        if (\count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        return [$parts[0], $parts[1]];
    }

    /**
     * Every scope that can be granted, in the order they are stored in. A token with anything else is a typo,
     * and minting says so instead of storing a permission that grants nothing.
     *
     * @return list<string>
     */
    #[LegacyName('ConfigboxApiTokenHelper::getKnownScopes')]
    public function getKnown(): array
    {
        $scopes = [];

        foreach ($this->getAreas() as $area => $info) {
            foreach ($info['levels'] as $level) {
                $scopes[] = $this->of($area, $level);
            }
        }

        return $scopes;
    }

    /**
     * What every key of the store has without being granted it (rule 3).
     *
     * @return list<string>
     */
    #[LegacyName('ConfigboxApiTokenHelper::getFloorScopes')]
    public function getFloor(): array
    {
        return [$this->of(self::AREA_LISTS, self::LEVEL_VIEW)];
    }

    /**
     * What each scope grants, in the words somebody ticks a box by.
     *
     * @return array<string, string> Scope => description, in the order of getKnown()
     */
    #[LegacyName('ConfigboxApiTokenHelper::getScopeDescriptions')]
    public function getDescriptions(): array
    {
        $areas = $this->getAreas();
        $descriptions = [];

        foreach ($areas as $area => $info) {
            foreach ($info['levels'] as $level) {
                $descriptions[$this->of($area, $level)] = $this->describe($area, $level, $info['holds']);
            }
        }

        return $descriptions;
    }

    /**
     * The areas whose scopes act as one person.
     *
     * @return list<string>
     */
    #[LegacyName('ConfigboxApiTokenHelper::getPartyAreas')]
    public function getPartyAreas(): array
    {
        return [self::AREA_SHOP, self::AREA_ACCOUNT, self::AREA_COMPANY, self::AREA_PARTNER];
    }

    /**
     * Whether a scope acts as one person: one of the shop, account, company or partner area. Every rule that
     * keeps a customer's credential from reaching across customers reads this one test.
     */
    #[LegacyName('ConfigboxApiTokenHelper::isStorefrontScope')]
    public function actsAsOnePerson(string $scope): bool
    {
        $parsed = $this->parse($scope);

        return $parsed !== null && \in_array($parsed[0], $this->getPartyAreas(), true);
    }

    /**
     * @return string The add-on the area needs besides `ai`; '' for an area that needs none
     */
    #[LegacyName('ConfigboxApiTokenHelper::getAreaAddon')]
    public function getAddonOfArea(string $area): string
    {
        return self::AREA_ADDONS[$area] ?? '';
    }

    /**
     * @param string $holds What the area holds, in the language of the request
     */
    protected function describe(string $area, string $level, string $holds): string
    {
        $right = $this->permissions->getSeparateRights()[$this->of($area, $level)] ?? null;

        if ($right !== null) {
            return $right->allows;
        }

        if ($level === self::LEVEL_ORDER) {
            return KText::_('PERMISSION_SHOP_ORDER_ALLOWS', 'Place binding orders and accept quotes in the customer\'s name.');
        }

        return ($level === self::LEVEL_MANAGE)
            ? \sprintf(KText::_('PERMISSION_DESCRIBE_MANAGE', 'See, create, change and delete: %s'), $holds)
            : \sprintf(KText::_('PERMISSION_DESCRIBE_VIEW', 'See: %s'), $holds);
    }
}
