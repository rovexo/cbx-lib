<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Controllers;

use ConfigboxApiResponse;
use ConfigboxBuilderAssistant;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Translation\Preview\PreviewPlaces;
use Rovexo\CbxCore\Catalog\Translation\Preview\PreviewSession;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Opens and closes the preview of a translation in the shop. `open` is where the back office's link lands: it asks
 * for no sign-in, because the link's secret is the proof. It works once, for minutes, for the administrator who made it.
 */
#[LegacyName('ConfigboxControllerTranslationpreview')]
class TranslationPreviewController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'translationpreview';

    /**
     * @return array<string, string>
     */
    protected function getTaskGuards(): array
    {
        // The one-time secret proves the caller of open
        return ['open' => KenedoController::GUARD_NONE, 'close' => KenedoController::GUARD_FORM];
    }

    protected function getDefaultModel()
    {
        return null;
    }

    protected function getDefaultView()
    {
        return null;
    }

    protected function getDefaultViewList()
    {
        return null;
    }

    protected function getDefaultViewForm()
    {
        return null;
    }

    public function display(): void
    {
        $this->open();
    }

    public function open(): void
    {
        KenedoPlatform::p()->markResponsePrivate();
        $productId = Cbx::get(PreviewSession::class)->open((string) KRequest::getString('t', ''), (string) KRequest::getKeyword('s', 'auto'));

        if ($productId === null) {
            KenedoPlatform::p()->sendSystemMessage(KText::_('CBX_TRANSLATE_LINK_USED', 'This link does not work any more. Please open the preview from the back office again.'), 'error');
            $this->setRedirect(KenedoPlatform::p()->getUrlBase() . '/');
            $this->redirect();

            return;
        }

        $url = $this->getProductUrl($productId);
        $this->setRedirect(($url === '') ? (string) ConfigboxBuilderAssistant::getStartUrl() : $url);
        $this->redirect();
    }

    public function close(): void
    {
        Cbx::get(PreviewSession::class)->close();
        ConfigboxApiResponse::ok(['closed' => true])->send();
    }

    /**
     * @return string The product's page; without one the first product's that has a page
     */
    protected function getProductUrl(int $productId): string
    {
        $places = Cbx::get(PreviewPlaces::class);

        foreach (($productId === 0) ? $places->getProductIds() : [$productId] as $id) {
            $url = $places->getUrl($id);

            if ($url !== '') {
                return $url;
            }
        }

        return '';
    }
}
