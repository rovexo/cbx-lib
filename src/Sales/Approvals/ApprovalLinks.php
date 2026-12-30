<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The links of the approvals: the storefront's Approvals page, a link from it to another page (which then
 * offers "Back to approvals", BackToApprovals), and a back-office link as an address.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\ApprovalLinks`.
 */
class ApprovalLinks
{
    /** The parameter a link from the approvals page carries: approvals, or approvals.<kind> for a filtered page */
    public const BACK_PARAMETER = 'cb_back';

    public function __construct(protected ApprovalHost $host)
    {
    }

    /**
     * @return string The storefront page's link, before routing
     */
    #[LegacyName('ConfigboxApprovals::getPageLink')]
    public function getPageLink(): string
    {
        return 'index.php?option=com_configbox&view=approvals';
    }

    /**
     * A link from the approvals page to another page - the page then offers "Back to approvals".
     *
     * @param string $link The page's link before routing
     * @param string $kind The kind the approvals page is narrowed to ('' for all)
     * @return string Before routing
     */
    #[LegacyName('ConfigboxApprovals::linkFromPage')]
    public function getLinkFromPage(string $link, string $kind = ''): string
    {
        return $link . '&' . self::BACK_PARAMETER . '=' . \rawurlencode(($kind !== '') ? 'approvals.' . $kind : 'approvals');
    }

    /**
     * @param string $link A back-office link before routing
     * @return string Its absolute address, from the storefront or the back office alike; '' where the host's
     *                back-office address is not known
     */
    #[LegacyName('ConfigboxApprovals::getBackOfficeUrl')]
    public function getBackOfficeUrl(string $link): string
    {
        return $this->host->getBackOfficeUrl($link);
    }
}
