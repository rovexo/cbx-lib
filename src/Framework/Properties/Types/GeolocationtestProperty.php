<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * "Try it" for the geolocation service: looks one address up with the settings as they are typed (configbox/adminGeolocation,
 * task adminconfig.tryGeolocation), and says what is missing or went wrong last. A form row, nothing is stored.
 */
#[LegacyName('KenedoPropertyGeolocationtest')]
class GeolocationtestProperty extends KenedoProperty
{
    use HoldsNoValue;

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/geolocation.css'];
    }

    public function getJsInitCallsOnce()
    {
        return ['configbox/adminGeolocation::initOnce'];
    }
}
