<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Calculations\CalculationNames;
use Rovexo\CbxCore\Configurator\Calculations\CalculationOverrides;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\ColumnValues;
use Rovexo\CbxCore\Framework\Properties\Storing\SideColumn;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_column;
use function array_filter;
use function array_values;
use function count;
use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * Another calculation for some customer groups than the one of the field it belongs to (`overridePropertyName`).
 */
#[LegacyName('KenedoPropertyCalculationOverride')]
class CalculationOverrideProperty extends KenedoProperty
{
    /**
     * Careful, not actually used - it's just for documentation.
     *
     * @var string Name of the property that gets overridden with this prop
     */
    protected $overridePropertyName;

    /**
     * The rows have the markup of a calculation field, so its styles and its script are loaded as well.
     *
     * @return string[]
     */
    public function getStyleSheetUrls()
    {
        $assets = KenedoPlatform::p()->getUrlAssets();

        return [$assets . '/css/properties/calculationOverride.css', $assets . '/css/properties/calculation.css'];
    }

    /**
     * @return string[]
     */
    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/calculationOverride::initOnce', 'configbox/properties/calculation::initOnce'];
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $overrides = $this->applies($data) ? $this->readOverrides(KRequest::getVar($this->propertyName, '[]', 'METHOD')) : [];

        $data->{$this->propertyName} = Cbx::get(CalculationOverrides::class)->write($overrides);
    }

    /**
     * Simply outputs the amount of overrides (e.g. "2 overrides")
     *
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $count = count($this->readOverrides($record->{$this->propertyName} ?? null));

        return match ($count) {
            0 => 'No overrides',
            1 => '1 override',
            default => $count . ' overrides',
        };
    }

    /**
     * The overrides of the shown record, without those of customer groups or with calculations that no longer exist.
     *
     * @return list<array{group_id: int, calculation_id: int|null}>
     */
    public function getOverrides()
    {
        $overrides = $this->readOverrides($this->data->{$this->propertyName} ?? null);

        if ($overrides === []) {
            return [];
        }

        $groups = $this->getCustomerGroups();
        $calculations = $this->getCalculations();

        return array_values(array_filter(
            $overrides,
            static fn (array $override): bool => !empty($groups[$override['group_id']])
                && ($override['calculation_id'] === null || !empty($calculations[$override['calculation_id']]))
        ));
    }

    /**
     * @param mixed $json
     * @return list<array{group_id: int, calculation_id: int|null}>
     */
    protected function readOverrides($json)
    {
        return Cbx::get(CalculationOverrides::class)->read($json);
    }

    /**
     * Helper function for admin template. Gives you an array with all customer group records with IDs as keys.
     *
     * @return object[]
     */
    protected function getCustomerGroups()
    {
        return array_column(KenedoModel::getModel('ConfigboxModelCustomerGroups')->getRecords([], [], [['propertyName' => 'title', 'direction' => 'ASC']]), null, 'id');
    }

    /**
     * Helper function for admin template. Gives you the label of the property that gets overridden.
     *
     * @return string
     */
    protected function getOverrideLabel()
    {
        return $this->readFromOverridden('label');
    }

    /**
     * The calculations offered are those of this product.
     *
     * @param object $data The record of the form
     * @return int 0 for a record not on a page yet
     */
    protected function getProductIdOfRecord($data)
    {
        return Cbx::get(CalculationOverrides::class)->findProductId((int) ($data->question_id ?? 0), (int) ($data->page_id ?? 0));
    }

    /**
     * @param int|null $productId The calculations of that product; nothing for all
     * @return object[] Each with id and name, by id
     */
    protected function getCalculations($productId = null)
    {
        $calculations = [];

        foreach (Cbx::get(CalculationNames::class)->get((int) $productId) as $id => $name) {
            $calculations[$id] = (object) ['id' => $id, 'name' => $name];
        }

        return $calculations;
    }

    /**
     * @param int|null $productId
     * @return array<int, string>
     */
    protected function getCalculationsDropdownOptions($productId = null)
    {
        return [$this->readFromOverridden('defaultlabel') ?: KText::_('No calculation')] + array_column($this->getCalculations($productId), 'name', 'id');
    }

    /**
     * @param string $setting
     * @return string A setting of the field that gets overridden; '' where it has none
     */
    protected function readFromOverridden($setting)
    {
        $definitions = $this->model->getEffectivePropertyDefinitions();

        return (string) ($definitions[Settings::of($this)->getText('overridePropertyName')][$setting] ?? '');
    }

    /**
     * Gives a copied record copies of the calculations in the original's overrides.
     *
     * @param object $record The copy
     * @param array<string, array<int, int>> $copyIds
     * @return void
     */
    public function copyOverrides($record, $copyIds)
    {
        $overrides = $record->{$this->propertyName} ?? '';

        if ($overrides === '' || $overrides === '[]') {
            return;
        }

        /** @var \Rovexo\CbxCore\Configurator\Models\CalculationsModel $calculations */
        $calculations = KenedoModel::getModel('ConfigboxModelCalculations');
        $place = SideColumn::ofProperty($this, $this->model);

        Cbx::get(ColumnValues::class)->set(
            new SideColumn($place->table, $place->key, (string) $this->getTableColumnName()),
            (int) $record->{$this->model->getTableKey()},
            Cbx::get(CalculationOverrides::class)->copy($overrides, static fn (int $id): int => (int) $calculations->copyAcrossProducts($id, $copyIds))
        );
    }

    /**
     * The serialised calculation overrides outgrew a varchar - stored as TEXT.
     *
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'text';
    }
}
