<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccountPicker;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * Who can be named for requests: any account of the website, or - where the back office has users of its own (Magento) -
 * one of those whose role opens CBX.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\Recipients\NameableAccounts`.
 */
class NameableAccounts
{
    public function __construct(protected BackOfficeAccounts $accounts, protected BackOfficeAccountPicker $picker)
    {
    }

    /**
     * Somebody named before may stay, also when their role has changed since.
     *
     * @param array<array-key, int|string> $before
     * @param array<array-key, int|string> $after
     * @throws ValidationException
     */
    public function assertNameable(array $before, array $after): void
    {
        if (!$this->accounts->areSeparate()) {
            return;
        }

        foreach (\array_diff($after, $before) as $userId) {
            if (!$this->accounts->canOpenBackOffice($userId)) {
                throw new ValidationException($this->picker->getOfferedNote());
            }
        }
    }
}
