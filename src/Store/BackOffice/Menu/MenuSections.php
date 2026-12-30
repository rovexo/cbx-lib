<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\Menu;

use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Access\MenuFilter;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerMenu;
use Rovexo\CbxCore\Store\Licence\LicenceMenu;
use Throwable;

/**
 * The back-office menu of the current person on the current system: gated, customized, translated, with its
 * addresses. Every host's menu is built from this: CBX's own column, Joomla's side bar, the menus of WordPress and
 * Magento, the side bars of Laravel and Symfony.
 *
 * getSections() answers sections in order, each with its items:
 *
 *     'system' => [
 *         'id'        => 'system',
 *         'listClass' => '',                      // extra CSS class of the section's list, or ''
 *         'items'     => [
 *             'adminconfig' => [
 *                 'id'         => 'adminconfig',
 *                 'type'       => 'link',         // link | group | producttree
 *                 'title'      => 'Settings',     // translated, NOT HTML-escaped
 *                 'controller' => 'adminconfig',  // '' for a link that names a url of its own
 *                 'url'        => '/administrator/index.php?option=com_configbox&controller=adminconfig',
 *                 'ajax'       => true,           // opens inside the back office without a page load
 *                 'cssName'    => 'adminconfig',  // the item's 'item-<cssName>' class
 *                 'cssClasses' => '',             // further classes of the item, e.g. 'cb-menu-item-off'
 *                 'hint'       => '',             // tooltip (translated), e.g. why an item is off
 *                 'note'       => '',             // short muted text after the title (translated), e.g. 'off'
 *                 'muted'      => false,          // shown dimmed: a feature that is switched off
 *                 'badge'      => '',             // a count or word next to the title, '' for none
 *                 'badgeStyle' => 'warning',      // Bootstrap colour of the badge
 *                 'open'       => false,          // a group shown unfolded on page load
 *                 'children'   => [],             // items of a group, the same shape
 *             ],
 *         ],
 *     ],
 *
 * The address is unencoded (plain '&'): escape it where you print it. `controller` is there because hosts key their
 * menus on something other than an address: WordPress registers a page slug per screen, Magento a route.
 * `producttree` is the one item that is a view and no link (the product tree stands in the menu); a host that cannot
 * show it links to `url`, the list of products.
 *
 * WHERE A STORE CHANGES IT. An observer of onConfigboxGetAdminMenu gets the definition by reference once the gates of
 * CBX's own entries have run, so it sees the entries this person gets. Titles are still KText keys and links still
 * names of controllers then:
 *
 *     function onConfigboxGetAdminMenu(&$sections) {
 *         // A screen of the store's own, after Settings
 *         $sections['system']['items'] = Cbx::get(MenuItems::class)->insertAfter($sections['system']['items'], 'adminexports', [
 *             'title'      => 'Exports',          // a KText key or plain text, translated either way
 *             'controller' => 'adminexports',
 *         ], 'adminconfig');
 *
 *         unset($sections['system']['items']['adminhelp']);  // an entry of CBX the store has no use for
 *     }
 *
 * Which keys an entry takes: MenuItems. Which sections there are and when: CoreMenu. An entry for a screen that needs
 * a permission is left out for a person without it: by its `controller` where Access\MenuFilter knows it, or by a
 * 'capability' on an entry that has an address only.
 *
 * The event runs on every page of the back office. An observer that throws is logged and the menu stays as CBX
 * defined it: a broken customization must not take a store's navigation away.
 *
 * The menu only shows a link; the controller is what refuses. Offer nobody a link the controller turns away.
 *
 * @see docs/customization/com_configbox_admin_menu.md
 */
class MenuSections
{
    public const EVENT = 'onConfigboxGetAdminMenu';

    /** @var array<array-key, array<string, mixed>>|null The menu of this request */
    protected ?array $sections = null;

    public function __construct(
        protected CoreMenu $core,
        protected ManagerIdentity $manager,
        protected ManagerMenu $managerMenu,
        protected MenuFilter $permissions,
        protected LicenceMenu $licence,
        protected MenuItems $items
    ) {
    }

    /**
     * @return array<array-key, array<string, mixed>> The sections by their id, in order
     */
    #[LegacyName('ConfigboxAdminMenuHelper::getMenuSections')]
    public function getSections(): array
    {
        return $this->sections ??= $this->resolve($this->getDefinition());
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function getDefinition(): array
    {
        // A regional sales manager gets the menu of what they can use. A store's own entries are not added: the
        // controller behind one would refuse them (ScopeScreens).
        if ($this->manager->isRestricted()) {
            return $this->managerMenu->getDefinition();
        }

        // No entry for a screen the person has no permission for, and none for a screen of an add-on the licence
        // lacks: one muted entry per such add-on instead, which leads to the licence's screen.
        $definition = $this->licence->filter($this->permissions->filterSections($this->core->getDefinition()));

        // A store's entries say what they need, so they are asked as well
        return $this->permissions->filterSections($this->customize($definition));
    }

    /**
     * @param array<array-key, mixed> $definition
     * @return array<array-key, mixed>
     */
    protected function customize(array $definition): array
    {
        $customized = $definition;

        try {
            KenedoObserver::triggerEvent(static::EVENT, [&$customized]);
        } catch (Throwable $e) {
            KLog::log('Admin menu: an ' . static::EVENT . ' observer threw, so the menu shows the core items only this request. ' . $e->getMessage(), 'error');

            return $definition;
        }

        return $this->toList($customized);
    }

    /**
     * @param mixed $sections What an observer left
     * @return array<array-key, mixed>
     */
    protected function toList(mixed $sections): array
    {
        return \is_array($sections) ? $sections : [];
    }

    /**
     * @param array<array-key, mixed> $definition
     * @return array<array-key, array<string, mixed>>
     */
    protected function resolve(array $definition): array
    {
        $sections = [];

        foreach ($definition as $id => $section) {
            if (!\is_array($section)) {
                continue;
            }

            $items = $section['items'] ?? [];
            $items = $this->items->resolve(\is_array($items) ? $items : [], 'section "' . $id . '"');

            if ($items === []) {
                continue;
            }

            $listClass = $section['listClass'] ?? '';

            $sections[$id] = [
                'id'        => (string) $id,
                'listClass' => \is_scalar($listClass) ? (string) $listClass : '',
                'items'     => $items,
            ];
        }

        return $sections;
    }
}
