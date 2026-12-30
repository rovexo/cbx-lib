<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxBomHelper;
use ConfigboxBomRowKindRegistry;
use ConfigboxModelBomItems;
use ConfigboxProviderSettings;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function defined;
use function implode;
use function intval;

defined('CB_VALID_ENTRY') or die();

/**
 * What a materials row yields, in a listing cell: the part number of a fixed part, "chosen by
 * Surface x Frame" for a grid, the pattern, the kit's name - and, for a cut row, the cut instead of
 * a bare quantity. A read-only, derived column: nothing is stored or posted through it.
 *
 * @see ConfigboxModelBomItems
 */
#[LegacyName('KenedoPropertyBomrowwhat')]
class BomrowwhatProperty extends KenedoProperty
{
    use HoldsNoValue;

    public function getBodyAdmin()
    {
        return '';
    }

    /**
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $kind = isset($record->kind) ? (string) $record->kind : '';

        if ($kind === ConfigboxModelBomItems::KIND_CHOICE) {
            $axes = [];
            foreach (['row_question_id', 'column_question_id'] as $key) {
                if (!empty($record->{$key})) {
                    $axes[] = ConfigboxBomHelper::questionName($record->{$key});
                }
            }
            return hsc(KText::sprintf('Chosen by %s', count($axes) ? implode(' x ', $axes) : KText::_('an answer')));
        }

        if ($kind === ConfigboxModelBomItems::KIND_PATTERN) {
            return hsc((string) ($record->part_number_pattern ?? ''));
        }

        if ($kind === ConfigboxModelBomItems::KIND_KIT) {
            return hsc(KText::sprintf('Kit %s', !empty($record->kit_name) ? $record->kit_name : intval($record->kit_id ?? 0)));
        }

        if (ConfigboxBomRowKindRegistry::hasKind($kind)) {
            $settings = ConfigboxProviderSettings::readBlob(isset($record->kind_settings) ? (string) $record->kind_settings : '');
            return hsc(ConfigboxBomRowKindRegistry::getKind($kind)->describe($record, $settings));
        }

        return hsc(!empty($record->part_number) ? (string) $record->part_number : KText::_('No part'));
    }
}
