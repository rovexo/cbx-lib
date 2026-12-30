<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeyLists;
use Rovexo\CbxCore\Framework\Properties\Types\CheckboxesProperty as KenedoPropertyCheckboxes;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_key_exists;
use function array_keys;
use function defined;
use function implode;
use function in_array;
use function sprintf;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyCheckboxes — several choices out of a fixed set, one checkbox each, stored as a comma-separated list
 * of the chosen keys in a plain VARCHAR column.
 *
 * Definition keys:
 *   `choices`     key => label, in the order they are shown (a store's model_property_customization can add or relabel
 *                 one, like any other definition key)
 *   `choiceNotes` key => a line under the label, optional
 *
 * Unknown keys are REFUSED, not dropped - a silently dropped key surfaces later as something that never happened (the
 * same policy as webhook events and API token scopes). Nothing ticked stores '' (the template posts a marker, so an
 * empty set is a choice, not "unchanged").
 */
#[LegacyName('KenedoPropertyCheckboxes')]
class CheckboxesProperty extends KenedoProperty
{
    /**
     * @return array<array-key, string> key => label
     */
    public function getChoices()
    {
        return array_map(strval(...), array_filter((array) $this->getPropertyDefinition('choices', []), is_scalar(...)));
    }

    /**
     * @return array<array-key, string> key => note
     */
    public function getChoiceNotes()
    {
        return array_map(strval(...), array_filter((array) $this->getPropertyDefinition('choiceNotes', []), is_scalar(...)));
    }

    /**
     * The keys a stored value holds.
     *
     * @param string|null $value
     * @return string[]
     */
    public static function splitValue($value)
    {
        return Cbx::get(KeyLists::class)->split((string) $value);
    }

    /**
     * The wire shape: the same comma-separated string the column holds. Not a getValueSet() enum - that would say a
     * value is ONE of the keys, and a list of two would read as invalid to every consumer of the schemas.
     *
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            'type'        => 'string',
            'description' => 'Comma-separated keys, from: '.implode(', ', array_keys($this->getChoices())).'. Empty for none. An unknown key is refused.',
            'pattern'     => '^([A-Za-z0-9_.-]+(,[A-Za-z0-9_.-]+)*)?$',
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
     * Checkboxes send nothing when none are ticked; the marker the template posts makes that an empty set.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $data->{$this->propertyName} = Cbx::get(KeyLists::class)->fromRequest($this->propertyName, $this->getRequestMarkerName());
    }

    /**
     * @param object $data
     * @return bool
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        parent::check($data);

        $value = isset($data->{$this->propertyName}) ? (string) $data->{$this->propertyName} : '';
        $choices = $this->getChoices();

        foreach (self::splitValue($value) as $key) {
            if (!array_key_exists($key, $choices)) {
                throw KenedoValidationException::forProperty($this, sprintf(KText::_('KENEDO_CHECKBOXES_UNKNOWN', 'Unknown choice %s. The choices are %s.'), $key, implode(', ', array_keys($choices))));
            }
        }

        return true;
    }

    /**
     * The chosen labels, as escaped text.
     *
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        return $this->getTextCellContent($record);
    }

    /**
     * The chosen labels, comma-separated, in the order of the choices.
     *
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $chosen = self::splitValue(isset($record->{$this->propertyName}) ? $record->{$this->propertyName} : '');
        $labels = [];

        foreach ($this->getChoices() as $key => $label) {
            if (in_array((string) $key, $chosen, true)) {
                $labels[] = $label;
            }
        }

        return implode(', ', $labels);
    }
}
