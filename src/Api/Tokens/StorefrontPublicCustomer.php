<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;

/**
 * The one customer record everybody without a token of their own acts as on the storefront API.
 *
 * Migration 3.8.18 makes it. It has the default customer group, so an anonymous caller sees the public
 * prices, and it is no temporary record, so the cleanup never removes it.
 */
class StorefrontPublicCustomer
{
    public function __construct(protected SystemVariables $variables)
    {
    }

    /**
     * @return int The id of the customer record; 0 while the migration has not run
     */
    #[LegacyName('ConfigboxApiTokenHelper::getPublicUserId')]
    public function getId(): int
    {
        return (int) $this->variables->get('storefront_public_user_id');
    }
}
