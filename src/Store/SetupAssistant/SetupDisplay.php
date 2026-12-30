<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Small pieces the assistant's screens and the dashboard's Store setup card draw with.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\SetupDisplay`.
 */
class SetupDisplay
{
    /**
     * A title as it reads inside a sentence: "Your business" becomes "your business", "AI assistant" and "VAT IDs"
     * stay as they are (a first word in capitals is a name or an abbreviation).
     */
    #[LegacyName('ConfigboxSetupAssistant::inSentence')]
    public function inSentence(string $title): string
    {
        $first = \mb_substr($title, 0, 1);
        $second = \mb_substr($title, 1, 1);

        if ($first === '' || $second === '' || \mb_strtoupper($second) === $second) {
            return $title;
        }

        return \mb_strtolower($first) . \mb_substr($title, 1);
    }

    /**
     * The progress ring of the overview and the dashboard's Store setup card: an SVG circle filled by the share
     * done, green when the store can sell, red while something it needs for selling is open. Styled by the classes
     * cb-ring, cb-ring--ready / cb-ring--needed, cb-ring-track, cb-ring-bar (admin.css).
     *
     * @param string $label What a screen reader says ('' = "N of M done")
     * @return string HTML
     */
    #[LegacyName('ConfigboxSetupAssistant::getRingHtml')]
    public function getRingHtml(int|float $done, int|float $total, bool $readyToSell, string $label = ''): string
    {
        $share = $total ? (int) \round(100 * $done / $total) : 0;

        if ($label === '') {
            $label = \sprintf(StepValues::text(KText::_('SETUP_HEADER_DONE', '%1$d of %2$d done')), $done, $total);
        }

        return '<svg class="cb-ring ' . ($readyToSell ? 'cb-ring--ready' : 'cb-ring--needed') . '" viewBox="0 0 36 36" role="img" aria-label="' . \htmlspecialchars($label, ENT_QUOTES) . '" data-share="' . $share . '" focusable="false">'
            . '<circle class="cb-ring-track" cx="18" cy="18" r="15.5"/>'
            . '<circle class="cb-ring-bar" cx="18" cy="18" r="15.5" pathLength="100" stroke-dasharray="' . $share . ' 100" transform="rotate(-90 18 18)"/>'
            . '</svg>';
    }
}
