<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\LinePrices;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\PriceFormatter;

/**
 * The lines of a quote the store priced below their list price.
 *
 * That is allowed for approvers and staff (Martin: "allowed to approvers, but not sales partners. Issue a
 * warning on save."), and said each time the prices are saved or the quote is shown to the store.
 *
 * A line is a plain array, as the pages and the answer of a save hold it: lineId, title, quantity, listUnit,
 * unit, perUnit (how much less per piece), total (on the line) - the prices floats.
 */
class BelowListPrices
{
    public function __construct(protected PriceFormatter $formatter, protected Database $database)
    {
    }

    /**
     * @return list<array{lineId: int, title: string, quantity: int, listUnit: float, unit: float, perUnit: float, total: float}>
     */
    #[LegacyName('ConfigboxLinePrices::getBelowListLines')]
    public function getLines(int $quoteId): array
    {
        $rows = $this->database->getRows('SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = :id ORDER BY `ordering`, `id`', ['id' => $quoteId]);

        $out = [];

        foreach (Row::listOf($rows) as $line) {
            if ($line->raw('price_override_net') === null || $line->raw('price_override_net') === '') {
                continue;
            }

            $list = \round($line->float('unit_price_net'), 4);
            $own = \round($line->float('price_override_net'), 4);

            if ($own >= $list) {
                continue;
            }

            $snapshot = \json_decode($line->string('product_snapshot'), true);
            $quantity = \max(1, $line->int('quantity'));
            $title = (\is_array($snapshot) && isset($snapshot['title']) && \is_scalar($snapshot['title'])) ? (string) $snapshot['title'] : '#' . $line->int('product_id');

            $out[] = [
                'lineId' => $line->int('id'),
                'title' => $title,
                'quantity' => $quantity,
                'listUnit' => $list,
                'unit' => $own,
                'perUnit' => \round($list - $own, 4),
                'total' => \round(($list - $own) * $quantity, 4),
            ];
        }

        return $out;
    }

    /**
     * @param array<array-key, mixed> $lines getLines()
     * @param string $currency The document's currency (ISO code)
     * @return list<string> One sentence per line: "Product: € 900.00 instead of € 1,000.00 - € 100.00 less per piece, € 200.00 less on the line"
     */
    #[LegacyName('ConfigboxLinePrices::describeBelowList')]
    public function describe(array $lines, string $currency): array
    {
        $out = [];

        foreach ($lines as $line) {
            $row = new Row(\is_array($line) ? $line : []);

            $out[] = \sprintf(
                KText::_('LINE_PRICES_BELOW_LIST_ITEM', '%s: %s instead of %s - %s less per piece, %s less on the line'),
                $row->string('title'),
                $this->formatter->formatIn($row->float('unit'), $currency),
                $this->formatter->formatIn($row->float('listUnit'), $currency),
                $this->formatter->formatIn($row->float('perUnit'), $currency),
                $this->formatter->formatIn($row->float('total'), $currency)
            );
        }

        return $out;
    }

    /**
     * @return string What the store is told when it saved prices below the list price - '' when none is.
     */
    #[LegacyName('ConfigboxLinePrices::getBelowListWarning')]
    public function getWarning(int $quoteId): string
    {
        $lines = $this->getLines($quoteId);

        if ($lines === []) {
            return '';
        }

        $currency = (string) $this->database->getValue('SELECT `currency` FROM `#__cbx_quote` WHERE `id` = :id', ['id' => $quoteId]);

        return KText::_('LINE_PRICES_BELOW_LIST_WARNING', 'Saved - note that these prices are below the list price:') . ' ' . \implode('; ', $this->describe($lines, $currency)) . '.';
    }
}
