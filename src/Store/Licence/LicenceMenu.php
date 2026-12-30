<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use ConfigboxBackOfficePermissions;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The back-office menu under this licence (decision D4): entries of unlicensed add-ons go, and ONE muted entry
 * per unlicensed add-on stays, leading to the licence screen - the pattern of the "Sales partners · off" entry.
 */
class LicenceMenu
{
    /** @var array<string, string> Where each add-on's muted entry goes: where its screens would be */
    public const PLACES = [
        Addons::BOM => 'catalog',
        Addons::PORTAL => 'commerce2',
        Addons::AI => 'automation',
    ];

    public function __construct(
        protected ControllerGate $gate,
        protected LicenceServer $server,
        protected LicenceState $state,
        protected Addons $addons,
        protected AddonNames $names,
        protected LicenceLinks $links
    ) {
    }

    /**
     * @param array<array-key, mixed> $sections As Store\BackOffice\Menu\CoreMenu gives them
     * @return array<array-key, mixed> The sections under this licence
     */
    #[LegacyName('ConfigboxLicense::filterMenuDefinition')]
    public function filter(array $sections): array
    {
        foreach ($sections as $sectionId => $section) {
            if (\is_array($section) && isset($section['items']) && \is_array($section['items'])) {
                $section['items'] = $this->filterItems($section['items']);
                $sections[$sectionId] = $section;
            }
        }

        if (!$this->server->isEnforced() || !$this->maySeeLicenceEntries()) {
            return $sections;
        }

        $unchecked = $this->state->isUnchecked();

        foreach (static::PLACES as $addon => $sectionId) {
            if ($this->addons->has($addon)) {
                continue;
            }

            $name = $this->names->getName($addon);

            $entry = [
                'title'      => $name,
                'url'        => $this->links->getLicenceScreenLink(),
                'ajax'       => true,
                'hint'       => $unchecked
                    ? \str_replace('{addon}', $name, KText::_('LICENCE_NEEDS_LICENCE_HINT', '{addon} comes with a CBX licence that includes it. Enter your licence key to use it.'))
                    : \str_replace('{addon}', $name, KText::_('LICENCE_NOTICE_NOT_LICENSED_TITLE', '{addon} is not part of your CBX licence')),
                'note'       => $unchecked ? ['LICENCE_NEEDS_LICENCE_SHORT', 'Needs a licence'] : ['LICENCE_NOT_IN_LICENCE_SHORT', 'Not in your licence'],
                'muted'      => true,
                'cssClasses' => 'cb-menu-item-off cb-menu-item-unlicensed cb-menu-item-unlicensed-' . $addon,
            ];

            if ($sectionId === 'commerce2' && Claims::at($sections, 'commerce2', 'items', 'commerce2', 'children') !== null) {
                $sections = $this->withChild($sections, 'licence_' . $addon, $entry);
                continue;
            }

            $section = $sections[$sectionId] ?? null;

            if (!\is_array($section)) {
                $section = ['items' => []];
            }

            $items = $section['items'] ?? [];

            if (\is_array($items)) {
                $items['licence_' . $addon] = $entry;
                $section['items'] = $items;
            }

            $sections[$sectionId] = $section;
        }

        return $sections;
    }

    /**
     * @param array<array-key, mixed> $items
     * @return array<array-key, mixed>
     */
    protected function filterItems(array $items): array
    {
        $kept = [];

        foreach ($items as $id => $item) {
            if (\is_array($item) && !empty($item['controller']) && !$this->gate->mayOpen(Claims::text($item['controller']))) {
                continue;
            }

            if (\is_array($item) && !empty($item['children']) && \is_array($item['children'])) {
                $item['children'] = $this->filterItems($item['children']);

                // A group left empty by the licence goes too (Materials, AI Assistant, Automation)
                if (\count($item['children']) === 0 && empty($item['controller']) && empty($item['url'])) {
                    continue;
                }
            }

            $kept[$id] = $item;
        }

        return $kept;
    }

    /**
     * Puts an entry among the children of the Commerce entry.
     *
     * @param array<array-key, mixed> $sections
     * @param array<string, mixed> $entry
     * @return array<array-key, mixed>
     */
    protected function withChild(array $sections, string $id, array $entry): array
    {
        $section = $sections['commerce2'] ?? null;
        $items = \is_array($section) ? ($section['items'] ?? null) : null;
        $item = \is_array($items) ? ($items['commerce2'] ?? null) : null;
        $children = \is_array($item) ? ($item['children'] ?? null) : null;

        if (!\is_array($section) || !\is_array($items) || !\is_array($item) || !\is_array($children)) {
            return $sections;
        }

        $children[$id] = $entry;
        $item['children'] = $children;
        $items['commerce2'] = $item;
        $section['items'] = $items;
        $sections['commerce2'] = $section;

        return $sections;
    }

    /**
     * @return bool Whether the person may change the settings: only then the muted entries show. The back-office
     *              permissions are not moved yet
     */
    protected function maySeeLicenceEntries(): bool
    {
        return ConfigboxBackOfficePermissions::can(ConfigboxBackOfficePermissions::SETTINGS) != false;
    }
}
