<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KenedoView;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Licence notices as HTML: the part `notices` of the view `adminlicense`, a store's override of it first.
 */
class NoticeRenderer
{
    public function __construct(protected AddonNotices $addonNotices)
    {
    }

    /**
     * @param array<array-key, mixed> $notices As LicenceNotices::get() answers
     * @param bool $asCard The "not in your licence" card in place of a screen
     * @return string HTML ('' without notices)
     */
    #[LegacyName('ConfigboxLicense::renderNotices')]
    public function render(array $notices, bool $asCard = false): string
    {
        if (\count($notices) === 0) {
            return '';
        }

        \ob_start();

        try {
            // The part reads $notices and $asCard, and nothing else of this class
            (static function (string $partPath, array $notices, bool $asCard): void {
                include $partPath;
            })($this->getPartPath(), $notices, $asCard);
        } catch (\Throwable $e) {
            \ob_end_clean();

            throw $e;
        }

        return (string) \ob_get_clean();
    }

    /**
     * The card a screen of an unlicensed add-on shows instead of itself (spec §5, back-office controllers):
     * "{addon} is not part of your CBX licence" with Order / Try free.
     *
     * @return string HTML
     */
    #[LegacyName('ConfigboxLicense::renderNotLicensedCard')]
    public function renderNotLicensedCard(string $addon): string
    {
        return '<div class="cb-licence-not-licensed" data-addon="' . \hsc($addon) . '">' . $this->render([$this->addonNotices->getNotLicensed($addon)], true) . '</div>';
    }

    /**
     * @return string The file of the part; a store's override of it is looked at first
     */
    protected function getPartPath(): string
    {
        return Claims::text(KenedoView::findPartPath('com_configbox', 'adminlicense', 'notices'));
    }
}
