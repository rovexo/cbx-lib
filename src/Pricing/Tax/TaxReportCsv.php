<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoTimeHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Stringable;

/**
 * The VAT reports as files to open in a spreadsheet program: CSV, semicolon-separated (as spreadsheet programs in the
 * EU open it), with a header row.
 *
 * The One-Stop Shop return in a tax office's own format is a ConfigboxOssExportFormat (the set is open; `csv` is the
 * one that asks here).
 */
class TaxReportCsv
{
    public function __construct(protected OssReturns $ossReturns, protected EcSalesLists $ecSalesLists)
    {
    }

    /**
     * Rows as CSV, with a header row. In the rows a number with decimals is written with two of them and a point.
     *
     * @param array<array-key, mixed> $header The column titles
     * @param array<array-key, mixed> $rows Each a list of values (or a record)
     */
    #[LegacyName('ConfigboxTaxReport::toCsv')]
    public function toCsv(array $header, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return '';
        }

        fputcsv($handle, $this->toCells($header, false), ';', '"', '');

        foreach ($rows as $row) {
            fputcsv($handle, $this->toCells((array) $row, true), ';', '"', '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return ($csv !== false) ? $csv : '';
    }

    /**
     * The One-Stop Shop return as CSV: the quarter's rows, then the corrections. A provisional return (see
     * OssReturns::get()) starts with a warning row right under the header: "PROVISIONAL – do not file" in the first
     * column, the currencies and rates in the last.
     */
    #[LegacyName('ConfigboxTaxReport::ossReportCsv')]
    public function ossReturn(OssReturn $return): string
    {
        $rows = [];
        $period = $return->year . '-Q' . $return->quarter;

        if ($return->provisional) {
            $rows[] = [
                KText::_('OSS_PROVISIONAL_CSV_MARK', 'PROVISIONAL – do not file'), '', '', '', '',
                sprintf(
                    KText::_('OSS_PROVISIONAL_CSV_NOTE', 'Converted at the latest ECB rate, not the rate of %1$s yet: %2$s'),
                    KenedoTimeHelper::getFormattedOnly($return->until, 'date'),
                    $this->ossReturns->describeProvisionalRates($return)
                ),
            ];
        }

        foreach ($return->rows as $row) {
            $rows[] = [$period, $row->country, $row->rate, $row->taxable, $row->vat, ''];
        }

        foreach ($return->corrections as $row) {
            $rows[] = [$period, $row->country, $row->rate, $row->taxable, $row->vat, $row->period];
        }

        return $this->toCsv([
            KText::_('OSS_REPORT_CSV_PERIOD', 'Period'),
            KText::_('OSS_REPORT_CSV_COUNTRY', 'Member state of consumption'),
            KText::_('OSS_REPORT_CSV_RATE', 'VAT rate'),
            KText::_('OSS_REPORT_CSV_TAXABLE', 'Taxable amount (EUR)'),
            KText::_('OSS_REPORT_CSV_VAT', 'VAT (EUR)'),
            KText::_('OSS_REPORT_CSV_CORRECTION_OF', 'Correction of period'),
        ], $rows);
    }

    /**
     * The EC Sales List as CSV.
     */
    #[LegacyName('ConfigboxTaxReport::ecSalesListCsv')]
    public function ecSalesList(EcSalesList $list): string
    {
        $rows = [];

        foreach ($list->rows as $row) {
            $rows[] = [$row->country, $row->vatId, $row->amount, $row->documents, $row->customer, $this->ecSalesLists->getTypeLabel($row->type)];
        }

        return $this->toCsv([
            KText::_('EC_SALES_LIST_CSV_COUNTRY', 'Country'),
            KText::_('EC_SALES_LIST_CSV_VAT_ID', 'Customer VAT ID'),
            KText::_('EC_SALES_LIST_CSV_AMOUNT', 'Amount (EUR)'),
            KText::_('EC_SALES_LIST_CSV_DOCUMENTS', 'Orders'),
            KText::_('EC_SALES_LIST_CUSTOMER', 'Customer'),
            KText::_('EC_SALES_LIST_TYPE', 'Type'),
        ], $rows);
    }

    /**
     * @param array<array-key, mixed> $values
     * @param bool $amounts Whether a number with decimals is an amount: two decimals, a point
     * @return list<string> The values as a CSV row writes them
     */
    protected function toCells(array $values, bool $amounts): array
    {
        $cells = [];

        foreach ($values as $value) {
            if ($amounts && is_float($value)) {
                $cells[] = number_format($value, 2, '.', '');
            } elseif (is_scalar($value) || $value instanceof Stringable) {
                $cells[] = (string) $value;
            } else {
                $cells[] = '';
            }
        }

        return $cells;
    }
}
