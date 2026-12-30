<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Numbers\NumberNotation;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use stdClass;

use function count;
use function defined;
use function intval;
use function is_array;
use function json_decode;
use function json_encode;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyGroupPrice')]
class GroupPriceProperty extends KenedoProperty
{
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/groupPrice.css'];
    }

    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/groupPrice::initOnce'];
    }

    /**
     * In here we take apart the JSON we should receive and sanitize it (Force the structure we expect and normalize
     * the price number to english decimal symbols)
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        // No stripslashes: it was magic_quotes_gpc compensation, dead since PHP 5.4, and it ate real
        // backslashes out of the JSON. KRequest already strips conditionally when it has to.
        // @see KenedoProperty::getDataFromRequest()
        $json = KRequest::getVar($this->propertyName, '[]', 'METHOD');

        // What is not valid JSON (a failed edit, an older browser, a template of the store) counts as no overrides.
        // The price is read in the admin's notation (1.234,50 or 1,234.50).
        $overrides = [];
        foreach ($this->readOverrides($json) as $override) {
            $overrides[] = [
                'group_id' => is_scalar($override['group_id'] ?? null) ? intval($override['group_id']) : 0,
                'price' => Cbx::get(NumberNotation::class)->read($override['price'] ?? 0),
            ];
        }

        // Finally, add it to the data object
        $data->{$this->propertyName} = json_encode($overrides);
    }

    /**
     * Simply outputs the amount of overrides (e.g. "2 overrides")
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $count = count($this->readOverrides($record->{$this->propertyName} ?? null));

        if ($count == 0) {
            return 'No overrides';
        } elseif ($count == 1) {
            return '1 override';
        } else {
            return $count . ' overrides';
        }
    }

    /**
     * The overrides of the shown record, without those of customer groups that no longer exist.
     *
     * @return list<array<array-key, mixed>>
     */
    public function getOverrides()
    {
        $groups = $this->getCustomerGroups();

        return array_values(array_filter(
            $this->readOverrides($this->data->{$this->propertyName} ?? null),
            static fn (array $override): bool => !empty($groups[intval($override['group_id'] ?? 0)]),
        ));
    }

    /**
     * @param mixed $json The stored or posted text; an empty column (Magento hides the field) holds no overrides
     *
     * @return list<array<array-key, mixed>>
     */
    protected function readOverrides($json)
    {
        $overrides = is_string($json) ? json_decode($json, true) : null;

        return is_array($overrides) ? array_values(array_filter($overrides, 'is_array')) : [];
    }

    /**
     * Helper function for admin template. Gives you an array with all customer group records with IDs as keys.
     * @return object[]
     */
    protected function getCustomerGroups()
    {
        /** @var array<object{id: int}&\stdClass> $groups */
        $groups = KenedoModel::getModel('ConfigboxModelCustomerGroups')->getRecords([], [], [['propertyName' => 'title', 'direction' => 'ASC']]);
        $response = [];
        foreach ($groups as $group) {
            $response[$group->id] = $group;
        }
        return $response;
    }

    /**
     * Helper function for admin template. Gives you the label of the property that gets overridden.
     * @return string
     */
    protected function getOverrideLabel()
    {
        $props = $this->model->getEffectivePropertyDefinitions();

        return (string) ($props[Settings::of($this)->getText('overridePropertyName')]['label'] ?? '');
    }

    /**
     * The serialised group price overrides outgrew a varchar - stored as TEXT.
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'text';
    }
}
