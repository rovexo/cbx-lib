<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxBomHelper;
use ConfigboxModelBomItems;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function defined;
use function implode;

defined('CB_VALID_ENTRY') or die();

/**
 * How much a materials row yields, in a listing cell, the way the row's settings say it: "4",
 * "Calculation Beams per bay", "2 x Length in metres m", "1 x 1.2 x 0.8 m" - with the scrap and the
 * rounding after it. The stored quantity alone reads "1.0000" on every row whose amount comes from a
 * calculation or a cut, which says nothing. A read-only, derived column: nothing is stored or
 * posted through it.
 *
 * @see ConfigboxModelBomItems
 */
#[LegacyName('KenedoPropertyBomrowhowmany')]
class BomrowhowmanyProperty extends KenedoProperty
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
        $measure = isset($record->measure) ? (string) $record->measure : ConfigboxModelBomItems::MEASURE_QUANTITY;

        if ($measure === ConfigboxModelBomItems::MEASURE_CUT) {
            $unit = !empty($record->cut_unit) ? (string) $record->cut_unit : '';
            $dimensions = [];
            foreach (['length', 'width'] as $dimension) {
                $fixed = isset($record->{'cut_'.$dimension}) ? (float) $record->{'cut_'.$dimension} : 0;
                $calc = ConfigboxBomHelper::calculationName(!empty($record->{'cut_'.$dimension.'_calculation_id'}) ? $record->{'cut_'.$dimension.'_calculation_id'} : 0);
                if ($calc !== '') {
                    $dimensions[] = $calc;
                } elseif ($fixed > 0) {
                    $dimensions[] = ConfigboxBomHelper::formatNumberForReader($fixed);
                }
            }
            $pieces = !empty($record->cut_pieces_calculation_id)
                ? ConfigboxBomHelper::calculationName($record->cut_pieces_calculation_id)
                : ConfigboxBomHelper::formatNumberForReader(isset($record->cut_pieces) ? (float) $record->cut_pieces : 1);
            $text = $pieces.' x '.(count($dimensions) ? implode(' x ', $dimensions) : '?').($unit !== '' ? ' '.$unit : '');
        } elseif (!empty($record->quantity_calculation_id)) {
            $text = KText::sprintf('Calculation %s', ConfigboxBomHelper::calculationName($record->quantity_calculation_id));
        } else {
            $text = ConfigboxBomHelper::formatNumberForReader(isset($record->quantity) ? (float) $record->quantity : 0);
        }

        $notes = [];

        if (!empty($record->scrap_percent) && (float) $record->scrap_percent > 0) {
            $notes[] = KText::sprintf('+%s%% scrap', ConfigboxBomHelper::formatNumberForReader($record->scrap_percent));
        }

        $rounding = isset($record->rounding) ? (string) $record->rounding : '';
        if ($rounding === ConfigboxModelBomItems::ROUNDING_WHOLE) {
            $notes[] = KText::_('whole units');
        } elseif ($rounding === ConfigboxModelBomItems::ROUNDING_PACK) {
            $notes[] = !empty($record->part_pack_size) ? KText::sprintf('packs of %s', ConfigboxBomHelper::formatNumberForReader($record->part_pack_size)) : KText::_('whole packs');
        }

        $html = hsc($text);
        if (count($notes)) {
            $html .= ' <span class="cb-muted">'.hsc(implode(', ', $notes)).'</span>';
        }

        return $html;
    }
}
