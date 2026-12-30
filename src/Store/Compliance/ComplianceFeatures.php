<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use KenedoObserver;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The legal and tax features a store switches on and off (Settings › Legal and tax, the setup assistant's "Your
 * country and the law"). Each is a switch over a setting of #__cbx_config and its side tables:
 *
 *   legal_checkout   legal_acceptance_required   S1  Checkout with legal texts for consumers
 *   withdrawal       withdrawal_enabled          S1a Withdrawal button - needs legal_checkout
 *   eu_b2b_exemption eu_b2b_exemption            S2  VAT-free sales to businesses in other EU countries, with the VIES
 *                                                    check (EU stores only) - off: every EU business pays VAT
 *   oss              oss_enabled                 S3  EU One-Stop Shop (EU stores only) - oss_mode is kept while off
 *   tax_exemptions   tax_exemptions_enabled      S4  Tax-exempt customers - off: no exemption applies
 *   invoices         commerce_invoices_enabled   S5  Invoices for checkout orders - commerce_invoice_mode is kept
 *   einvoices        einvoices_enabled           S5a E-invoices - needs invoices; einvoice_format is kept
 *   cookie_consent   consent_required            S6  Wait for cookie consent
 *   staff_audit      staff_audit_enabled         S7  Record who opens customer data
 *   ai_chat_consent  ai_ask_consent              S8  Ask before the AI chat (with the AI add-on)
 *   privacy_tools, accessibility, second_tax         built in - listed, no switch
 *
 * Turning a feature off hides its screens and stops what it does; nothing is deleted. A dependent cannot be on
 * while its parent is off - ConfigboxModelConfig::validateData() refuses it on every surface (form, API, CLI).
 *
 * Event: onConfigboxGetComplianceFeatures (&$features) - the feature list (change a title, add a built-in row).
 * It fires once per request, at the first question about a feature.
 *
 * The `offered` callables of the shipped list name the classes from before the namespaces
 * (`ConfigboxComplianceRules::isOwnCheckout`, `ConfigboxOss::isOffered`, `ConfigboxTaxReport::isOffered`), as they
 * did: the list goes out to observers and templates as it was, and a store's own row names a callable the same way.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\ComplianceFeatures`.
 *
 * @see docs/technical/com_configbox_compliance_switches.md
 * @see docs/customization/com_configbox_compliance.md
 */
class ComplianceFeatures
{
    /** @var array<array-key, mixed>|null The list as the observers left it, once it was asked */
    protected ?array $features = null;

    /**
     * @return array<array-key, mixed> feature key => setting ('' for a built-in row), parent ('' or a feature key),
     *               group (a key of getGroups()), title, text (one line: what it does), default (0|1, a new store's
     *               value), euOnly, addon ('' or the licence add-on it needs), offered (null, or a callable
     *               returning whether this platform offers the feature at all - one that is not offered is off, no
     *               switch and no recommendation), key
     */
    #[LegacyName('ConfigboxComplianceRules::getFeatures')]
    public function getAll(): array
    {
        if ($this->features !== null) {
            return $this->features;
        }

        $features = [
            'legal_checkout' => [
                'setting' => 'legal_acceptance_required', 'parent' => '', 'group' => 'consumers', 'default' => 1,
                'offered' => ['ConfigboxComplianceRules', 'isOwnCheckout'],
                'title' => KText::_('COMPLIANCE_FEATURE_LEGAL', 'Checkout with legal texts for consumers'),
                'text' => KText::_('COMPLIANCE_FEATURE_LEGAL_TEXT', 'Terms box, proof of what each customer accepted, the legal PDFs in the order e-mail.'),
            ],
            'withdrawal' => [
                'setting' => 'withdrawal_enabled', 'parent' => 'legal_checkout', 'group' => 'consumers', 'default' => 1,
                'offered' => ['ConfigboxComplianceRules', 'isOwnCheckout'],
                'title' => KText::_('COMPLIANCE_FEATURE_WITHDRAWAL', 'Withdrawal button'),
                'text' => KText::_('COMPLIANCE_FEATURE_WITHDRAWAL_TEXT', 'Consumers withdraw from an order online during the withdrawal period.'),
            ],
            'eu_b2b_exemption' => [
                'setting' => 'eu_b2b_exemption', 'parent' => '', 'group' => 'eu_tax', 'default' => 1, 'euOnly' => true,
                'title' => KText::_('COMPLIANCE_FEATURE_EU_B2B', 'VAT-free sales to businesses in other EU countries'),
                'text' => KText::_('COMPLIANCE_FEATURE_EU_B2B_TEXT', 'Reverse charge when VIES confirms the VAT ID; EC Sales List.'),
            ],
            'oss' => [
                'setting' => 'oss_enabled', 'parent' => '', 'group' => 'eu_tax', 'default' => 0, 'euOnly' => true,
                'offered' => ['ConfigboxOss', 'isOffered'],
                'title' => KText::_('COMPLIANCE_FEATURE_OSS', 'EU One-Stop Shop'),
                'text' => KText::_('COMPLIANCE_FEATURE_OSS_TEXT', 'The customer\'s country\'s VAT for consumers in other EU countries; the OSS return and its exports.'),
            ],
            'tax_exemptions' => [
                'setting' => 'tax_exemptions_enabled', 'parent' => '', 'group' => 'other_tax', 'default' => 0,
                // The same condition as the screen (menu, admintaxexemptions): never a switch whose screen does not open
                'offered' => ['ConfigboxTaxReport', 'isOffered'],
                'title' => KText::_('COMPLIANCE_FEATURE_EXEMPTIONS', 'Tax-exempt customers'),
                'text' => KText::_('COMPLIANCE_FEATURE_EXEMPTIONS_TEXT', 'Customers with a certificate buy without tax.'),
            ],
            'second_tax' => [
                'setting' => '', 'parent' => '', 'group' => 'other_tax', 'default' => 1,
                'title' => KText::_('COMPLIANCE_FEATURE_SECOND_TAX', 'Two taxes on one rate'),
                'text' => KText::_('COMPLIANCE_FEATURE_SECOND_TAX_TEXT', 'GST with PST or QST, shown as two lines. Not a switch: turning it off would change prices.'),
            ],
            'invoices' => [
                'setting' => 'commerce_invoices_enabled', 'parent' => '', 'group' => 'invoices', 'default' => 1,
                'title' => KText::_('COMPLIANCE_FEATURE_INVOICES', 'Invoices for checkout orders'),
                'text' => KText::_('COMPLIANCE_FEATURE_INVOICES_TEXT', 'Made when an order is paid, mailed and in the customer\'s account.'),
            ],
            'einvoices' => [
                'setting' => 'einvoices_enabled', 'parent' => 'invoices', 'group' => 'invoices', 'default' => 0,
                'title' => KText::_('COMPLIANCE_FEATURE_EINVOICES', 'E-invoices'),
                'text' => KText::_('COMPLIANCE_FEATURE_EINVOICES_TEXT', 'ZUGFeRD, XRechnung or Peppol file next to each invoice.'),
            ],
            'cookie_consent' => [
                'setting' => 'consent_required', 'parent' => '', 'group' => 'privacy', 'default' => 1,
                'title' => KText::_('COMPLIANCE_FEATURE_COOKIES', 'Wait for cookie consent'),
                'text' => KText::_('COMPLIANCE_FEATURE_COOKIES_TEXT', 'Analytics, maps and videos load after the visitor\'s yes.'),
            ],
            'staff_audit' => [
                'setting' => 'staff_audit_enabled', 'parent' => '', 'group' => 'privacy', 'default' => 1,
                'title' => KText::_('COMPLIANCE_FEATURE_STAFF_AUDIT', 'Record who opens customer data'),
                'text' => KText::_('COMPLIANCE_FEATURE_STAFF_AUDIT_TEXT', 'The Staff activity list.'),
            ],
            'ai_chat_consent' => [
                'setting' => 'ai_ask_consent', 'parent' => '', 'group' => 'privacy', 'default' => 0, 'addon' => ComplianceLicence::ADDON_AI,
                'title' => KText::_('COMPLIANCE_FEATURE_AI_CONSENT', 'Ask before the AI chat'),
                'text' => KText::_('COMPLIANCE_FEATURE_AI_CONSENT_TEXT', 'An “I agree” click before the first message.'),
            ],
            'privacy_tools' => [
                'setting' => '', 'parent' => '', 'group' => 'privacy', 'default' => 1,
                'title' => KText::_('COMPLIANCE_FEATURE_PRIVACY_TOOLS', 'Data protection tools'),
                'text' => KText::_('COMPLIANCE_FEATURE_PRIVACY_TOOLS_TEXT', 'Answering a customer\'s request to see or delete their data is a duty almost everywhere. They do nothing by themselves.'),
            ],
            'accessibility' => [
                'setting' => '', 'parent' => '', 'group' => 'storefront', 'default' => 1,
                'title' => KText::_('COMPLIANCE_FEATURE_ACCESSIBILITY', 'Accessibility'),
                'text' => KText::_('COMPLIANCE_FEATURE_ACCESSIBILITY_TEXT', 'Skip link, visible focus, error summary. Nothing to turn off.'),
            ],
        ];

        foreach ($features as $key => &$feature) {
            $feature['key'] = $key;
            $feature += ['euOnly' => false, 'addon' => '', 'offered' => null];
        }
        unset($feature);

        $this->features = $this->askObservers($features);

        return $this->features;
    }

    /**
     * @return array<string, string> group key => heading, in the order of the list
     */
    #[LegacyName('ConfigboxComplianceRules::getGroups')]
    public function getGroups(): array
    {
        return [
            'consumers' => KText::_('COMPLIANCE_GROUP_CONSUMERS', 'Selling to consumers'),
            'eu_tax' => KText::_('COMPLIANCE_GROUP_EU_TAX', 'Taxes in the EU'),
            'other_tax' => KText::_('COMPLIANCE_GROUP_OTHER_TAX', 'Other taxes'),
            'invoices' => KText::_('COMPLIANCE_GROUP_INVOICES', 'Invoices'),
            'privacy' => KText::_('COMPLIANCE_GROUP_PRIVACY', 'Data protection'),
            'storefront' => KText::_('COMPLIANCE_GROUP_STOREFRONT', 'Storefront'),
        ];
    }

    /**
     * @return array<array-key, mixed>|null The feature's row of getAll(); null for a key the list does not have
     */
    #[LegacyName('ConfigboxComplianceRules::getFeature')]
    public function get(string $feature): ?array
    {
        $definition = $this->getAll()[$feature] ?? null;

        return \is_array($definition) ? $definition : null;
    }

    /**
     * @return string The setting that switches it ('' for a built-in row or an unknown key)
     */
    #[LegacyName('ConfigboxComplianceRules::getSettingOfFeature')]
    public function getSettingOf(string $feature): string
    {
        $definition = $this->get($feature);

        return $definition ? LooseValues::text($definition['setting'] ?? null) : '';
    }

    /**
     * @return string The feature the setting switches, '' if none
     */
    #[LegacyName('ConfigboxComplianceRules::getFeatureOfSetting')]
    public function getFeatureOfSetting(string $setting): string
    {
        foreach ($this->getAll() as $key => $feature) {
            $own = \is_array($feature) ? ($feature['setting'] ?? null) : null;
            if ($own !== '' && $own === $setting) {
                return (string) $key;
            }
        }

        return '';
    }

    /**
     * @return list<string> The features that need it
     */
    #[LegacyName('ConfigboxComplianceRules::getDependents')]
    public function getDependents(string $feature): array
    {
        $out = [];

        foreach ($this->getAll() as $key => $definition) {
            if (\is_array($definition) && ($definition['parent'] ?? null) === $feature) {
                $out[] = (string) $key;
            }
        }

        return $out;
    }

    /**
     * Forgets the list (a test, or a customization that changed while the request runs): the next question asks
     * the observers again.
     */
    public function forget(): void
    {
        $this->features = null;
    }

    /**
     * The store's last word on the list.
     *
     * @param array<string, array<string, mixed>> $features
     * @return array<array-key, mixed> What the observers left; an empty list when they left no list at all
     */
    protected function askObservers(array $features): array
    {
        KenedoObserver::triggerEvent('onConfigboxGetComplianceFeatures', [&$features]);

        // An observer gets the list by reference and may leave anything
        return LooseValues::map($features);
    }
}
