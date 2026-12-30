<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use CbSettings;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What the store decided about the VAT ID check (Settings): how long an answer is used again, and what happens when
 * a VAT ID cannot be verified.
 *
 * The newest check of an ID is used again while it is young enough - a valid one for `vat_id_check_days` (default
 * 30), an invalid one for a day, no answer for 15 minutes; older, the ID is asked again.
 */
class VatIdCheckPolicy
{
    /** What the store does when a VAT ID cannot be verified (vat_id_unverified_policy). */
    public const CHARGE = 'charge';
    public const ACCEPT = 'accept';

    public const DEFAULT_DAYS = 30;

    /** How long an answer other than valid is used again, in seconds. */
    public const INVALID_KEEP_SECONDS = 86400;
    public const UNAVAILABLE_KEEP_SECONDS = 900;

    /**
     * @return int How many days a valid answer is used again (Settings: vat_id_check_days)
     */
    #[LegacyName('ConfigboxVatIdValidation::getCacheDays')]
    public function getCacheDays(): int
    {
        $setting = CbSettings::getInstance()->get('vat_id_check_days');
        $days = is_scalar($setting) ? (int) $setting : 0;

        return ($days > 0) ? min($days, 365) : self::DEFAULT_DAYS;
    }

    /**
     * @param string $status One of VatIdCheckResult's statuses
     * @return int For how many seconds a stored answer of this status is used again
     */
    public function getKeepSeconds(string $status): int
    {
        return match ($status) {
            VatIdCheckResult::VALID => $this->getCacheDays() * 86400,
            VatIdCheckResult::UNAVAILABLE => self::UNAVAILABLE_KEEP_SECONDS,
            default => self::INVALID_KEEP_SECONDS,
        };
    }

    /**
     * @return string charge | accept - what happens when a VAT ID cannot be verified (Settings:
     *                vat_id_unverified_policy)
     */
    #[LegacyName('ConfigboxVatIdValidation::getUnverifiedPolicy')]
    public function getUnverifiedPolicy(): string
    {
        return (CbSettings::getInstance()->get('vat_id_unverified_policy') === self::ACCEPT) ? self::ACCEPT : self::CHARGE;
    }

    /**
     * @return array<string, string> The policies with their labels, for the setting
     */
    #[LegacyName('ConfigboxVatIdValidation::getPolicyChoices')]
    public function getChoices(): array
    {
        return [
            self::CHARGE => KText::_('VAT_ID_POLICY_CHARGE', 'Charge VAT and mark the order (recommended)'),
            self::ACCEPT => KText::_('VAT_ID_POLICY_ACCEPT', 'Leave VAT out and mark the order'),
        ];
    }
}
