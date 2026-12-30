<?php

namespace Rovexo\CbxCore\Api\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * The keys customers and sales partners made in their own area, those of system accesses, and those made for a customer on
 * the command line. They are revoked here, never made or changed.
 */
#[LegacyName('ConfigboxControllerAdmincustomerkeys')]
class CustomerKeysController extends ApiTokensController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admincustomerkeys';

    /** @return KenedoView */
    protected function getDefaultViewList()
    {
        return KenedoView::getView('ConfigboxViewAdmincustomerkeys');
    }

    protected function getKindToMake()
    {
        return '';
    }

    protected function isOfThisScreen($record)
    {
        return Row::of($record)?->string('key_group') === 'customers';
    }

}
