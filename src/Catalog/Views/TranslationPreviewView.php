<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Views;

use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * Where the preview of a translation goes on a page of the shop, in place of the visitors' assistant. It only says
 * which page this is and brings styles and script; bar and panel come by request (ConfigboxControllerAdmintranslationtexts),
 * because their texts are the back office's.
 */
#[LegacyName('ConfigboxViewTranslationpreview')]
class TranslationPreviewView extends KenedoView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'translationpreview';

    public $component = 'com_configbox';

    public $controllerName = 'translationpreview';

    public int $productId = 0;

    /** @var int The configurator page */
    public int $pageId = 0;

    /** @var int The product list */
    public int $listId = 0;

    public function getDefaultModel()
    {
        return null;
    }

    /**
     * @param string $kind As AdvisorPanel::getHtml()
     */
    public function setKind(string $kind): static
    {
        if ($kind === 'productlist') {
            $this->listId = (int) KRequest::getInt('list_id', 0);
        } elseif (\in_array($kind, ['configurator', 'configuratorpage', 'product'], true)) {
            $this->productId = (int) KRequest::getInt('prod_id', 0);
            $this->pageId = (int) KRequest::getInt('page_id', 0);
        }

        return $this;
    }

    /**
     * @return array<mixed>
     */
    public function getStyleSheetUrls()
    {
        $urls = parent::getStyleSheetUrls();
        $assets = KenedoPlatform::p()->getUrlAssets();
        \array_push($urls, $assets . '/css/storefront.css', $assets . '/css/builder-panel-scheme.css', $assets . '/css/translation-preview.css');

        return $urls;
    }

    /**
     * @return array<mixed>
     */
    public function getJsInitCallsEach()
    {
        $calls = parent::getJsInitCallsEach();
        $calls[] = 'configbox/translationPreview::init';

        return $calls;
    }
}
