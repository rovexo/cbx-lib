<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingRecipients;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * The people told about one kind of approval.
 *
 * The accounts of the kind's list (RecipientLists::getEffective(): its own row, else the default row), in the
 * list's order, without the blocked ones and the ones that are not there any more, each address once (the
 * first account with it; capitals do not make another address).
 *
 * Quotes waiting for prices have a setting of their own, "Who prices requested quotes": theirs are the
 * people that setting names (QuotePricingRecipients).
 */
class KindRecipients
{
    public function __construct(
        protected RecipientLists $lists,
        protected BackOfficeAccounts $accounts,
        protected RecipientRecords $records,
        protected StoreDeciders $deciders,
        protected QuotePricingRecipients $quotePricers
    ) {
    }

    /**
     * @return list<object> One RecipientRecords record per e-mail address: email, name, platformUserId,
     *                      canDecide, language, zone
     */
    #[LegacyName('ConfigboxApprovalRecipients::resolve')]
    public function getOf(string $type): array
    {
        if ($type === ApprovalTypes::PRICE_RELEASE) {
            return $this->quotePricers->getPricers(null);
        }

        $recipients = [];

        foreach ($this->lists->getEffective($type)['users'] as $accountId) {
            $recipient = $this->accounts->areSeparate() ? $this->accounts->getRecipient($accountId) : $this->records->ofAccountId($accountId);

            if ($recipient === null) {
                continue;
            }

            if ($this->accounts->areSeparate()) {
                $recipient = (object) (['canDecide' => $this->deciders->mayStaffDecide($accountId, $type)] + \get_object_vars($recipient));
            }

            $key = \strtolower(\trim((new Row(\get_object_vars($recipient)))->string('email')));

            if ($key !== '' && !isset($recipients[$key])) {
                $recipients[$key] = $recipient;
            }
        }

        return \array_values($recipients);
    }

    /**
     * @return list<mixed> The addresses told - for the senders that only need those
     */
    #[LegacyName('ConfigboxApprovalRecipients::getAddresses')]
    public function getAddresses(string $type): array
    {
        $addresses = [];

        foreach ($this->getOf($type) as $recipient) {
            $addresses[] = \get_object_vars($recipient)['email'] ?? null;
        }

        return $addresses;
    }

    /**
     * @return list<object> getOf() records of the people who can decide
     */
    #[LegacyName('ConfigboxApprovalRecipients::getDeciders')]
    public function getDeciders(string $type): array
    {
        return \array_values(\array_filter($this->getOf($type), static function (object $recipient): bool {
            return !empty(\get_object_vars($recipient)['canDecide']);
        }));
    }
}
