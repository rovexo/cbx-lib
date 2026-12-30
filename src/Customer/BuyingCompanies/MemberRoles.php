<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What a member of a buying company is: a buyer, an approver or an administrator.
 *
 * The role is on the member's works_at row (`#__cbx_party_relationship`.`role`). A sales partner's people have
 * none - that is how the two kinds of company are told apart.
 */
class MemberRoles
{
    public const BUYER = 'buyer';
    public const APPROVER = 'approver';
    public const ADMIN = 'admin';

    /**
     * @return array<string, string> Role => what it is called, in the language of the request
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getRoles')]
    public function getLabels(): array
    {
        return [
            self::BUYER => KText::_('COMMERCE2_COMPANY_ROLE_BUYER', 'Buyer'),
            self::APPROVER => KText::_('COMMERCE2_COMPANY_ROLE_APPROVER', 'Approver'),
            self::ADMIN => KText::_('COMMERCE2_COMPANY_ROLE_ADMIN', 'Administrator'),
        ];
    }

    public function isRole(string $role): bool
    {
        return \in_array($role, [self::BUYER, self::APPROVER, self::ADMIN], true);
    }

    /**
     * @return bool Whether somebody with this role decides the orders that wait for the company's approval
     */
    public function approves(mixed $role): bool
    {
        return \in_array($role, [self::APPROVER, self::ADMIN], true);
    }
}
