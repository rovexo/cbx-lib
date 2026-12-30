<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingLinks;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;

/**
 * Where the record behind an approval can be opened by the person of the request - for "Decided lately".
 *
 * A quote on the pricing page for the store's people who may see it; a company's order on the buyer's page;
 * an account, a change or an access request in the back office - only for somebody who decides the store's
 * approvals and may open the back office.
 */
class RecordLinks
{
    public function __construct(
        protected QuotePricingPermissions $pricing,
        protected QuotePricingLinks $pricingLinks,
        protected StoreDeciders $deciders,
        protected ApprovalHost $host,
        protected ApprovalItems $items
    ) {
    }

    /**
     * @param object $record ApprovalRecords::get()
     * @return array{link: string, backOfficeLink: string} Both before routing; '' for none
     */
    #[LegacyName('ConfigboxApprovals::getRecordLinks')]
    public function getFor(string $type, object $record): array
    {
        $links = ['link' => '', 'backOfficeLink' => ''];
        $values = new Row(\get_object_vars($record));

        switch ($type) {
            case ApprovalTypes::PRICE_RELEASE:
            case ApprovalTypes::AGENT_ORDER:
                if ($this->pricing->mayViewQuote($record)) {
                    $links['link'] = $this->pricingLinks->getPageLink($values->int('id'));
                }

                return $links;

            case ApprovalTypes::COMPANY_ORDER:
                // Read through the company's visibility already (ApprovalHistory): the buyer's page shows it
                $links['link'] = 'index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id=' . $values->int('id');

                return $links;
        }

        if (!$this->deciders->mayDecide() || !$this->host->signedInOpensBackOffice()) {
            return $links;
        }

        $companyId = 0;

        if (\in_array($type, [ApprovalTypes::SALES_PARTNER, ApprovalTypes::DIRECT_CUSTOMER, ApprovalTypes::COMPANY_CHANGE], true) && !empty($values->raw('company_id'))) {
            $companyId = $values->int('company_id');
        }

        $links['backOfficeLink'] = $companyId
            ? 'index.php?option=com_configbox&controller=companies&task=edit&id=' . $companyId
            : (new Row(\get_object_vars($this->items->getFor($type, $record))))->string('backOfficeLink');

        return $links;
    }
}
