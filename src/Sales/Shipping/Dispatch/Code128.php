<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * A barcode (Code 128, character set B) for papers a scanner reads. As bars of a table's width units, because the PDF
 * writer draws boxes more exactly than pictures.
 */
class Code128
{
    protected const START_B = 104;
    protected const STOP = '2331112';

    /** @var list<string> Widths of bar, space, bar, space, bar, space for the values 0 to 105 */
    protected const WIDTHS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213', '221312', '231212',
        '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132', '221231', '213212', '223112', '312131',
        '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321', '232121', '111323', '131123', '131321',
        '112313', '132113', '132311', '211313', '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121',
        '313121', '211331', '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114',
        '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111', '111242', '121142', '121241', '114212',
        '124112', '124211', '411212', '421112', '421211', '212141', '214121', '412121', '111143', '111341', '131141', '114113',
        '114311', '411113', '411311', '113141', '114131', '311141', '411131', '211412', '211214', '211232',
    ];

    /**
     * @return list<int> Widths of bar, space, bar ... in units; none for a text it cannot hold
     */
    public function getWidths(string $text): array
    {
        if ($text === '' || \preg_match('/^[\x20-\x7e]+$/', $text) !== 1) {
            return [];
        }
        $values = [self::START_B];
        foreach (\str_split($text) as $character) {
            $values[] = \ord($character) - 32;
        }
        $sum = self::START_B;
        foreach (\array_slice($values, 1) as $position => $value) {
            $sum += $value * ($position + 1);
        }
        $values[] = $sum % 103;
        $pattern = \implode('', \array_map(static fn (int $value): string => self::WIDTHS[$value], $values)) . self::STOP;

        return \array_map('\intval', \str_split($pattern));
    }

    /**
     * @param float $unit   Millimetres of the thinnest bar
     * @param float $height Millimetres
     * @return string HTML, '' for a text it cannot hold
     */
    public function getHtml(string $text, float $unit = 0.3, float $height = 11.0): string
    {
        $cells = '';
        $total = 0;
        foreach ($this->getWidths($text) as $index => $width) {
            $cells .= '<td style="padding:0;width:' . \round($width * $unit, 2) . 'mm;height:' . $height . 'mm;' . (($index % 2 === 0) ? 'background-color:#000000;' : '') . '"></td>';
            $total += $width;
        }

        return ($cells !== '') ? '<table class="barcode" style="border-collapse:collapse;table-layout:fixed;width:' . \round($total * $unit, 2) . 'mm"><tr>' . $cells . '</tr></table>' : '';
    }
}
