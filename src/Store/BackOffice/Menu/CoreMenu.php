<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\Menu;

use Rovexo\CbxCore\Access\MenuFilter;
use Rovexo\CbxCore\Access\Staff\PermissionsScreen;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * CBX's own back-office menu as a definition: titles are KText keys, links are names of controllers.
 *
 * The sections, in order: catalog, commerce2, shop, shopsetup, assistant, automation, system, legacycheckout.
 * commerce2 and legacycheckout are there while Commerce is on, shop and shopsetup while it is off. Where the host has
 * the checkout (Magento), shop, shopsetup and legacycheckout are not there at all, nor are the product lists and the
 * store's information.
 */
class CoreMenu
{
    public function __construct(
        protected HostCommerce $host,
        protected CommerceMode $commerce,
        protected CommerceMenu $commerceMenu,
        protected ClassicCheckoutMenu $classicCheckout,
        protected AssistantMenu $assistant,
        protected MenuFilter $permissions,
        protected PermissionsScreen $permissionsScreen
    ) {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getDefinition(): array
    {
        $hasCheckout = !$this->host->hostOwnsCheckout();
        $sellsWithCommerce = $this->commerce->isEnabled();

        $sections = ['catalog' => ['items' => $this->getCatalog($hasCheckout)]];

        // With Commerce on it is how the store sells: its group comes right after the catalogue, unfolded
        if ($sellsWithCommerce) {
            $sections['commerce2'] = ['listClass' => 'cb-menu-list-commerce2', 'items' => [
                'commerce2' => ['title' => 'COMMERCE2_MENU_GROUP', 'open' => true, 'children' => $this->commerceMenu->getItems($hasCheckout)],
            ]];
        } elseif ($hasCheckout) {
            $sections += $this->classicCheckout->getSections();
        }

        $sections['assistant'] = ['items' => [
            'adminchatadvisor' => ['title' => 'AI Assistant', 'children' => $this->assistant->getItems()],
        ]];
        $sections['automation'] = ['items' => $this->getAutomation()];
        $sections['system'] = ['items' => $this->getSystem($hasCheckout)];

        if ($sellsWithCommerce && $hasCheckout) {
            $sections['legacycheckout'] = $this->classicCheckout->getLegacySection();
        }

        return $sections;
    }

    /**
     * @param bool $hasCheckout Whether the checkout is CBX's and not the host's
     * @return array<string, array<string, mixed>>
     */
    protected function getCatalog(bool $hasCheckout): array
    {
        $items = [
            'admindashboard'      => ['title' => 'Dashboard', 'controller' => 'admindashboard', 'ajax' => false],
            // The setup assistant's overview, or its welcome while the store is not set up
            'adminsetupassistant' => ['title' => ['SETUP_ASSISTANT_MENU', 'Setup assistant'], 'controller' => 'adminsetupassistant'],
            'adminproducttree'    => ['title' => 'Products', 'type' => 'producttree', 'controller' => 'adminproducts'],
        ];

        if ($hasCheckout) {
            $items['adminlists'] = ['title' => 'Product Lists', 'controller' => 'adminlists'];
        }

        return $items + [
            'admincalculations'    => ['title' => 'Calculations', 'controller' => 'admincalculations'],
            'adminproducttransfer' => ['title' => 'Product Transfer', 'controller' => 'adminproducttransfer'],
            'adminmaterials'       => ['title' => 'Materials', 'children' => [
                'adminparts'       => ['title' => 'Parts', 'controller' => 'adminparts'],
                'adminpartsources' => ['title' => 'Part sources', 'controller' => 'adminpartsources'],
                'adminbomkits'     => ['title' => 'Kits', 'controller' => 'adminbomkits'],
                'adminbomcheck'    => ['title' => 'Materials check', 'controller' => 'adminbomcheck'],
                'adminbompreview'  => ['title' => 'Materials preview', 'controller' => 'adminbompreview'],
                'adminbomchanges'  => ['title' => 'Materials history', 'controller' => 'adminbomchanges'],
            ]],
        ];
    }

    /**
     * @return array<string, array<string, mixed>> What other systems use to talk to the store: keys and webhooks
     */
    protected function getAutomation(): array
    {
        return ['adminautomation' => ['title' => ['ADMIN_MENU_AUTOMATION', 'Automation'], 'children' => [
            // Everybody has a page of their own keys; who may see the connections starts with all of them
            'adminapitokens'        => ['title' => ['KEYS_TITLE', 'Keys'], 'controller' => $this->permissions->mayOpen('adminapitokens') ? 'adminapitokens' : 'adminmykeys'],
            'adminwebhooks'         => ['title' => 'Webhooks', 'controller' => 'adminwebhooks'],
            'admincustomerwebhooks' => ['title' => ['CWH_ADMIN_TITLE', 'Customer webhooks'], 'controller' => 'admincustomerwebhooks'],
        ]]];
    }

    /**
     * @param bool $hasCheckout Whether the checkout is CBX's and not the host's
     * @return array<string, array<string, mixed>>
     */
    protected function getSystem(bool $hasCheckout): array
    {
        $items = [];

        // The store's name, address and tax details: right above Settings, the other screen that is set up once. A
        // host with a checkout of its own keeps them itself.
        if ($hasCheckout) {
            $items['adminshopdata'] = ['title' => 'Store Information', 'controller' => 'adminshopdata'];
        }

        $items['adminconfig'] = ['title' => 'Settings', 'controller' => 'adminconfig'];

        // Roles, the people who have them, and who handles what
        if ($this->permissionsScreen->mayOpen()) {
            $items['adminpermissions'] = ['title' => ['PERMISSIONS_TITLE', 'Permissions'], 'controller' => 'adminpermissions'];
        }

        return $items + [
            'admintrackingevents' => ['title' => ['TRACKING_SETTINGS_GROUP', 'Conversion tracking'], 'controller' => 'admintrackingevents'],
            'adminlanguages'      => ['title' => ['CBX_TRANSLATE_LANGUAGES', 'Languages'], 'controller' => 'adminlanguages'],
            // Who in the team opened, changed, downloaded or anonymised customers' data
            'adminstaffaudit'     => ['title' => ['STAFF_AUDIT_TITLE', 'Staff activity'], 'controller' => 'adminstaffaudit'],
            'adminhelp'           => ['title' => 'Help', 'controller' => 'adminhelp'],
        ];
    }
}
