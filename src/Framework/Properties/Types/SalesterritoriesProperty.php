<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxCommerce2Territory;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Partners\TerritoryCodes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeptElsewhere;
use stdClass;

use function defined;
use function implode;

defined('CB_VALID_ENTRY') or die();

/**
 * A sales partner's territories, edited inside the company form.
 *
 * No column: the territories are the partner's rows in #__cbx_sales_partner_territory - the same rows
 * the map and the `sales-partner-territory` entity work with. On a record the value is the list of
 * their codes: a two-letter country code for a whole country (`AT`), an ISO 3166-2 code for a state
 * or province (`AT-7`).
 *
 * The form shows them as chips with a country / state picker to add one. Adding and removing only
 * changes the form; the set is written when the record is stored, so Cancel leaves the territories
 * as they were. Overlaps with other partners are allowed and said right away (the picker asks the
 * company controller's `territoryOverlaps` task for the set as it stands in the form).
 *
 * A write that does not carry the field (NULL) leaves the territories alone, and so does one for a
 * company that is no sales partner or a store that has territories switched off.
 *
 * @see ConfigboxCommerce2Territory
 * @see assets/javascript/properties/salesTerritories.js
 */
#[LegacyName('KenedoPropertySalesterritories')]
class SalesterritoriesProperty extends KenedoProperty
{
    use KeptElsewhere;

    /** @var string[] Other addresses for what the field asks the server: 'regions', 'overlaps' (setTaskUrls()) */
    protected $taskUrls = [];

    /**
     * The field asks the companies controller for a country's regions and for overlaps - a back-office screen.
     * A form shown elsewhere (the storefront page Approvals) names its own addresses.
     *
     * @param string[] $urls 'regions' and 'overlaps', routed
     * @return void
     */
    public function setTaskUrls(array $urls)
    {
        $this->taskUrls = $urls;
    }

    /**
     * @param string $what 'regions' | 'overlaps'
     * @return string
     */
    public function getTaskUrl($what)
    {
        if (!empty($this->taskUrls[$what])) {
            return (string) $this->taskUrls[$what];
        }
        $task = ($what === 'regions') ? 'regions' : 'territoryOverlaps';
        return KLink::getRoute('index.php?option=com_configbox&controller=companies&task='.$task.'&output_mode=view_only&format=raw', false);
    }

    public function getStyleSheetUrls()
    {
        return [
            // The chips are the map's, too.
            KenedoPlatform::p()->getUrlAssets().'/css/sales-partner-map.css',
            KenedoPlatform::p()->getUrlAssets().'/css/properties/salesterritories.css',
        ];
    }

    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/salesTerritories::initOnce'];
    }

    public function getJsInitCallsEach()
    {
        return ['configbox/properties/salesTerritories::initEach'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            'type' => 'array',
            'description' => 'Territory codes: a two-letter ISO country code for a whole country (AT), an ISO 3166-2 code for a state or province (AT-7, US-CA).',
            'items' => ['type' => 'string', 'pattern' => '^[A-Z]{2}(-[A-Z0-9]{1,8})?$'],
        ];
    }

    /**
     * The hidden input the template posts next to the inputs, so that nothing chosen is a choice, not "unchanged".
     *
     * @return string
     */
    public function getRequestMarkerName()
    {
        return $this->propertyName.'_submitted';
    }

    /**
     * The form posts one `<name>[]` per territory and a marker, so that a form without any territory
     * reads as "none" and a request that never showed the field as "unchanged".
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        if (Cbx::get(Request::class)->getVar($this->getRequestMarkerName(), null) === null) {
            $data->{$this->propertyName} = null;
            return;
        }

        $data->{$this->propertyName} = self::cleanCodes(Cbx::get(Request::class)->getArray($this->propertyName));
    }

    /**
     * @param object $data
     * @return true
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        $codes = $data->{$this->propertyName} ?? null;

        if ($codes === null || $this->applies($data) == false) {
            return true;
        }

        try {
            foreach (self::cleanCodes($codes) as $code) {
                ConfigboxCommerce2Territory::parseCode($code);
            }
        } catch (KenedoValidationException $e) {
            throw KenedoValidationException::forProperty($this, $e->getMessage());
        }

        return true;
    }

    /**
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $this->appendCodes($data);
    }

    /**
     * @param object $data
     * @return void
     */
    protected function appendCodes(&$data)
    {
        $data->{$this->propertyName} = Cbx::get(TerritoryCodes::class)->getOf((int) ($data->{$this->model->getTableKey()} ?? 0));
    }

    /**
     * Brings the partner's rows in line with the list: what is not in it goes, what is new is added,
     * what stays keeps its row.
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $codes = $data->{$this->propertyName} ?? null;
        unset($data->{$this->propertyName});

        $partnerId = (int) ($data->{$this->model->getTableKey()} ?? 0);

        if ($codes === null || !$partnerId || !$this->applies($data) || !ConfigboxCommerce2Territory::isEnabled()) {
            return true;
        }

        Cbx::get(TerritoryCodes::class)->setOf($partnerId, self::cleanCodes($codes));

        return true;
    }

    /**
     * @param mixed $codes A list of codes, or one string of them separated by commas
     * @return list<string> upper case, without blanks and doubles
     */
    public static function cleanCodes($codes)
    {
        return Cbx::get(TerritoryCodes::class)->clean($codes);
    }

    /**
     * The list shows the territories by name.
     *
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $codes = isset($record->{$this->propertyName}) ? self::cleanCodes($record->{$this->propertyName}) : [];
        $labels = [];

        foreach ($codes as $code) {
            try {
                list($countryCode, $regionCode) = ConfigboxCommerce2Territory::parseCode($code);
                $labels[] = ConfigboxCommerce2Territory::getLabel($countryCode, $regionCode);
            } catch (Exception $e) {
                $labels[] = $code;
            }
        }

        return hsc(implode('; ', $labels));
    }
}
