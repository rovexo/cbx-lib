<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance\AgentGate;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Compliance\ComplianceFeatures;

/**
 * The legal and tax switches as an AI's settings change meets them: which settings switch which feature, the
 * values that mean "off", the switch's label and which feature goes off with another.
 *
 * Some features have a switch column of their own AND an older mode column (OSS, invoices, e-invoices): either at
 * its off value turns the feature off, so both are watched. Where the feature list (ComplianceFeatures) names
 * another setting for one of the ten features, that one is watched on top.
 *
 * The labels are English on purpose: they are part of what the model is told, not of a page.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\AgentGate\AgentSwitchSettings`.
 */
class AgentSwitchSettings
{
    public function __construct(protected ComplianceFeatures $features)
    {
    }

    /**
     * @return array<string, array{feature: string, off: list<string>}> setting => the feature it switches and the
     *               values meaning "off"
     */
    public function getAll(): array
    {
        $map = [
            'legal_acceptance_required' => ['feature' => 'legal_checkout', 'off' => ['0', '']],
            'withdrawal_enabled' => ['feature' => 'withdrawal', 'off' => ['0', '']],
            'eu_b2b_exemption' => ['feature' => 'eu_b2b_exemption', 'off' => ['0', '']],
            'oss_enabled' => ['feature' => 'oss', 'off' => ['0', '']],
            'oss_mode' => ['feature' => 'oss', 'off' => ['off', '']],
            'tax_exemptions_enabled' => ['feature' => 'tax_exemptions', 'off' => ['0', '']],
            'commerce_invoices_enabled' => ['feature' => 'invoices', 'off' => ['0', '']],
            'commerce_invoice_mode' => ['feature' => 'invoices', 'off' => ['off', '']],
            'einvoices_enabled' => ['feature' => 'einvoices', 'off' => ['0', '']],
            'einvoice_format' => ['feature' => 'einvoices', 'off' => ['', 'none']],
            'consent_required' => ['feature' => 'cookie_consent', 'off' => ['0', '']],
            'staff_audit_enabled' => ['feature' => 'staff_audit', 'off' => ['0', '']],
            'ai_ask_consent' => ['feature' => 'ai_chat_consent', 'off' => ['0', '']],
        ];

        foreach ($this->getFeatureLabels() as $feature => $label) {
            $setting = $this->features->getSettingOf($feature);
            if ($setting !== '' && !isset($map[$setting])) {
                $map[$setting] = ['feature' => $feature, 'off' => ['0', '']];
            }
        }

        return $map;
    }

    /**
     * The features, with the switch's label on Settings › Legal and tax - what the refusal names.
     *
     * @return array<string, string>
     */
    #[LegacyName('ConfigboxComplianceGate::getFeatureLabels')]
    public function getFeatureLabels(): array
    {
        return [
            'legal_checkout' => 'Checkout with legal texts for consumers',
            'withdrawal' => 'Withdrawal button',
            'eu_b2b_exemption' => 'VAT-free sales to businesses in other EU countries',
            'oss' => 'EU One-Stop Shop',
            'tax_exemptions' => 'Tax-exempt customers',
            'invoices' => 'Invoices for checkout orders',
            'einvoices' => 'E-invoices',
            'cookie_consent' => 'Wait for cookie consent',
            'staff_audit' => 'Record who opens customer data',
            'ai_chat_consent' => 'Ask before the AI chat',
        ];
    }

    /**
     * Features that cannot be on while their parent is off - turning the parent off takes them along.
     *
     * @return array<string, string> child => parent
     */
    #[LegacyName('ConfigboxComplianceGate::getDependents')]
    public function getDependents(): array
    {
        return [
            'withdrawal' => 'legal_checkout',
            'einvoices' => 'invoices',
        ];
    }

    /**
     * @return string The feature a setting switches, or '' when it is no switch
     */
    #[LegacyName('ConfigboxComplianceGate::getFeatureOfSetting')]
    public function getFeatureOfSetting(string $setting): string
    {
        return $this->getAll()[$setting]['feature'] ?? '';
    }

    /**
     * @param list<string> $offValues
     * @return bool Whether a value turns the feature off. A setting this install does not have yet (null) cannot
     *              be off: it is treated as the feature being on.
     */
    public function isOffValue(mixed $value, array $offValues): bool
    {
        if ($value === null) {
            return false;
        }

        if (\is_bool($value)) {
            $value = $value ? '1' : '0';
        }

        return \is_scalar($value) && \in_array(\strtolower(\trim((string) $value)), $offValues, true);
    }
}
