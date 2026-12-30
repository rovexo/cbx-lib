<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxAgentCommerce;
use ConfigboxAgentCommerceAcp;
use ConfigboxAgentCommerceUcp;
use ConfigboxAgentPaymentHandlers;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function defined;
use function rtrim;

defined('CB_VALID_ENTRY') or die();

/**
 * The Settings screen's panel for the agent commerce protocols: which protocols are on, and the
 * addresses an AI agent platform needs - discovery documents, checkout endpoints, the product feed,
 * the store's signing key and how a platform gets a token. A layout row; nothing to store.
 *
 * @see ConfigboxAgentCommerce
 */
#[LegacyName('KenedoPropertyAgentcommercesetup')]
class AgentcommercesetupProperty extends KenedoProperty
{
    use HoldsNoValue;

    /**
     * @return bool
     */
    public function usesWrapper()
    {
        return true;
    }

    /**
     * The rows of the panel.
     *
     * @return list<array{group: string, label: string, url: string, on: bool}>
     */
    public function getRows()
    {
        $base = rtrim(KenedoPlatform::p()->getUrlBase(), '/');
        $acp = ConfigboxAgentCommerce::isEnabled(ConfigboxAgentCommerce::PROTOCOL_ACP);
        $ucp = ConfigboxAgentCommerce::isEnabled(ConfigboxAgentCommerce::PROTOCOL_UCP);

        return [
            ['group' => 'ACP', 'label' => KText::_('AGENTCOM_SETUP_ACP_DISCOVERY', 'Discovery document'), 'url' => $base.'/.well-known/acp.json', 'on' => $acp],
            ['group' => 'ACP', 'label' => KText::_('AGENTCOM_SETUP_ACP_BASE', 'Checkout API base URL'), 'url' => ConfigboxAgentCommerceAcp::baseUrl(), 'on' => $acp],
            ['group' => 'ACP', 'label' => KText::_('AGENTCOM_SETUP_FEED', 'Product feed (JSON Lines)'), 'url' => ConfigboxAgentCommerceAcp::baseUrl().'/feed.jsonl', 'on' => $acp],
            ['group' => 'UCP', 'label' => KText::_('AGENTCOM_SETUP_UCP_PROFILE', 'Business profile'), 'url' => ConfigboxAgentCommerceUcp::profileUrl(), 'on' => $ucp],
            ['group' => 'UCP', 'label' => KText::_('AGENTCOM_SETUP_UCP_BASE', 'Shopping service endpoint'), 'url' => ConfigboxAgentCommerceUcp::baseUrl(), 'on' => $ucp],
            ['group' => 'OAuth', 'label' => KText::_('AGENTCOM_SETUP_OAUTH', 'Account linking (OAuth authorization server)'), 'url' => $base.'/.well-known/oauth-authorization-server', 'on' => ($acp || $ucp)],
        ];
    }

    /**
     * The payment handlers the discovery documents announce, per protocol - the same derivation they use
     * (ConfigboxAgentPaymentHandlers), plus invoice, which needs no provider.
     *
     * @return list<array{group: string, method: string, handler: string, provider: string, id: string}>
     */
    public function getPaymentRows()
    {
        ConfigboxAgentPaymentHandlers::reset();
        $rows = [];
        $invoice = KText::_('AGENTPAY_SETUP_INVOICE', 'Invoice with purchase order number');
        $noProvider = KText::_('AGENTPAY_SETUP_NO_PROVIDER', 'No provider needed');

        foreach ([ConfigboxAgentCommerce::PROTOCOL_ACP => 'ACP', ConfigboxAgentCommerce::PROTOCOL_UCP => 'UCP'] as $protocol => $group) {
            if (ConfigboxAgentCommerce::getInvoiceAudience() !== ConfigboxAgentCommerce::INVOICE_NOBODY) {
                $handler = ($protocol === ConfigboxAgentCommerce::PROTOCOL_ACP) ? ConfigboxAgentCommerceAcp::reverseDomain().'.invoice' : ConfigboxAgentCommerceUcp::invoiceHandlerName();
                $rows[] = ['group' => $group, 'method' => $invoice, 'handler' => $handler, 'provider' => $noProvider, 'id' => 'invoice'];
            }
            foreach (ConfigboxAgentPaymentHandlers::getOffered($protocol) as $entry) {
                $rows[] = ['group' => $group, 'method' => ConfigboxAgentPaymentHandlers::getTypeLabel($entry['type']), 'handler' => $entry['name'], 'provider' => $entry['title'], 'id' => $entry['id']];
            }
        }

        return $rows;
    }
}
