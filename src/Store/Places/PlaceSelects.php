<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use KenedoHtml;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The form fields an address picks its place with: country, state, county and city, each a dropdown that knows
 * which one it fills next (the storefront's customerform.js reads the classes and data attributes written here).
 * Every method gives the field's HTML; nothing is printed.
 */
class PlaceSelects
{
    public function __construct(
        protected Countries $countries,
        protected States $states,
        protected Counties $counties,
        protected Cities $cities
    ) {
    }

    /**
     * The dropdown of the store's published countries.
     *
     * @param string|null $selected The id of the chosen country
     * @param string|null $nullOptionLabel The label of a first option that chooses nothing; none without it
     * @param string|null $stateSelectId The id of the state dropdown this one fills on a change
     * @param string $selectClasses More CSS classes
     * @param array<string, string> $attributes More attributes of the select
     * @param bool $useChosen The page shows it as a searchable dropdown: the label becomes its placeholder and the
     *                        first option is empty. The page initializes it itself.
     */
    #[LegacyName('ConfigboxCountryHelper::createCountrySelect')]
    public function getCountrySelect(
        string $name,
        ?string $selected = '0',
        ?string $nullOptionLabel = null,
        ?string $stateSelectId = null,
        string $selectClasses = '',
        array $attributes = [],
        bool $useChosen = false
    ): string {
        $options = [];
        $hasLabel = ($nullOptionLabel !== null && $nullOptionLabel !== '' && $nullOptionLabel !== '0');

        if ($hasLabel) {
            // The label is the placeholder of a searchable dropdown
            if ($useChosen) {
                $options[0] = '';
                $attributes['data-placeholder'] = $nullOptionLabel;
            } else {
                $options[0] = $nullOptionLabel;
            }
        } elseif ($useChosen && isset($attributes['data-placeholder'])) {
            $options[0] = '';
        }

        foreach (Row::listOf($this->countries->getPublishedRows()) as $country) {
            $options[$country->int('id')] = $country->raw('country_name');
        }

        if ($stateSelectId !== null && $stateSelectId !== '' && $stateSelectId !== '0') {
            $selectClass = 'updates-states chosen-dropdown ' . $selectClasses;
            $attributes = \array_merge($attributes, ['data-state-select-id' => $stateSelectId]);
        } else {
            $selectClass = 'chosen-dropdown ' . $selectClasses;
        }

        return KenedoHtml::getSelectField($name, $options, $selected, null, false, $selectClass, null, $attributes);
    }

    /**
     * The dropdown of a country's states.
     *
     * @param string|null $selected The id of the chosen state
     * @param string|null $countySelectId The id of the county dropdown this one fills on a change
     * @param string $selectClasses More CSS classes
     * @param array<string, string> $attributes More attributes of the select
     */
    #[LegacyName('ConfigboxCountryHelper::createStateSelect')]
    public function getStateSelect(
        string $name,
        ?string $selected = '0',
        int $countryId = 0,
        ?string $countySelectId = null,
        string $selectClasses = '',
        array $attributes = []
    ): string {
        $options = $this->getStateOptions($countryId);

        if ($countySelectId !== null && $countySelectId !== '' && $countySelectId !== '0') {
            $selectClass = 'updates-counties chosen-dropdown';
            $attributes['data-county-select-id'] = $countySelectId;
        } else {
            $selectClass = 'chosen-dropdown';
        }

        // The cascade rebuild (customerform.js resetOptions) keeps a "please choose" option and reads its label
        // from here - the initial markup's own placeholder may say something else ("Select a country first") that
        // would be wrong once a country IS chosen.
        $attributes['data-placeholder'] = KText::_('Select a state');
        $attributes['data-placeholder-without-parent'] = KText::_('Select a country first');

        if ($selectClasses !== '' && $selectClasses !== '0') {
            $selectClass .= ' ' . $selectClasses;
        }

        return KenedoHtml::getSelectField($name, $options, $selected, null, false, $selectClass, null, $attributes);
    }

    /**
     * The dropdown of a state's counties.
     *
     * @param string|null $selected The id of the chosen county
     * @param int|null $stateId The state; null lists the counties of every state
     * @param string|null $nullOptionLabel The label of a first option that chooses nothing; none without it
     * @param string|null $citySelectId The id of the city dropdown this one fills on a change
     * @param string $selectClasses More CSS classes
     * @param array<string, string> $attributes More attributes of the select
     */
    #[LegacyName('ConfigboxCountryHelper::createCountySelect')]
    public function getCountySelect(
        string $name,
        ?string $selected,
        ?int $stateId,
        ?string $nullOptionLabel = null,
        ?string $citySelectId = null,
        string $selectClasses = '',
        array $attributes = []
    ): string {
        $options = [];
        $hasLabel = ($nullOptionLabel !== null && $nullOptionLabel !== '' && $nullOptionLabel !== '0');

        if ($hasLabel) {
            $options[0] = $nullOptionLabel;
        }

        foreach (Row::listOf($this->counties->getPublished($stateId)) as $county) {
            $options[$county->int('id')] = $county->raw('county_name');
        }

        if ($citySelectId !== null && $citySelectId !== '' && $citySelectId !== '0') {
            $selectClass = 'updates-cities chosen-dropdown';
            $attributes['data-city-select-id'] = $citySelectId;
        } else {
            $selectClass = 'chosen-dropdown';
        }

        // See getStateSelect() - the cascade rebuild reads its placeholder label from here
        if ($hasLabel) {
            $attributes['data-placeholder'] = $nullOptionLabel;
        }

        if ($selectClasses !== '' && $selectClasses !== '0') {
            $selectClass .= ' ' . $selectClasses;
        }

        return KenedoHtml::getSelectField($name, $options, $selected, null, false, $selectClass, null, $attributes);
    }

    /**
     * The field an address names its city with: a dropdown where the county has cities, else a text field.
     *
     * @param string|null $selected The id of the chosen city (the dropdown)
     * @param int $countyId The county; 0 for none
     * @param string $cityName The city as text (the text field)
     */
    #[LegacyName('ConfigboxCountryHelper::getCityInputField')]
    public function getCityField(string $name, ?string $selected = '0', int $countyId = 0, string $cityName = ''): string
    {
        if ($countyId !== 0 && $this->cities->getPublishedRows($countyId) !== []) {
            return $this->getCitySelect($name, $selected, $countyId);
        }

        return $this->getCityTextInput($name, $cityName);
    }

    /**
     * The text field for a city.
     */
    #[LegacyName('ConfigboxCountryHelper::getCityTextInput')]
    public function getCityTextInput(string $name, string $cityName): string
    {
        return '<input class="form-control" type="text" name="' . $name . '" id="' . $name . '" placeholder="' . KText::_('City') . '" value="' . \hsc($cityName) . '" />';
    }

    /**
     * The dropdown of a county's cities; without a county one that says to choose the county first.
     *
     * @param string|null $selected The id of the chosen city
     * @param int $countyId The county; 0 for none
     * @param string|null $nullOptionLabel The label of a first option that chooses nothing; none without it
     * @param string $selectClasses More CSS classes
     * @param array<string, string> $attributes More attributes of the select
     */
    #[LegacyName('ConfigboxCountryHelper::getCitySelect')]
    public function getCitySelect(
        string $name,
        ?string $selected,
        int $countyId,
        ?string $nullOptionLabel = null,
        string $selectClasses = '',
        array $attributes = []
    ): string {
        $selectClass = 'chosen-dropdown' . (($selectClasses !== '' && $selectClasses !== '0') ? ' ' . $selectClasses : '');
        $hasLabel = ($nullOptionLabel !== null && $nullOptionLabel !== '' && $nullOptionLabel !== '0');

        // See getStateSelect() - the cascade rebuild (customerform.js resetOptions) reads its "please choose" label
        // from here once a county is chosen
        if ($hasLabel) {
            $attributes['data-placeholder'] = $nullOptionLabel;
        }

        if ($countyId === 0) {
            return KenedoHtml::getSelectField($name, [KText::_('Select county first')], $selected, null, false, $selectClass, null, $attributes);
        }

        $options = [];

        if ($hasLabel) {
            $options[0] = $nullOptionLabel;
        }

        foreach (Row::listOf($this->cities->getPublishedRows($countyId)) as $city) {
            $options[$city->int('id')] = $city->raw('city_name');
        }

        return KenedoHtml::getSelectField($name, $options, $selected, null, false, $selectClass, null, $attributes);
    }

    /**
     * The options of a state dropdown: the country's published states behind a "please choose", or one option that
     * says why there is nothing to choose.
     *
     * @return array<int, mixed> State id => name; 0 => the hint
     */
    #[LegacyName('ConfigboxCountryHelper::getStateSelectOptions')]
    public function getStateOptions(int $countryId = 0): array
    {
        if ($countryId === 0) {
            return [0 => KText::_('Select a country first')];
        }

        $states = Row::listOf($this->states->getPublished($countryId));

        if ($states === []) {
            return [0 => KText::_('No state data')];
        }

        $options = [0 => KText::_('Select a state')];

        foreach ($states as $state) {
            $options[$state->int('id')] = $state->raw('name');
        }

        return $options;
    }

    /**
     * The options of a county dropdown: the state's published counties behind a "please choose", or one option
     * that says why there is nothing to choose.
     *
     * @return array<int, mixed> County id => name; 0 => the hint
     */
    #[LegacyName('ConfigboxCountryHelper::getCountySelectOptions')]
    public function getCountyOptions(int $stateId = 0): array
    {
        if ($stateId === 0) {
            return [0 => KText::_('Select a state first')];
        }

        $counties = Row::listOf($this->counties->getPublished($stateId));

        if ($counties === []) {
            return [0 => KText::_('No county data')];
        }

        $options = [0 => KText::_('Select county')];

        foreach ($counties as $county) {
            $options[$county->int('id')] = $county->raw('county_name');
        }

        return $options;
    }
}
