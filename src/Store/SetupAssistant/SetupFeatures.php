<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;
use Rovexo\CbxCore\Agents\Access\StoreAgentSettings;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountOffer;
use Rovexo\CbxCore\Customer\Partners\PartnerProgram;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Checkout\HostCheckout;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;
use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * What a store can say it will use, in the owner's words: the features the setup assistant asks about first. The
 * steps that follow are the ones those features need (StoreSteps).
 *
 * A store adds or renames a feature by replacing this class with `CbxCustom\Store\SetupAssistant\SetupFeatures`.
 */
class SetupFeatures
{
    public const SHOP = 'shop';
    public const QUOTES = 'quotes';
    public const PARTNERS = 'partners';
    public const COMPANIES = 'companies';
    public const ASSISTANT = 'assistant';
    public const AGENTS = 'agents';
    public const PROCUREMENT = 'procurement';
    public const BOM = 'bom';

    /** The add-on a feature belongs to; a feature not listed is base */
    public const ADDONS = [
        self::PARTNERS    => 'portal',
        self::ASSISTANT   => 'ai',
        self::AGENTS      => 'ai',
        self::PROCUREMENT => 'ai',
        self::BOM         => 'bom',
    ];

    /** A step every store goes through, whatever it chose */
    public const EVERY_STORE = '*';

    /** The features that work through Commerce (quotes, company and partner accounts, agents' quotes) */
    public const COMMERCE_FEATURES = [self::QUOTES, self::PARTNERS, self::COMPANIES, self::AGENTS];

    public function __construct(
        protected HostCheckout $hostCheckout,
        protected CommerceMode $commerceMode,
        protected PartnerProgram $partnerProgram,
        protected CompanyAccountOffer $companyAccounts,
        protected StoreAgentSettings $agentSettings,
        protected ChatAssistantSettings $chatAssistant,
        protected Addons $addons
    ) {
    }

    /**
     * @return array<string, array{title: mixed, text: mixed}> feature key => title, text (what it is, in the
     *                                                         owner's words)
     */
    #[LegacyName('ConfigboxSetupAssistant::getFeatures')]
    public function getAll(): array
    {
        $features = [
            self::SHOP => [
                'title' => KText::_('SETUP_ASSISTANT_FEATURE_SHOP', 'Online shop'),
                'text'  => KText::_('SETUP_ASSISTANT_FEATURE_SHOP_TEXT', 'Customers configure, put products in the cart and pay at checkout.'),
            ],
            self::QUOTES => [
                'title' => KText::_('SETUP_ASSISTANT_FEATURE_QUOTES', 'Quotes for business customers'),
                'text'  => KText::_('SETUP_ASSISTANT_FEATURE_QUOTES_TEXT', 'Customers ask for a quote, you send it, they accept it online.'),
            ],
            self::PARTNERS => [
                'title' => KText::_('SETUP_ASSISTANT_FEATURE_PARTNERS', 'Sales partners'),
                'text'  => KText::_('SETUP_ASSISTANT_FEATURE_PARTNERS_TEXT', 'Dealers and resellers raise quotes and orders for customers of their own.'),
            ],
            self::COMPANIES => [
                'title' => KText::_('SETUP_ASSISTANT_FEATURE_COMPANIES', 'Company accounts'),
                'text'  => KText::_('SETUP_ASSISTANT_FEATURE_COMPANIES_TEXT', 'Customers buy as a company, with colleagues, their own prices and order approvals.'),
            ],
            self::ASSISTANT => [
                'title' => KText::_('SETUP_ASSISTANT_FEATURE_ASSISTANT', 'AI assistant on your website'),
                'text'  => KText::_('SETUP_ASSISTANT_FEATURE_ASSISTANT_TEXT', 'A chat that helps visitors find and configure the right product.'),
            ],
            self::AGENTS => [
                'title' => KText::_('SETUP_ASSISTANT_FEATURE_AGENTS', 'Customers’ AI agents'),
                'text'  => KText::_('SETUP_ASSISTANT_FEATURE_AGENTS_TEXT', 'Your customers’ own AI assistants configure, ask for quotes and order for them.'),
            ],
            self::PROCUREMENT => [
                'title' => KText::_('SETUP_ASSISTANT_FEATURE_PROCUREMENT', 'Purchasing systems'),
                'text'  => KText::_('SETUP_ASSISTANT_FEATURE_PROCUREMENT_TEXT', 'Buyers shop from SAP Ariba, Coupa or a similar system and send purchase orders (PunchOut).'),
            ],
            self::BOM => [
                'title' => KText::_('SETUP_ASSISTANT_FEATURE_BOM', 'Bill of materials for production'),
                'text'  => KText::_('SETUP_ASSISTANT_FEATURE_BOM_TEXT', 'Every order gets its parts list and production sheet, handed on to your ERP.'),
            ],
        ];

        // Where the host has the cart and the checkout (Magento) there is nothing of ours to set up for it.
        if ($this->hostCheckout->isRunByHost()) {
            unset($features[self::SHOP]);
        }

        return $features;
    }

    /**
     * What the store uses today, read from its switches: the assistant's suggestion before the owner has chosen.
     *
     * @return list<string>
     */
    #[LegacyName('ConfigboxSetupAssistant::getFeaturesInUse')]
    public function getInUse(): array
    {
        $features = [];
        $commerce = $this->commerceMode->isEnabled();

        if ($commerce) {
            $features[] = self::QUOTES;
            if ($this->partnerProgram->isEnabled()) {
                $features[] = self::PARTNERS;
            }
            if ($this->companyAccounts->isEnabled()) {
                $features[] = self::COMPANIES;
            }
        }

        if ($this->chatAssistant->isOnAnywhere()) {
            $features[] = self::ASSISTANT;
        }

        // Agents work through Commerce. Their switch is on by default, so on a fresh install (Commerce off)
        // the feature was suggested to every new store - although nothing of it works yet.
        if ($this->agentSettings->isSwitchedOn() && $this->commerceMode->isEnabled()) {
            $features[] = self::AGENTS;
        }

        return $features;
    }

    /**
     * @return string The feature's add-on whose licence is missing, or ''
     */
    #[LegacyName('ConfigboxSetupAssistant::getUnlicensedAddon')]
    public function getUnlicensedAddon(string $feature): string
    {
        $addon = self::ADDONS[$feature] ?? '';

        return ($addon !== '' && !$this->addons->has($addon)) ? $addon : '';
    }
}
