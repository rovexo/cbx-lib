<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What the country rules can say about a feature, and how the back office words it.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\ComplianceLevels`.
 */
class ComplianceLevels
{
    public const REQUIRED = 'required';
    public const RECOMMENDED = 'recommended';
    public const CHOICE = 'choice';
    public const NOT_NEEDED = 'not_needed';
    public const NOT_FOR_COUNTRY = 'not_for_country';
    public const BUILTIN = 'builtin';

    /**
     * @return string The badge's text; "Your choice" for a level that is none of the six
     */
    #[LegacyName('ConfigboxComplianceRules::getLevelLabel')]
    public function getLabel(string $level): string
    {
        return match ($level) {
            self::REQUIRED => KText::_('COMPLIANCE_LEVEL_REQUIRED', 'Required by law'),
            self::RECOMMENDED => KText::_('COMPLIANCE_LEVEL_RECOMMENDED', 'Recommended'),
            self::NOT_NEEDED => KText::_('COMPLIANCE_LEVEL_NOT_NEEDED', 'Not needed'),
            self::NOT_FOR_COUNTRY => KText::_('COMPLIANCE_LEVEL_NOT_FOR_COUNTRY', 'Not for your country'),
            self::BUILTIN => KText::_('COMPLIANCE_LEVEL_BUILTIN', 'Built in'),
            default => KText::_('COMPLIANCE_LEVEL_CHOICE', 'Your choice'),
        };
    }

    /**
     * @return array<string, string> level => heading of the result list, in the list's order
     */
    #[LegacyName('ConfigboxComplianceRules::getLevelHeadings')]
    public function getHeadings(): array
    {
        return [
            self::REQUIRED => KText::_('COMPLIANCE_HEADING_REQUIRED', 'Required by law for your store'),
            self::RECOMMENDED => KText::_('COMPLIANCE_HEADING_RECOMMENDED', 'Recommended'),
            self::CHOICE => KText::_('COMPLIANCE_HEADING_CHOICE', 'Your choice – can stay off'),
            self::NOT_NEEDED => KText::_('COMPLIANCE_HEADING_NOT_NEEDED', 'Not needed'),
            self::BUILTIN => KText::_('COMPLIANCE_HEADING_BUILTIN', 'Built in – always on'),
            self::NOT_FOR_COUNTRY => KText::_('COMPLIANCE_HEADING_NOT_FOR_COUNTRY', 'Not for your country'),
        ];
    }
}
