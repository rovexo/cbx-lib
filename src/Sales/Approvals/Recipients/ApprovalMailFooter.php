<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use ConfigboxAgentAccessMail;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Approvals\ApprovalLinks;
use Throwable;

/**
 * The line every approval e-mail ends with: where to decide, and that somebody may have been quicker - or,
 * for a person who is only told, that others decide.
 */
class ApprovalMailFooter
{
    public function __construct(protected ApprovalLinks $links)
    {
    }

    /**
     * @param object $recipient A RecipientRecords record; canDecide says which line it gets
     */
    #[LegacyName('ConfigboxApprovalRecipients::getMailFooter')]
    public function getFor(object $recipient): string
    {
        if (empty(\get_object_vars($recipient)['canDecide'])) {
            return KText::_('APPROVALS_MAIL_INFO_ONLY', 'You are told for your information. Approving and declining is done by the people your store named for it.');
        }

        // Somebody of a back office with users of its own has no account on the website; the mail links to the back office
        $url = empty(\get_object_vars($recipient)['backOffice']) ? $this->getPageUrl() : '';

        return ($url !== '' ? KText::_('APPROVALS_MAIL_PAGE', 'All approvals waiting for you, also on the website:') . "\n" . $url . "\n" : '')
            . KText::_('APPROVALS_MAIL_FIRST_WINS', 'Others were told as well. Whoever decides first decides - the page shows who already did.');
    }

    /**
     * @return string The storefront page's absolute address, '' when it has none
     */
    #[LegacyName('ConfigboxApprovalRecipients::getPageUrl')]
    public function getPageUrl(): string
    {
        try {
            return $this->getStorefrontUrl($this->links->getPageLink());
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * @param string $link A storefront link before routing
     * @return string Its absolute address, as the approval mails write addresses
     */
    protected function getStorefrontUrl(string $link): string
    {
        $url = ConfigboxAgentAccessMail::storefrontUrl($link);

        return \is_scalar($url) ? (string) $url : '';
    }
}
