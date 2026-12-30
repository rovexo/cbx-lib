<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use KLog;
use KText;
use Rovexo\CbxCore\Framework\Events\Observers;

/**
 * The one list of permissions of the store. Staff roles, website approvers, keys, assistants and the command
 * line are all written in these words.
 *
 * A permission is `<area>:<level>`. The rules:
 *
 *   1. `manage` includes `view` of the same area. Nothing else includes anything (PermissionSet::covers()).
 *   2. The separate rights (`customers:approve`, `orders:approve`, `quotes:price`, `customers:privacy`) are in no
 *      level: whoever manages the quotes does not set their prices.
 *   3. `code` has only `manage`. Reading a calculation written in PHP is reading the catalogue.
 *
 * A STORE ADDS AN AREA with the event `onCbxPermissionAreas(array &$areas)`: name => Area. It then stands in the
 * roles, the key form and the overview like the others. A name that is taken, or no name at all, is left out and
 * logged.
 *
 * @see docs/technical/com_configbox_permissions.md
 */
class Permissions
{
    public const LEVEL_VIEW = 'view';

    public const LEVEL_MANAGE = 'manage';

    /** Between the area and the level */
    public const SEPARATOR = ':';

    public const EVENT_AREAS = 'onCbxPermissionAreas';

    public const CUSTOMERS_APPROVE = 'customers:approve';

    public const ORDERS_APPROVE = 'orders:approve';

    public const QUOTES_PRICE = 'quotes:price';

    public const CUSTOMERS_PRIVACY = 'customers:privacy';

    /** The areas no role, key preset or assistant has unless somebody gives them on purpose */
    public const SENSITIVE_AREAS = ['connections', 'system', 'code'];

    /** @var array<string, Area>|null */
    protected ?array $areas = null;

    /**
     * @return array<string, Area> Name => area, in the order they are shown in
     */
    public function getAreas(): array
    {
        if ($this->areas !== null) {
            return $this->areas;
        }

        $areas = [];

        foreach ($this->getCoreAreas() as $area) {
            $areas[$area->name] = $area;
        }

        foreach ($this->collectOwnAreas() as $area) {
            if (!$area instanceof Area || \preg_match('/^[a-z][a-z0-9_]{1,40}$/', $area->name) !== 1 || isset($areas[$area->name])) {
                KLog::log('Permissions: an area a customization adds was left out. It has to be an ' . Area::class . ' with a name of small letters, digits and _ that is not taken: ' . \get_debug_type($area) . ($area instanceof Area ? ' "' . $area->name . '"' : ''), 'warning');
                continue;
            }

            $areas[$area->name] = new Area($area->name, $area->label, $area->covers, $area->hint, $area->levels, true);
        }

        return $this->areas = $areas;
    }

    /**
     * @return array<array-key, mixed> What a customization's observers added, whatever it is
     */
    protected function collectOwnAreas(): array
    {
        $own = [];
        Observers::triggerEvent(self::EVENT_AREAS, [&$own]);

        return $own;
    }

    /**
     * @return array<string, SeparateRight> The whole name => the right
     */
    public function getSeparateRights(): array
    {
        $rights = [
            new SeparateRight(
                self::CUSTOMERS_APPROVE,
                KText::_('PERMISSION_CUSTOMERS_APPROVE', 'Approve accounts'),
                KText::_('PERMISSION_CUSTOMERS_APPROVE_ALLOWS', 'Decide on sales partner and company accounts, changes to company details, the use of AI agents and system accesses.')
            ),
            new SeparateRight(
                self::ORDERS_APPROVE,
                KText::_('PERMISSION_ORDERS_APPROVE', 'Approve AI agent orders'),
                KText::_('PERMISSION_ORDERS_APPROVE_ALLOWS', 'Decide on orders an AI agent placed that the store holds back.')
            ),
            new SeparateRight(
                self::QUOTES_PRICE,
                KText::_('PERMISSION_QUOTES_PRICE', 'Price quotes'),
                KText::_('PERMISSION_QUOTES_PRICE_ALLOWS', 'Set, release or refuse the prices of a quote.')
            ),
            new SeparateRight(
                self::CUSTOMERS_PRIVACY,
                KText::_('PERMISSION_CUSTOMERS_PRIVACY', 'Export and erase personal data'),
                KText::_('PERMISSION_CUSTOMERS_PRIVACY_ALLOWS', 'Download or anonymise everything stored about a person.'),
                KText::_('PERMISSION_CUSTOMERS_PRIVACY_HINT', 'Anonymising cannot be undone.'),
                false
            ),
        ];

        $byName = [];

        foreach ($rights as $right) {
            $byName[$right->permission] = $right;
        }

        return $byName;
    }

    /**
     * @return list<string> Every permission that can be given: `catalog:view`, `catalog:manage` ... and the separate
     *                      rights
     */
    public function getAll(): array
    {
        $all = [];

        foreach ($this->getAreas() as $area) {
            foreach ($area->levels as $level) {
                $all[] = $this->of($area->name, $level);
            }
        }

        return \array_merge($all, \array_keys($this->getSeparateRights()));
    }

    public function exists(string $permission): bool
    {
        return \in_array($permission, $this->getAll(), true);
    }

    public function of(string $area, string $level): string
    {
        return $area . self::SEPARATOR . $level;
    }

    /**
     * @return array{0: string, 1: string}|null Area and level; null for a text that is no permission's
     */
    public static function parse(string $permission): ?array
    {
        $parts = \explode(self::SEPARATOR, $permission);

        return (\count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') ? [$parts[0], $parts[1]] : null;
    }

    /**
     * A permission for people: "Quotes: manage", "Price quotes". What is no permission comes back as it is.
     */
    public function getLabel(string $permission): string
    {
        $right = $this->getSeparateRights()[$permission] ?? null;

        if ($right !== null) {
            return $right->label;
        }

        $parsed = self::parse($permission);
        $area = ($parsed !== null) ? ($this->getAreas()[$parsed[0]] ?? null) : null;

        if ($parsed === null || $area === null) {
            return $permission;
        }

        return $area->label . ': ' . $this->getLevelLabel($parsed[1]);
    }

    public function getLevelLabel(string $level): string
    {
        return match ($level) {
            self::LEVEL_VIEW => KText::_('PERMISSION_LEVEL_VIEW', 'View'),
            self::LEVEL_MANAGE => KText::_('PERMISSION_LEVEL_MANAGE', 'Manage'),
            default => $level,
        };
    }

    /**
     * Forgets the areas: the language or the customization changed (tests).
     */
    public function forget(): void
    {
        $this->areas = null;
    }

    /**
     * @return list<Area>
     */
    protected function getCoreAreas(): array
    {
        return [
            new Area(
                'catalog',
                KText::_('PERMISSION_AREA_CATALOG', 'Catalogue'),
                KText::_('PERMISSION_AREA_CATALOG_COVERS', 'Products, pages, questions, answers, rules, calculations, product lists and product texts.')
            ),
            new Area(
                'materials',
                KText::_('PERMISSION_AREA_MATERIALS', 'Materials'),
                KText::_('PERMISSION_AREA_MATERIALS_COVERS', 'Parts, part sources, kits and materials lists.')
            ),
            new Area(
                'quotes',
                KText::_('PERMISSION_AREA_QUOTES', 'Quotes'),
                KText::_('PERMISSION_AREA_QUOTES_COVERS', 'Quotes and the deals on them.'),
                KText::_('PERMISSION_AREA_QUOTES_HINT', 'Setting and releasing prices is a right of its own: Price quotes.')
            ),
            new Area(
                'orders',
                KText::_('PERMISSION_AREA_ORDERS', 'Orders'),
                KText::_('PERMISSION_AREA_ORDERS_COVERS', 'Orders, shipments, dispatch and withdrawals.'),
                KText::_('PERMISSION_AREA_ORDERS_HINT', 'Marking an order as paid and issuing its invoice belong to Payments.')
            ),
            new Area(
                'payments',
                KText::_('PERMISSION_AREA_PAYMENTS', 'Payments'),
                KText::_('PERMISSION_AREA_PAYMENTS_COVERS', 'Payments, refunds, invoices, credit notes, VAT reports and tax exemptions.')
            ),
            new Area(
                'customers',
                KText::_('PERMISSION_AREA_CUSTOMERS', 'Customers'),
                KText::_('PERMISSION_AREA_CUSTOMERS_COVERS', 'Customers, companies, sales partners, territories, commission, invitations and reviews.'),
                KText::_('PERMISSION_AREA_CUSTOMERS_HINT', 'Deciding on account requests is a right of its own: Approve accounts.')
            ),
            new Area(
                'conversations',
                KText::_('PERMISSION_AREA_CONVERSATIONS', 'Conversations'),
                KText::_('PERMISSION_AREA_CONVERSATIONS_COVERS', 'What visitors and customers wrote to the AI assistant, the insights and the recommendations from it.')
            ),
            new Area(
                'settings',
                KText::_('PERMISSION_AREA_SETTINGS', 'Settings'),
                KText::_('PERMISSION_AREA_SETTINGS_COVERS', 'Store settings, store information, e-mails, customer fields, payment and shipping methods, taxes and customer groups.')
            ),
            new Area(
                'connections',
                KText::_('PERMISSION_AREA_CONNECTIONS', 'Connections'),
                KText::_('PERMISSION_AREA_CONNECTIONS_COVERS', 'Keys, webhooks, PunchOut, system accesses and what AI agents did.'),
                KText::_('PERMISSION_AREA_CONNECTIONS_HINT', 'Whoever manages this can let other systems into the store.')
            ),
            new Area(
                'system',
                KText::_('PERMISSION_AREA_SYSTEM', 'System'),
                KText::_('PERMISSION_AREA_SYSTEM_COVERS', 'Updates, repairs, system variables and the record of what staff did.')
            ),
            new Area(
                'code',
                KText::_('PERMISSION_AREA_CODE', 'PHP code'),
                KText::_('PERMISSION_AREA_CODE_COVERS', 'Calculations written as PHP, product packages that contain them, and connectors.'),
                KText::_('PERMISSION_AREA_CODE_HINT', 'Runs on the server and can do anything there. Give it only to people you trust with the whole website. Changing a calculation needs the catalogue on Manage as well.'),
                [self::LEVEL_MANAGE]
            ),
        ];
    }
}
