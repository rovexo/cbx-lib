<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce;

use Rovexo\CbxCore\Customer\Area\CustomerArea;
use Rovexo\CbxCore\Customer\Partners\PartnerArea;
use Rovexo\CbxCore\Customer\Partners\PartnerProgram;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The link of a quote or an order, before routing.
 *
 * Somebody who works for an approved sales partner finds their documents inside the partner area
 * (.../partner-area/quotes/12), somebody who buys for themselves inside the customer area; everybody else gets
 * the plain address of the storefront's quote and order pages. The customer area's addresses know what is
 * shown and downloaded; the forms keep their plain targets.
 */
class DocumentLinks
{
    /** What can be done with a quote or an order by its address: act => the task that does it */
    public const ACTS = [
        'quote' => ['' => 'showQuote', 'pdf' => 'downloadPdf', 'customer-pdf' => 'downloadPdf', 'accept' => 'acceptQuote', 'prices' => 'setCustomerPrices', 'approval' => 'decideApproval', 'details' => 'saveQuoteDetails', 'amend' => 'amendQuote', 'copy' => 'copyQuote', 'deal' => 'setDeal', 'customer' => 'setQuoteCustomer'],
        'order' => ['' => 'showOrder', 'pdf' => 'downloadPdf', 'invoice' => 'downloadInvoice', 'einvoice' => 'downloadInvoiceXml', 'credit-note' => 'downloadCreditNote'],
    ];

    /**
     * The acts that show or download a document - the ones a customer's own area routes too (the rest change a
     * quote and keep their plain form targets). The invoice, its e-invoice and a refund's credit note (with
     * refund_id) belong to the invoices and the refunds.
     */
    public const READ_ACTS = ['', 'pdf', 'invoice', 'einvoice', 'credit-note'];

    public function __construct(
        protected PartnerArea $partnerArea,
        protected PartnerProgram $program,
        protected Partners $partners,
        protected CommerceMode $mode,
        protected CustomerArea $customerArea
    ) {
    }

    /**
     * The link of a quote or an order for the person who is signed in.
     *
     * @param string $type quote | order (anything else is a quote)
     * @param string $act '' to show it, or a key of ACTS (pdf, customer-pdf, accept, prices, approval, details ...);
     *                    anything else shows it
     * @param array<array-key, mixed> $params Further query parameters (placed=1)
     */
    #[LegacyName('ConfigboxCommerce2Partner::getDocumentLink')]
    public function get(string $type, int $id, string $act = '', array $params = []): string
    {
        $type = ($type === 'order') ? 'order' : 'quote';
        $act = isset(self::ACTS[$type][$act]) ? $act : '';

        if ($this->partnerArea->isCurrentUserIn()) {
            return $this->partnerArea->getLink($type . 's', $this->getAreaParameters($type, $id, $act) + $params);
        }

        // Somebody who buys for themselves finds the same pages inside the customer area
        if (\in_array($act, self::READ_ACTS, true) && $this->isCurrentUserInCustomerArea()) {
            return $this->getCustomerAreaLink($type . 's', $this->getAreaParameters($type, $id, $act) + $params);
        }

        $link = $this->getPlainLink($type, $id, $act);

        foreach ($params as $key => $value) {
            $link .= '&' . \rawurlencode((string) $key) . '=' . \rawurlencode(\is_scalar($value) ? (string) $value : '');
        }

        return $link;
    }

    /**
     * The link of a quote or an order for ONE person - whoever is signed in right now.
     *
     * get() answers for the signed-in person. A link that leaves the process - in a tool answer an AI assistant
     * hands to its person, in a feed - is built while nobody is signed in. This gives the address the person
     * finds the document under when they open it: inside the partner area for somebody who works for an
     * approved sales partner, inside the customer area for everybody else.
     *
     * @param string $type quote | order
     * @param string $act '' to show it, or pdf, customer-pdf (see ACTS)
     * @param int $partyId The person the link is for; 0 for nobody: the plain link
     */
    #[LegacyName('ConfigboxCommerce2Partner::getDocumentLinkForParty')]
    public function getForParty(string $type, int $id, string $act, int $partyId): string
    {
        $type = ($type === 'order') ? 'order' : 'quote';
        $act = isset(self::ACTS[$type][$act]) ? $act : '';

        if ($partyId !== 0 && $this->program->isEnabled() && $this->partners->getApprovedOfParty($partyId) !== null) {
            return $this->partnerArea->getLink($type . 's', $this->getAreaParameters($type, $id, $act));
        }

        if ($partyId !== 0 && \in_array($act, self::READ_ACTS, true) && $this->mode->isEnabled()) {
            return $this->getCustomerAreaLink($type . 's', $this->getAreaParameters($type, $id, $act));
        }

        return $this->getPlainLink($type, $id, $act);
    }

    /**
     * @return array<string, int|string> The parameters an area's link names a document with
     */
    protected function getAreaParameters(string $type, int $id, string $act): array
    {
        $parameters = [$type . '_id' => $id];

        if ($act !== '') {
            $parameters['act'] = $act;
        }

        return $parameters;
    }

    /**
     * @param 'order'|'quote' $type
     * @return string The address of the storefront's quote or order page, with the task that does the act
     */
    protected function getPlainLink(string $type, int $id, string $act): string
    {
        return 'index.php?option=com_configbox&controller=' . (($type === 'order') ? 'commerce2order' : 'commerce2quotes')
            . '&task=' . (self::ACTS[$type][$act] ?? self::ACTS[$type]['']) . '&' . $type . '_id=' . $id
            . (($act === 'customer-pdf') ? '&copy=customer' : '');
    }

    /**
     * Whether the signed-in person's quote and order pages live inside the customer area.
     */
    protected function isCurrentUserInCustomerArea(): bool
    {
        return $this->customerArea->isCurrentUserIn();
    }

    /**
     * @param array<array-key, mixed> $params
     * @return string The link of a page of the customer area, before routing
     */
    protected function getCustomerAreaLink(string $tab, array $params): string
    {
        return $this->customerArea->getLink($tab, $params);
    }
}
