<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxVisualization;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * "Try it" for generated images, on the product form and in the Settings: has one made of the product's default answers
 * with the settings as they are typed (configbox/adminVisualization), and links to the guides. A form row, nothing is
 * stored.
 *
 * Property definition: `forStore` - true in the Settings.
 */
#[LegacyName('KenedoPropertyVisualizationtest')]
class VisualizationtestProperty extends KenedoProperty
{
    use HoldsNoValue;

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/visualization.css'];
    }

    public function getJsInitCallsOnce()
    {
        return ['configbox/adminVisualization::initOnce'];
    }

    /**
     * @return bool
     */
    public function isForStore()
    {
        return (bool) $this->getPropertyDefinition('forStore', false);
    }

    /**
     * @return int The product the image is made of, 0 for none
     */
    public function getProductId()
    {
        return $this->isForStore() ? ConfigboxVisualization::getSampleProductId() : (int) ($this->data->id ?? 0);
    }
}
