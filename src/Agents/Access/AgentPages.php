<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use ConfigboxAgentAccessMail;
use ConfigboxOauthHelper;
use Rovexo\CbxCore\Customer\Area\CustomerArea;
use Rovexo\CbxCore\Customer\Partners\PartnerArea;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * Where the AI agents page is, and the address an agent connects to.
 *
 * The page lives in the area the person is in: a sales partner's people find it in the partner area, a
 * customer of Commerce in the customer area, everybody else on a page of its own.
 */
class AgentPages
{
    public function __construct(protected CommerceMode $commerce, protected PartnerArea $partnerArea, protected CustomerArea $customerArea)
    {
    }

    /**
     * @return string The link to the AI agents page for the person of the request, not routed yet
     */
    #[LegacyName('ConfigboxAgentAccess::getPageLink')]
    public function getLink(): string
    {
        if ($this->commerce->isEnabled()) {
            $link = $this->getPartnerAreaLink();

            if ($link !== null) {
                return $link;
            }
        }

        return $this->getCustomerAreaLink() ?? $this->getStandaloneLink();
    }

    /**
     * @return string The link to the page of its own, not routed yet: it works for everybody
     */
    #[LegacyName('ConfigboxAgentAccess::getStandaloneLink')]
    public function getStandaloneLink(): string
    {
        return 'index.php?option=com_configbox&view=agentaccess';
    }

    /**
     * @return string The page's full address on the storefront, for a text that leaves the site (an agent's
     *                refusal, a mail)
     */
    #[LegacyName('ConfigboxAgentAccess::getPageUrl')]
    public function getUrl(): string
    {
        return (string) ConfigboxAgentAccessMail::storefrontUrl($this->getStandaloneLink());
    }

    /**
     * @return string The address an agent connects to
     */
    #[LegacyName('ConfigboxAgentAccess::getMcpUrl')]
    public function getMcpUrl(): string
    {
        return (string) ConfigboxOauthHelper::getResourceUri();
    }

    /**
     * @return string|null The page in the partner area; null for somebody who is not in it
     */
    protected function getPartnerAreaLink(): ?string
    {
        return $this->partnerArea->isCurrentUserIn() ? $this->partnerArea->getLink('agents') : null;
    }

    /**
     * @return string|null The page in the customer area; null for somebody who is not in it
     */
    protected function getCustomerAreaLink(): ?string
    {
        return $this->customerArea->isCurrentUserIn() ? $this->customerArea->getLink('agents') : null;
    }
}
