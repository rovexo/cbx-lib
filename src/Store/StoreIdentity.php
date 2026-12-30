<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * Who the store is towards its customers: the name it sells under, and where its own copies of what it sends go.
 * Both are read from the store's record (Store information), with the fallback the forms promise.
 */
class StoreIdentity
{
    public function __construct(protected StoreRecords $records)
    {
    }

    /**
     * The name the store sells under on invoices, order e-mails, documents and e-invoices: the company's legal name
     * (Store information, Company name), else the shop name.
     *
     * @param object|null $store The record (default: this store's)
     * @return string '' for a store without a record
     */
    #[LegacyName('ConfigboxStoreHelper::getLegalName')]
    public function getLegalName(?object $store = null): string
    {
        $row = $this->row($store);

        if ($row === null) {
            return '';
        }

        $company = \trim($row->string('shopcompanyname'));

        return ($company !== '') ? $company : \trim($row->string('shopname'));
    }

    /**
     * Where the store's own copies of new orders, quote requests and withdrawals go: Store information's "Send the
     * copies to", else its sales e-mail address.
     *
     * @param object|null $store The record (default: this store's)
     * @return string '' when the store has neither
     */
    #[LegacyName('ConfigboxStoreHelper::getCopiesEmail')]
    public function getCopiesEmail(?object $store = null): string
    {
        $row = $this->row($store);

        if ($row === null) {
            return '';
        }

        $copies = \trim($row->string('shopemailcopies'));

        return ($copies !== '') ? $copies : \trim($row->string('shopemailsales'));
    }

    protected function row(?object $store): ?Row
    {
        $store ??= $this->records->get();

        return ($store !== null) ? new Row(\get_object_vars($store)) : null;
    }
}
