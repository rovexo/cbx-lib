<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use stdClass;

use function array_filter;
use function array_map;
use function array_unique;
use function array_values;
use function defined;
use function implode;
use function is_array;
use function is_callable;
use function preg_split;
use function strtoupper;
use function trim;

defined('CB_VALID_ENTRY') or die();

/**
 * A list of codes kept as one comma-separated string (US,CA or CA-ON,CA-QC), picked in the form from a searchable
 * multiple choice (Tom Select, configbox/tomselect) instead of typed.
 *
 * Definition keys besides the usual ones:
 *   choices   code => label (or a callable that returns them). Codes stored that are not among the choices are kept
 *             and shown as they are, so nothing is lost by opening and saving a record.
 *   emptyText the field's placeholder when nothing is picked ("Everywhere").
 *
 * Over the entity API the value stays the string it always was; a list (array) of codes is taken too.
 */
#[LegacyName('KenedoPropertyCodelist')]
class CodelistProperty extends KenedoProperty
{
    /**
     * @return string[] code => label
     */
    public function getChoices()
    {
        $choices = $this->getPropertyDefinition('choices', []);
        if (is_callable($choices)) {
            $choices = StoreCall::call($choices);
        }
        return (array) $choices;
    }

    /**
     * @param string|string[]|null $value
     * @return string[] upper-case codes, no empty ones, no duplicates
     */
    public static function toCodes($value)
    {
        $codes = is_array($value) ? $value : (preg_split('/[\s,;]+/', (string) $value) ?: []);
        $codes = array_map(function ($code) {
            return strtoupper(trim((string) $code));
        }, $codes);
        return array_values(array_unique(array_filter($codes, static fn (string $code): bool => $code !== '')));
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $posted = KRequest::getVar($this->propertyName, null, 'METHOD');

        // Not sent: as any other property (the form always sends the field, with an empty first entry)
        if ($posted === null) {
            $data->{$this->propertyName} = null;

            return;
        }

        $data->{$this->propertyName} = implode(',', self::toCodes($posted));
    }

    /**
     * The labels of the codes (or a code that has none): escaped text.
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
        $choices = $this->getChoices();
        $labels = [];
        foreach (self::toCodes($record->{$this->propertyName} ?? '') as $code) {
            $labels[] = isset($choices[$code]) ? $choices[$code] : $code;
        }
        return implode(', ', $labels);
    }
}
