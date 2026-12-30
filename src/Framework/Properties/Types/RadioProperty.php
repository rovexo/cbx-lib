<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;

use function count;
use function defined;
use function is_array;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyRadio')]
class RadioProperty extends KenedoProperty
{
    /**
     * @var array<array-key, string>|null Not used by the type itself; store templates may read it
     */
    protected $choices;

    /**
     * The chosen label: escaped text, as the form prints it.
     *
     * @param object $record
     * @return string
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
        return Settings::of($this)->getChoices('radios')[$record->{$this->propertyName} ?? ''] ?? '';
    }

    /**
     * @return array<array-key, string>
     */
    protected function getPossibleFilterValues()
    {
        return ['all' => KenedoProperty::getFilterAllOptionLabel($this->getListLabel())] + Settings::of($this)->getChoices('radios');
    }

    /**
     * The closed set of values this property accepts.
     *
     * THREE KEYS, NOT ONE. `choices` is the current spelling, but `items` (dropdown) and `radios`
     * (radio) are long-standing legacy spellings that the property types still render from - so
     * reading only `choices` reports "no closed set" for a field that plainly has one.
     *
     * That was not cosmetic. The type generator publishes this as the `enum` of both JSON schemas
     * and as the value list in the record stubs, so a dropdown declared with `items` documented
     * itself as an unconstrained string: product.visualization_type shipped with no enum at all, and
     * its `composite` option was invisible to every consumer of the API description.
     *
     * @return array<array-key, mixed> Value => label, or empty when the set is dynamic (modelClass-driven)
     */
    public function getValueSet()
    {
        foreach (['choices', 'items', 'radios'] as $key) {
            $set = $this->getPropertyDefinition($key, []);
            if (is_array($set) && count($set)) {
                return $set;
            }
        }

        return [];
    }

    /**
     * A dropdown stores one of its own choice keys, which are short tokens ('textbox', 'exclusive',
     * a two-letter code). varchar(50) fits every key in use with room to spare while staying narrow
     * enough to index. A picker whose keys are genuinely longer carries an explicit 'dataType'.
     *
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'varchar(50)';
    }
}
