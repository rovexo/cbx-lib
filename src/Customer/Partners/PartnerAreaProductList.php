<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use CbSettings;
use ConfigboxStorefrontCatalogHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Where the partner area's "Configure a product" button leads.
 */
class PartnerAreaProductList
{
    /** The Commerce setting with the product list the store chose for the partner area */
    public const SETTING = 'partner_area_list_id';

    public function __construct(
        protected CommerceSettings $settings,
        protected HostCommerce $hostCommerce,
        protected Database $database
    ) {
    }

    /**
     * @return int The product list the store chose in its settings; 0 when it chose none (getUrl() then takes
     *             the store's "continue shopping" list)
     */
    #[LegacyName('ConfigboxCommerce2Partner::getAreaProductListId')]
    public function getId(): int
    {
        return max(0, (int) $this->settings->get(self::SETTING));
    }

    /**
     * @return string The address "Configure a product" leads to: the list the store chose for the partner
     *                area, else the store's "continue shopping" list; '' when it chose neither, or when that
     *                list is gone or unpublished - no button then
     */
    #[LegacyName('ConfigboxCommerce2Partner::getProductListUrl')]
    public function getUrl(): string
    {
        // The host has the product pages (Magento): there is no list to choose, the shop's start page it is
        if ($this->hostCommerce->hostOwnsProductPages()) {
            return $this->getListUrl(0);
        }

        $listId = $this->getId();

        if ($listId === 0) {
            $listId = $this->getContinueListId();
        }

        if ($listId === 0) {
            return '';
        }

        $found = (int) $this->database->getValue("SELECT `id` FROM `#__cbx_lists` WHERE `id` = :id AND `published` = '1'", ['id' => $listId]);

        if ($found === 0) {
            return '';
        }

        return $this->getListUrl($listId);
    }

    /**
     * @return int The product list "continue shopping" leads to (Settings, Checkout); 0 for none
     */
    protected function getContinueListId(): int
    {
        $listId = CbSettings::getInstance()->get('continue_list_id');

        return \is_scalar($listId) ? (int) $listId : 0;
    }

    /**
     * @return string The address of a product list's page; where the host has the shop's lists, the shop's start page
     */
    protected function getListUrl(int $listId): string
    {
        $url = ConfigboxStorefrontCatalogHelper::getProductListUrl($listId, false);

        return \is_string($url) ? $url : '';
    }
}
