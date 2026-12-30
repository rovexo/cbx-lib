<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Throwable;

/**
 * The say of a person's own company: its administrator can take AI agents from a member
 * (`#__cbx_party_relationship.agents_allowed` = 0). It can only say no on top of a yes of the cascade.
 */
class CompanyDenials
{
    /** @var array<int, bool> By customer */
    protected array $denials = [];

    public function __construct(protected SchemaReader $schema, protected Parties $parties, protected Memberships $memberships)
    {
    }

    /**
     * @return bool Whether the person's company does not let them use AI agents; false for nobody, for
     *              somebody without a company, before the column is there and when it cannot be read
     */
    #[LegacyName('ConfigboxAgentAccess::isDeniedByCompany')]
    public function isDenied(int $customerId): bool
    {
        if ($customerId <= 0) {
            return false;
        }

        if (!\array_key_exists($customerId, $this->denials)) {
            $denied = false;

            try {
                if ($this->schema->hasColumn('#__cbx_party_relationship', 'agents_allowed')) {
                    $partyId = (int) $this->parties->getIdOfCustomer($customerId, false);
                    $membership = ($partyId !== 0) ? Row::of($this->getMembership($partyId)) : null;
                    $denied = ($membership !== null && $membership->raw('agents_allowed') !== null && $membership->int('agents_allowed') === 0);
                }
            } catch (Throwable) {
                $denied = false;
            }

            $this->denials[$customerId] = $denied;
        }

        return $this->denials[$customerId];
    }

    public function forget(): void
    {
        $this->denials = [];
    }

    /**
     * @return object|null The person's membership of their buying company
     */
    protected function getMembership(int $partyId): ?object
    {
        return $this->memberships->getOf($partyId);
    }
}
