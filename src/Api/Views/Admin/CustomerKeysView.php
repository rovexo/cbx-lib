<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/** The keys of customers, sales partners and their systems. */
#[LegacyName('ConfigboxViewAdmincustomerkeys')]
class CustomerKeysView extends ApiTokensView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admincustomerkeys';

    public $controllerName = 'admincustomerkeys';

    protected function getFixedFilters()
    {
        return ['apitokens.key_group' => 'customers'];
    }

    public function getIntro()
    {
        return KText::_('KEYS_INTRO_CUSTOMERS', 'Customers and sales partners make these in their own account, for their own systems and AI agents. Each works only for the customer it belongs to.');
    }

    protected function getAddTitle()
    {
        return '';
    }

    protected function getHiddenFilters()
    {
        return ['scopes'];
    }

    protected function getHiddenColumns()
    {
        return [];
    }

}
