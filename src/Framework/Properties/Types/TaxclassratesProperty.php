<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeptElsewhere;
use Rovexo\CbxCore\Pricing\Tax\PlaceTaxRates;
use stdClass;

use function defined;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyTaxclassrates')]
class TaxclassratesProperty extends KenedoProperty
{
    use KeptElsewhere;

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/taxclassrates.css'];
    }

    /** @var mixed */
    protected $taxclasstype;

    /** The fields of a place's taxes per tax class besides rate and code: the tax's name, a second tax (3.8.404) */
    public const TAX_FIELDS = PlaceTaxRates::EXTRAS;

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        foreach (Cbx::get(PlaceTaxRates::class)->getFieldNames() as $name) {
            // A box that is not ticked is not sent: the second tax is then no compound one
            $none = (strpos($name, 'tax2_compound') === 0) ? 0 : null;
            $data->$name = (Cbx::get(Request::class)->getVar($name, null) === null) ? $none : Cbx::get(Request::class)->getString($name, '');
        }
    }

    /**
     * @return string[] A rate and a tax code per tax class: tax_rate_tcr_<id>, tax_code_tcr_<id>
     */
    public function getApiFieldNames()
    {
        return array_merge(parent::getApiFieldNames(), Cbx::get(PlaceTaxRates::class)->getFieldNames());
    }

    /**
     * Refuses what is no tax rate. A text like "none" must not pass: it would be read as 0, and 0 is a rate -
     * the place would become tax-free.
     *
     * @param object $data
     * @return true
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        parent::check($data);

        $problem = Cbx::get(PlaceTaxRates::class)->findProblem($data);

        if ($problem !== null) {
            throw KenedoValidationException::forProperty($this, $problem);
        }

        return true;
    }

    /**
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        // The rates are replaced within the transaction of the model's store()
        Cbx::get(PlaceTaxRates::class)->store(PlaceTaxRates::getKindOf($this), (int) ($data->{$this->model->getTableKey()} ?? 0), $data);

        return true;
    }

    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        return Cbx::get(PlaceTaxRates::class)->getSelects($selectAliasPrefix);
    }

    public function getJoinsForGetRecord()
    {
        $place = '`'.$this->model->getModelName().'`.`'.$this->model->getTableKey().'`';

        return Cbx::get(PlaceTaxRates::class)->getJoins(PlaceTaxRates::getKindOf($this), $place);
    }

    /**
     * Shown when the definition names a label: the four geography forms do, so the field's tooltip -
     * which rate applies where (the most specific place wins) - sits next to the grid.
     *
     * @return bool
     */
    public function doesShowAdminLabel()
    {
        return $this->getPropertyDefinition('label', '') != '';
    }
}
