<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxPhoneHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Listing\FilterConditions;
use Rovexo\CbxCore\Framework\Properties\Listing\PhoneConditions;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Places\Countries;
use stdClass;

use function ctype_digit;
use function defined;
use function get_class;
use function in_array;
use function is_array;
use function is_callable;
use function is_scalar;
use function is_string;
use function ltrim;
use function mb_strlen;
use function preg_replace;
use function rtrim;
use function sprintf;
use function strtoupper;
use function trim;
use function uniqid;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyPhone - a phone or fax number, stored as one text with its country code first:
 * "+43 1 555 0116" (ConfigboxPhoneHelper).
 *
 * The form shows the country code to choose and the number in one frame (ConfigboxPhoneHelper::renderField(),
 * the storefront's forms use the same one). A number saved without its country code gets the one of
 * `countryField`; where the record has no country, `countryFinder` is asked. Text that is no number is stored as
 * it was typed. Only `required` (an empty field) and `maxLength` (a text longer than the column) refuse.
 *
 * Definition settings on top of the shared ones:
 *
 * | Setting | |
 * |---|---|
 * | `countryField` | the model's field with the country the number belongs to (an ISO code or a country id). 'store': the number is the store's own. |
 * | `countryFinder` | callable($record): ISO code or '' - asked when a number has no code and `countryField` says no country. |
 * | `maxLength` | how many characters the column takes, where it has fewer than 255. A longer text is refused; a country code that would not fit is left out. |
 *
 * @see docs/technical/property-types/phone.md
 */
#[LegacyName('KenedoPropertyPhone')]
class PhoneProperty extends KenedoProperty
{
    /**
     * What the list filter sends (or its text in the page's language) for "Without country code".
     */
    public const FILTER_WITHOUT_CODE = 'without-code';

    public function getJsInitCallsEach()
    {
        return ['configbox/phonefield::initEach'];
    }

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets() . '/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css'];
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function prepareForStorage(&$data)
    {
        $value = $this->readNumber($data);

        // Not sent, or no value: nothing to write differently
        if ($value === '') {
            return;
        }

        $country = $this->getCountryCode($data);
        if ($country === '' && ConfigboxPhoneHelper::needsCountryCode($value)) {
            $country = $this->askForCountry($data);
        }

        $number = (string) ConfigboxPhoneHelper::normalize($value, $country);
        $maxLength = $this->getMaxLength();

        // No room for the country code: the text stays as it is, as in the upgrade of stored numbers
        if ($maxLength === 0 || mb_strlen($number) <= $maxLength) {
            $data->{$this->propertyName} = $number;
        }
    }

    public function check($data)
    {
        $maxLength = $this->getMaxLength();

        if ($maxLength > 0 && mb_strlen($this->readNumber($data)) > $maxLength) {
            throw KenedoValidationException::forProperty($this, sprintf(
                KText::_('PHONE_TOO_LONG', '%1$s: please enter no more than %2$s characters.'),
                Settings::of($this)->getText('label') ?: $this->propertyName,
                $maxLength
            ));
        }

        return parent::check($data);
    }

    /**
     * @param object $record
     * @return string '' for none
     */
    protected function readNumber($record)
    {
        $value = $record->{$this->propertyName} ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return int 0: as many characters as there are
     */
    protected function getMaxLength()
    {
        return (int) Settings::of($this)->getText('maxLength');
    }

    /**
     * The definition's `countryFinder`, asked where the record itself says no country.
     *
     * @param object $data The record
     * @return string ISO code, '' when it knows none
     */
    protected function askForCountry($data)
    {
        $finder = $this->getPropertyDefinition('countryFinder');
        $country = ($finder && is_callable($finder)) ? StoreCall::call($finder, $data) : '';

        return is_string($country) ? $country : '';
    }

    /**
     * The country the record itself says.
     *
     * @param object|null $data The record
     * @return string ISO code, '' when it says none
     */
    public function getCountryCode($data)
    {
        $field = Settings::of($this)->getText('countryField');

        if ($field === '') {
            return '';
        }

        if ($field === 'store') {
            return ConfigboxPhoneHelper::getStoreCountryCode();
        }

        // A name nothing has would leave numbers without their code and nobody the wiser
        if (!isset($this->model->getProperties()[$field])) {
            KLog::log('Property "'.$this->propertyName.'" of model "'.get_class($this->model).'": countryField names "'.$field.'", which the model does not have. Use the name of the country property, or \'store\'.', 'error');
            return '';
        }

        $country = $data->{$field} ?? '';
        $country = is_scalar($country) ? (string) $country : '';

        return strtoupper(ctype_digit($country) ? (string) Cbx::get(Countries::class)->getCode((int) $country) : $country);
    }

    /**
     * The stored text, escaped (see KenedoProperty::getTextCellContent()).
     *
     * @inheritDoc
     */
    public function getCellContentInListingTable($record)
    {
        return $this->getTextCellContent($record);
    }

    /**
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        return $this->readNumber($record);
    }

    /**
     * What an API client has to know about the value, after what the field itself says.
     * @return string
     */
    public function getApiDescription()
    {
        return ltrim(rtrim(parent::getApiDescription()).' A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record\'s country, where that is known.');
    }

    /**
     * Finds a number however it is typed: "0664 123", "+43664123" and "664123" all find "+43 664 123 45 67".
     * A text with letters is looked for as it is (a note behind a number). An array finds exact values.
     *
     * @param array<string, mixed> $filters
     * @return string[]
     */
    public function getWheres($filters)
    {
        $table = (string) $this->getTableAlias();
        $column = (string) $this->getTableColumnName();
        $phones = Cbx::get(PhoneConditions::class);
        $wheres = [];

        foreach ($filters as $filterName => $value) {
            if (!$this->filterNameApplies($filterName)) {
                continue;
            }

            if (is_array($value)) {
                $wheres[] = Cbx::get(FilterConditions::class)->writeText($table, $column, $value);
                continue;
            }

            $entered = is_scalar($value) ? trim((string) $value) : '';
            $wheres[] = in_array($entered, [static::FILTER_WITHOUT_CODE, static::getWithoutCodeLabel()], true)
                ? $phones->writeWithoutCountryCode($table, $column)
                : $phones->write($table, $column, $entered);
        }

        return $wheres;
    }

    /**
     * @return string
     */
    protected static function getWithoutCodeLabel()
    {
        return KText::_('PHONE_FILTER_WITHOUT_CODE', 'Without country code');
    }

    /**
     * The search box offers "Without country code" as a suggestion: the numbers somebody has to look at.
     */
    public function getFilterInput(KenedoView $view, $filters)
    {
        $html = parent::getFilterInput($view, $filters);

        if ($html === '' || $this->getPropertyDefinition('addSearchBox') != true) {
            return $html;
        }

        $listId = uniqid('cb-phone-filter-');

        return preg_replace('/<input\b/', '<input list="'.$listId.'"', $html, 1)
            .'<datalist id="'.$listId.'"><option value="'.hsc(static::getWithoutCodeLabel()).'"></option></datalist>';
    }

    /**
     * @return array<string, string>
     */
    protected function getPossibleFilterValues()
    {
        return [
            'all' => static::getFilterAllOptionLabel($this->getListLabel()),
            static::FILTER_WITHOUT_CODE => static::getWithoutCodeLabel(),
        ];
    }
}
