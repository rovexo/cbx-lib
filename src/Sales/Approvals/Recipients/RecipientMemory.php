<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Makes the recipient services forget what they read in this request: the lists and the host's accounts.
 *
 * For a caller that changed an account or the setting another way than through RecipientListChanges (a
 * test, an import). What was found out about who may decide is StoreDeciders' to forget.
 */
class RecipientMemory
{
    public function __construct(protected RecipientAccounts $accounts, protected RecipientLists $lists)
    {
    }

    #[LegacyName('ConfigboxApprovalRecipients::flushCache')]
    public function forget(): void
    {
        $this->accounts->forget();
        $this->lists->forget();
    }
}
