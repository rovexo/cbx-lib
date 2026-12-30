<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Parties;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostUsers;

/**
 * The party of the person who is signed in on the host in this request.
 *
 * Everything about "who is signed in" is the host's answer (HostUsers), so this is the same on Joomla,
 * WordPress and Magento.
 */
class RequestParty
{
    public function __construct(
        protected HostUsers $hostUsers,
        protected Parties $parties,
        protected PartyRecords $records
    ) {
    }

    /**
     * For a page that only shows something: nothing is created. Every service that takes a party id answers
     * "nothing" for none.
     *
     * @return int|null Null when nobody is signed in, and for somebody who has no party yet
     */
    #[LegacyName('ConfigboxCommerce2Party::getCurrentPartyId')]
    public function getId(): ?int
    {
        if (!$this->hostUsers->isLoggedIn()) {
            return null;
        }

        return $this->parties->getIdOfAccount($this->hostUsers->getUserId());
    }

    /**
     * For a task that stores something for the person, and for the checkout: somebody without a party gets one
     * (a person, with the name the host shows; e-mail address and phone stay empty until an address is filled).
     * Not for a page that only reads.
     *
     * @throws \Exception When nobody is signed in: the caller asks the host first
     */
    #[LegacyName('ConfigboxCommerce2Party::resolveOrCreateCurrentParty')]
    public function getOrCreateId(): int
    {
        if (!$this->hostUsers->isLoggedIn()) {
            throw new \Exception('ConfigboxCommerce2Party: no CMS user is logged in.');
        }

        $accountId = $this->hostUsers->getUserId();
        $partyId = $this->parties->getIdOfAccount($accountId);

        if ($partyId) {
            return $partyId;
        }

        $fullName = trim($this->hostUsers->getUserFullName());

        // Without a name the model says "unnamed"
        return $this->records->createPerson((string) $accountId, ['display_name' => ($fullName !== '') ? $fullName : null]);
    }
}
