<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Views\Admin;

use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchFeatures;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchTexts;

/**
 * What the dispatch screens have in common.
 */
abstract class DispatchScreen extends KenedoView
{
    /** @var string */
    public $component = 'com_configbox';

    /** @var string */
    public $controllerName = 'admindispatch';

    public DispatchTexts $texts;

    public DispatchFeatures $features;

    /** @return null */
    public function getDefaultModel()
    {
        return null;
    }

    /** @return array<string> */
    public function getStyleSheetUrls()
    {
        $urls = parent::getStyleSheetUrls();
        $urls[] = KenedoPlatform::p()->getUrlAssets() . '/css/dispatch.css';

        return $urls;
    }

    /** @return array<string> */
    public function getJsInitCallsOnce()
    {
        $calls = parent::getJsInitCallsOnce();
        $calls[] = 'configbox/adminDispatch::initOnce';

        return $calls;
    }

    public function prepareTemplateVars(): void
    {
        $this->addViewCssClasses();
        $this->texts = Cbx::get(DispatchTexts::class);
        $this->features = Cbx::get(DispatchFeatures::class);
    }

    /**
     * @param array<string, scalar> $values
     * @return string The address of a task of the dispatch, or of its list
     */
    public function getUrl(string $task = '', array $values = []): string
    {
        $query = \http_build_query((($task !== '') ? ['task' => $task] : []) + $values);

        return KLink::getRoute('index.php?option=com_configbox&controller=admindispatch' . (($query !== '') ? '&' . $query : ''), false);
    }

    public function getOrderUrl(int $orderId): string
    {
        return KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=edit&id=' . $orderId, false);
    }

    /** @return string The address of the packing screen's order */
    public function getPackUrl(int $orderId): string
    {
        return $this->getUrl('pack', ['id' => $orderId]);
    }
}
