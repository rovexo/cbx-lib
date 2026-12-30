<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Website;

use ConfigboxAgentAccessMail;
use ConfigboxMailHelper;
use Rovexo\CbxCore\Framework\Platform\BackOfficeSignIn;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Approvals\ApprovalLinks;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Whether the staff may decide on the website, and the addresses that lead them there.
 *
 * Only where the back office has users of its own: elsewhere the staff have accounts of the website and use the page
 * Approvals as everybody else does.
 *
 * A store replaces this class with `CbxCustom\Access\Website\StaffPage`.
 */
class StaffPage
{
    /** Commerce setting: 1 (also when nothing is stored) or 0 */
    public const SETTING = 'staff_website_signin';

    /** The parameter of an address that is meant for the staff */
    public const PARAMETER = 'staff';

    public function __construct(
        protected CommerceSettings $settings,
        protected ApprovalLinks $links,
        protected ?BackOfficeSignIn $host = null
    ) {
    }

    /**
     * @return bool Whether this platform can have it
     */
    public function isOffered(): bool
    {
        return $this->host !== null;
    }

    public function isOn(): bool
    {
        return $this->isOffered() && $this->settings->get(self::SETTING, '1') !== '0';
    }

    public function switch(bool $isOn): void
    {
        $this->settings->set(self::SETTING, $isOn ? '1' : '0');
    }

    /**
     * @param string $link A page's link before routing
     * @return string The same page for the staff, before routing
     */
    public function getLinkFor(string $link): string
    {
        return $link . '&' . self::PARAMETER . '=1';
    }

    /**
     * @return string The absolute address of the page Approvals for the staff
     */
    public function getUrl(): string
    {
        return $this->getAbsoluteUrl($this->getLinkFor($this->links->getPageLink()));
    }

    /**
     * Where a mail sends somebody who decides: the website, or as before the back office.
     *
     * @param object $recipient Who gets the mail; backOffice says it is a user of the back office
     * @param string $backOfficeUrl The address in the back office
     * @param string $link The page on the website before routing; '' for the page Approvals
     */
    public function getMailUrl(object $recipient, string $backOfficeUrl, string $link = ''): string
    {
        if (empty(\get_object_vars($recipient)['backOffice']) || !$this->isOn()) {
            return $backOfficeUrl;
        }

        $url = ($link === '') ? $this->getUrl() : $this->getAbsoluteUrl($this->getLinkFor($link));

        return ($url !== '') ? $url : $backOfficeUrl;
    }

    /**
     * @return string What a mail calls the link to getMailUrl()
     */
    public function getMailLinkText(object $recipient): string
    {
        return ($this->getMailUrl($recipient, '') !== '')
            ? KText::_('MAIL_LINK_OPEN_APPROVALS', 'Open the page Approvals')
            : (string) ConfigboxMailHelper::getBackOfficeLinkText();
    }

    protected function getAbsoluteUrl(string $link): string
    {
        $url = ConfigboxAgentAccessMail::storefrontUrl($link);

        return \is_scalar($url) ? (string) $url : '';
    }
}
