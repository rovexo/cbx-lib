<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxCommerce2Partner;
use ConfigboxCommerce2SettingsFields;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Partners\PartnerApplicationFields;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeptElsewhere;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;
use stdClass;

use function defined;
use function get_object_vars;
use function in_array;
use function is_array;
use function is_object;
use function is_scalar;
use function json_decode;

defined('CB_VALID_ENTRY') or die();

/**
 * What a sales partner application asks for: one row per piece of company data, with the choice
 * Required / Optional / Not asked.
 *
 * No column and no table of its own - the choices are kept by ConfigboxCommerce2Partner
 * (getApplicationFields / setApplicationFieldModes) in the Commerce 2 settings, and this type only
 * gives them a row in a form. Which rows there are is decided by the company model's properties
 * that carry an `applicationField` entry, so a field a customization adds shows up here unasked.
 *
 * On a record the value is the map the store chose: field name => required | optional | hidden.
 * A field that is not in it follows its default. A write takes the same map; names it does not
 * know and locked fields (the company name) are ignored, as they always were.
 *
 * @see ConfigboxCommerce2Partner::getApplicationFields()
 */
#[LegacyName('KenedoPropertyPartnerapplicationfields')]
class PartnerapplicationfieldsProperty extends KenedoProperty
{
    use KeptElsewhere;

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/partnersettings.css'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            // Nothing set is an empty list: PHP has one kind of empty array
            'type' => ['object', 'array'],
            'maxItems' => 0,
            'description' => 'Company field name => required | optional | hidden. A field left out follows its default; the company name is always required.',
            'additionalProperties' => ['type' => 'string', 'enum' => PartnerApplicationFields::MODES],
        ];
    }

    /**
     * The radios post `<name>[<field>] = <mode>`. Nothing posted at all means "not part of this
     * request" and leaves the choices alone.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        if (Cbx::get(Request::class)->getVar($this->propertyName) === null) {
            $data->{$this->propertyName} = null;
            return;
        }

        $data->{$this->propertyName} = $this->cleanModes(Cbx::get(Request::class)->getArray($this->propertyName));
    }

    /**
     * @param object $data
     * @return true
     * @throws KenedoValidationException if a mode is not one of the three
     */
    public function check($data)
    {
        $modes = $data->{$this->propertyName} ?? null;

        if ($modes === null) {
            return true;
        }

        foreach ((array) $modes as $name => $mode) {
            if (!in_array($mode, PartnerApplicationFields::MODES, true)) {
                throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s is not one of the allowed options.', (string) $name));
            }
        }

        return true;
    }

    /**
     * Writes the choices - unless they are what is in effect already, so that saving a form
     * untouched writes nothing.
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $modes = $data->{$this->propertyName} ?? null;
        unset($data->{$this->propertyName});

        // Not sent - or sent while the store does not work with sales partners, when the form hides
        // the field and what it posts is not a choice anybody made.
        if ($modes === null || ConfigboxCommerce2SettingsFields::isDormantPartnerSetting($this->propertyName)) {
            return true;
        }

        Cbx::get(PartnerApplicationFields::class)->change((array) $modes);

        return true;
    }

    /**
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $data->{$this->propertyName} = $this->cleanModes(json_decode((string) Cbx::get(CommerceSettings::class)->get(PartnerApplicationFields::SETTING, ''), true));
    }

    /**
     * @param mixed $modes
     * @return string[] field name => mode, strings only
     */
    protected function cleanModes($modes)
    {
        $clean = [];

        if (is_object($modes)) {
            $modes = get_object_vars($modes);
        }

        if (is_array($modes)) {
            foreach ($modes as $name => $mode) {
                if (is_scalar($mode)) {
                    $clean[(string) $name] = (string) $mode;
                }
            }
        }

        return $clean;
    }
}
