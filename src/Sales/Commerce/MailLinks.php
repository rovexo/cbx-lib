<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce;

use ConfigboxInvitationHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * The addresses a mail of Commerce names - from wherever the mail is sent.
 *
 * Routing in the back office produces back-office addresses, and routing on the storefront storefront ones. A
 * mail sent from the other side asks the host for the right address and falls back to the plain one.
 */
class MailLinks
{
    /** The back office's list of the requests that wait, before routing */
    public const APPROVALS_LINK = 'index.php?option=com_configbox&controller=companies&show=requests';

    public function __construct(protected Urls $urls)
    {
    }

    /**
     * A storefront page's address, for a mail. It is in the language the mail is written in: a German mail
     * leads to the German page.
     *
     * @param string $link The page's link before routing
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::getStorefrontUrl')]
    public function getStorefrontUrl(string $link): string
    {
        return (string) ConfigboxInvitationHelper::getStorefrontUrl($link, KText::getLanguageTag());
    }

    /**
     * @return string The site's address, without a trailing slash and without the back office's own path
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::siteRoot')]
    public function getSiteRoot(): string
    {
        return (string) preg_replace('#/administrator$#', '', rtrim($this->urls->getUrlBase(), '/'));
    }

    /**
     * A back-office address. A host that knows its back office's address from anywhere says so; elsewhere the mail
     * says where to look instead of linking somewhere wrong.
     *
     * @param string $link The page's link before routing
     * @return string '' when this platform's back-office address is not known here
     */
    public function getBackOfficeUrl(string $link): string
    {
        return $this->urls->getBackOfficeUrl($link);
    }

    /**
     * @return string The address of the back office's list of requests that wait; '' when this platform's
     *                back-office address is not known here
     */
    public function getApprovalsUrl(): string
    {
        return $this->getBackOfficeUrl(self::APPROVALS_LINK);
    }
}
