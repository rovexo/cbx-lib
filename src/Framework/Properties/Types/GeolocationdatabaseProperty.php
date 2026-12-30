<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;

use function defined;
use function is_file;
use function ob_get_clean;
use function ob_start;

defined('CB_VALID_ENTRY') or die();

/**
 * MaxMind's database file of the store: which one is installed, uploading one and downloading the current one from MaxMind
 * (configbox/adminGeolocation, tasks adminconfig.uploadGeolocationDatabase and downloadGeolocationDatabase). Both work at
 * once, without saving the settings. A form row, nothing is stored.
 */
#[LegacyName('KenedoPropertyGeolocationdatabase')]
class GeolocationdatabaseProperty extends KenedoProperty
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

    /**
     * The line about the installed file (template geolocationdatabase_state), also sent after an upload or download.
     *
     * @return string HTML
     */
    public function renderState()
    {
        $name = 'geolocationdatabase_state.php';
        $file = KenedoPlatform::p()->getDirCustomization().'/properties/tmpl/'.$name;

        if (!is_file($file)) {
            $file = KenedoPlatform::p()->getComponentDir('com_configbox').'/external/kenedo/properties/tmpl/'.$name;
        }

        ob_start();
        require($file);
        return (string) ob_get_clean();
    }
}
