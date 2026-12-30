<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use KenedoTimeHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Help\HelpLinks;

/**
 * The words around the legal and tax switches: the disclaimer, what the dialog for turning off a required feature
 * says, the texts of the switches' dialogs and the link to "Why we say this".
 *
 * A store rewords them in overrides.ini (the keys are in each method).
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\ComplianceTexts`.
 */
class ComplianceTexts
{
    /** The help article on which features a store needs ("Why we say this") */
    public const HELP_ARTICLE = 'legal-and-tax/README.md';

    /** Its section on the disclaimer */
    public const HELP_ANCHOR = 'why-we-say-this';

    public function __construct(protected StoreAnswers $storeAnswers, protected HelpLinks $helpLinks)
    {
    }

    /**
     * One of the disclaimer's texts. A store may reword them in overrides.ini, but not empty them: an empty
     * override falls back to the shipped wording.
     *
     * @param string $kind short | long | tick | ai; anything else gives the short one
     */
    #[LegacyName('ConfigboxComplianceRules::getDisclaimer')]
    public function getDisclaimer(string $kind = 'short'): string
    {
        $texts = [
            'short' => ['COMPLIANCE_DISCLAIMER_SHORT', 'Our best effort, based on careful research – not legal or tax advice. CBCRV LLC, the licensor of CBX, accepts no responsibility for decisions based on it. Please check with your own adviser.'],
            'long' => ['COMPLIANCE_DISCLAIMER_LONG', 'We researched these rules carefully and keep them up to date as well as we can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law. Please have your setup checked by your own lawyer or tax adviser.'],
            'tick' => ['COMPLIANCE_DISCLAIMER_TICK', 'I understand that these recommendations are not legal or tax advice, and that I decide what my store needs – with my own adviser where I am unsure.'],
            'ai' => ['COMPLIANCE_DISCLAIMER_AI', 'Best effort, not legal or tax advice – please check with your adviser.'],
        ];

        $text = $texts[$kind] ?? $texts['short'];
        $value = \trim((string) KText::_($text[0], $text[1]));

        return ($value === '' || $value === $text[0]) ? $text[1] : $value;
    }

    /**
     * What the dialog for turning off a required feature says first: "For a store in Germany that sells to
     * consumers, EU law has required this since Jun 19, 2026." - from the rule's law, since and audience. A rule
     * without a law gives "For a store in Germany, the law requires this." and its why.
     *
     * @param array<array-key, mixed> $recommendation An entry of FeatureRecommendations::getFor()
     * @param string|null $buyers null: the store's answer to "Who buys from you?" - decides the audience when the
     *                            rule names none (consumers, or businesses for a store that sells to businesses only)
     */
    #[LegacyName('ConfigboxComplianceRules::getRequiredText')]
    public function getRequiredText(array $recommendation, string $countryName, ?string $buyers = null): string
    {
        $law = \trim(LooseValues::text($recommendation['law'] ?? null));
        $why = \trim(LooseValues::text($recommendation['why'] ?? null));

        if ($law === '') {
            $text = \sprintf(KText::_('COMPLIANCE_REQUIRED_PLAIN', 'For a store in %s, the law requires this.'), $countryName);

            return ($why !== '') ? $text . ' ' . $why : $text;
        }

        $audience = LooseValues::text($recommendation['audience'] ?? null);

        if ($audience === '') {
            $buyers ??= $this->storeAnswers->getBuyerTypes();
            $audience = ($buyers === StoreAnswers::BUYERS_BUSINESSES) ? 'businesses' : 'consumers';
        }

        $since = \trim(LooseValues::text($recommendation['since'] ?? null));
        $date = ($since !== '') ? $this->formatDay($since) : '';

        $texts = [
            'consumers' => [
                KText::_('COMPLIANCE_REQUIRED_CONSUMERS_SINCE', 'For a store in %1$s that sells to consumers, %2$s has required this since %3$s.'),
                KText::_('COMPLIANCE_REQUIRED_CONSUMERS', 'For a store in %1$s that sells to consumers, %2$s requires this.'),
            ],
            'businesses' => [
                KText::_('COMPLIANCE_REQUIRED_BUSINESSES_SINCE', 'For a store in %1$s that sells to businesses, %2$s has required this since %3$s.'),
                KText::_('COMPLIANCE_REQUIRED_BUSINESSES', 'For a store in %1$s that sells to businesses, %2$s requires this.'),
            ],
            'all' => [
                KText::_('COMPLIANCE_REQUIRED_ALL_SINCE', 'For a store in %1$s, %2$s has required this since %3$s.'),
                KText::_('COMPLIANCE_REQUIRED_ALL', 'For a store in %1$s, %2$s requires this.'),
            ],
        ];
        $pair = $texts[$audience] ?? $texts['consumers'];

        return ($date !== '') ? \sprintf($pair[0], $countryName, $law, $date) : \sprintf($pair[1], $countryName, $law);
    }

    /**
     * @param string $ymd Y-m-d, a day of the country rules (since, from)
     * @return string The day in the reader's date format
     */
    #[LegacyName('ConfigboxComplianceRules::formatDay')]
    public function formatDay(string $ymd): string
    {
        // Noon, so that no reader's time zone moves the day
        return (string) KenedoTimeHelper::getFormatted(\trim($ymd) . ' 12:00:00', 'date');
    }

    /**
     * The texts of the switches' dialogs (configbox/adminComplianceSwitches), for data-compliance-texts.
     *
     * @return array<string, string>
     */
    #[LegacyName('ConfigboxComplianceRules::getDialogTexts')]
    public function getDialogTexts(): array
    {
        return [
            'parentOffTitle' => KText::_('COMPLIANCE_DIALOG_PARENT_OFF_TITLE', 'Turn off “%s”?'),
            'parentOffWith' => KText::_('COMPLIANCE_DIALOG_PARENT_OFF_WITH', '%s goes off with it.'),
            'keepOn' => KText::_('COMPLIANCE_DIALOG_KEEP_ON', 'Keep on'),
            'turnBothOff' => KText::_('COMPLIANCE_DIALOG_TURN_BOTH_OFF', 'Turn both off'),
            'turnOff' => KText::_('COMPLIANCE_DIALOG_TURN_OFF', 'Turn off'),
            'childOnTitle' => KText::_('COMPLIANCE_DIALOG_CHILD_ON_TITLE', '“%1$s” needs “%2$s”'),
            'childOnText' => KText::_('COMPLIANCE_DIALOG_CHILD_ON_TEXT', '“%1$s” works only together with “%2$s”. Turn on “%2$s” as well?'),
            'cancel' => KText::_('COMPLIANCE_DIALOG_CANCEL', 'Cancel'),
            'turnBothOn' => KText::_('COMPLIANCE_DIALOG_TURN_BOTH_ON', 'Turn both on'),
            'requiredTitle' => KText::_('COMPLIANCE_DIALOG_REQUIRED_TITLE', 'Turn off “%s”?'),
            'turnOffAnyway' => KText::_('COMPLIANCE_DIALOG_TURN_OFF_ANYWAY', 'Turn off anyway'),
            'and' => KText::_('COMPLIANCE_DIALOG_AND', 'and'),
        ];
    }

    /**
     * @return string HTML: the "Why we say this" link (the help article, in the help drawer)
     */
    #[LegacyName('ConfigboxComplianceRules::getWhyLinkHtml')]
    public function getWhyLinkHtml(): string
    {
        return $this->helpLinks->getArticleLinkHtml(self::HELP_ARTICLE, KText::_('COMPLIANCE_WHY_WE_SAY_THIS', 'Why we say this'), self::HELP_ANCHOR);
    }
}
