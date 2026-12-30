<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxGeolocationProvider;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Modules\ModuleSettings;
use Rovexo\CbxCore\Framework\Properties\Types\PartsourcesettingsProperty as KenedoPropertyPartsourcesettings;
use stdClass;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The settings of the geolocation services - the one writer of `geolocation_settings`, built from the `providersetting`
 * rows with `settingsRegistry => 'geolocation'` like a part source's blob is.
 *
 * Unlike there, the blob holds every service's settings, each under its own name (ModuleSettings::takeOut()):
 * trying another service and coming back loses no key.
 *
 * @see ConfigboxGeolocationProvider
 */
#[LegacyName('KenedoPropertyGeolocationsettings')]
class GeolocationsettingsProperty extends KenedoPropertyPartsourcesettings
{
    protected function getRegistryName()
    {
        return 'geolocation';
    }

    /**
     * What the parent compares with is the chosen service's part.
     */
    protected function getStoredBlob($data)
    {
        return Cbx::get(ModuleSettings::class)->takeOut((string) ($data->geolocation_type ?? ''), parent::getStoredBlob($data));
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $own = $this->readSentSettings($data);

        // No setting of the service was sent: all services' settings as a program sent them in one text, else as stored
        $data->{$this->propertyName} = ($own === null)
            ? ((string) KRequest::getVar($this->propertyName, '') ?: parent::getStoredBlob($data))
            : Cbx::get(ModuleSettings::class)->putBack((string) ($data->geolocation_type ?? ''), $own, parent::getStoredBlob($data));
    }
}
