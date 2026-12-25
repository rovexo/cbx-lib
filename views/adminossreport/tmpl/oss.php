<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The One-Stop Shop return of the quarter (ConfigboxTaxReport::ossReport()): taxable amount and VAT per member state and
 * rate, with what was converted from another currency, then the refunds and cancellations of orders declared in an
 * earlier quarter as negative rows, one per order ($report->refunds - the exports keep them as corrections per period).
 *
 * A provisional return (a currency converted at the latest rate while the ECB's rate of the quarter's last day is not
 * published - ConfigboxTaxReport::ossReport()) says so in part ossprovisional, carries a "Provisional" badge in its
 * heading, marks its converted rows and its totals, and the downloads ask for a confirmation first (part
 * ossexportconfirm).
 *
 * Hooks: [data-cb-oss-report] (with [data-cb-oss-provisional] while provisional), [data-cb-oss-rows] the table, its
 * rows [data-country][data-rate] ([data-provisional] .cb-ossreport-provisional-row when converted provisionally),
 * refund rows .cb-ossreport-refund-row [data-cb-oss-refund][data-period], the total row [data-cb-oss-total-row]; the
 * quarter select [data-cb-oss-period]; the badges .cb-ossreport-provisional-badge.
 *
 * @var $this ConfigboxViewAdminossreport
 */
$report = $this->report;
?>
<section class="card cb-ossreport-card cb-ossreport-oss<?php echo $report->provisional ? ' cb-ossreport-is-provisional' : '';?>" data-cb-oss-report<?php echo $report->provisional ? ' data-cb-oss-provisional' : '';?>>
	<div class="card-body">
	<h2 class="cb-ossreport-heading"><?php echo hsc(sprintf(KText::_('OSS_REPORT_RETURN_TITLE', 'One-Stop Shop return %1$s, quarter %2$s'), $report->year, $report->quarter));?>
		<?php if ($report->provisional) { ?><span class="badge text-bg-warning cb-ossreport-provisional-badge"><?php echo hsc(KText::_('OSS_PROVISIONAL_BADGE', 'Provisional'));?></span><?php } ?>
	</h2>

	<form method="get" action="<?php echo hsc(KLink::getRoute('index.php', false));?>" class="cb-ossreport-period">
		<input type="hidden" name="option" value="com_configbox">
		<input type="hidden" name="controller" value="adminossreport">
		<input type="hidden" name="ecsl_period" value="<?php echo hsc($this->ecslPeriod);?>">
		<input type="hidden" name="ecsl_year" value="<?php echo (int) $this->ecslYear;?>">
		<label for="cb-ossreport-quarter"><?php echo hsc(KText::_('OSS_REPORT_QUARTER', 'Quarter'));?></label>
		<select class="form-select" name="period" id="cb-ossreport-quarter" data-cb-oss-period data-cb-autosubmit>
			<?php foreach ($this->quarterChoices as $choice) { ?>
				<option value="<?php echo hsc($choice['value']);?>"<?php echo ($choice['year'] === $this->year && $choice['quarter'] === $this->quarter) ? ' selected' : '';?>><?php echo hsc($choice['label']);?></option>
			<?php } ?>
		</select>
		<button type="submit" class="btn btn-outline-secondary"><?php echo hsc(KText::_('OSS_REPORT_SHOW', 'Show'));?></button>
		<?php $this->renderView('ossexport'); ?>
	</form>
	<?php $this->renderView('ossexportconfirm'); ?>
	<?php $this->renderView('ossexportnotes'); ?>

	<p class="form-text"><?php echo hsc(sprintf(KText::_('OSS_REPORT_PERIOD_NOTE', 'Orders placed from %1$s to %2$s and taxed at another EU country\'s rate. Amounts in other currencies are converted at the European Central Bank\'s rate of the quarter\'s last day.'), KenedoTimeHelper::getFormattedOnly($report->from, 'date'), KenedoTimeHelper::getFormattedOnly($report->until, 'date')));?></p>

	<?php $this->renderView('ossprovisional'); ?>

	<?php if ($report->missingRates) { ?>
		<div class="alert alert-warning cb-ossreport-missing-rates" data-cb-oss-missing-rates>
			<?php echo hsc(sprintf(KText::_('OSS_REPORT_MISSING_RATES', 'No exchange rate for %s yet – those orders are left out. Read the rates from the ECB or enter one by hand below.'), implode(', ', $report->missingRates)));?>
		</div>
	<?php } ?>

	<?php if (!$report->rows && !$report->refunds) { ?>
		<p class="cb-ossreport-empty"><?php echo hsc(KText::_('OSS_REPORT_EMPTY', 'Nothing to declare for this quarter.'));?></p>
	<?php } else { ?>
		<table class="table cb-ossreport-table" data-cb-oss-rows>
			<thead>
				<tr>
					<th scope="col"><?php echo hsc(KText::_('OSS_REPORT_COL_COUNTRY', 'Country of consumption'));?></th>
					<th scope="col" class="cb-ossreport-num"><?php echo hsc(KText::_('OSS_REPORT_CSV_RATE', 'VAT rate'));?></th>
					<th scope="col" class="cb-ossreport-num"><?php echo hsc(KText::_('OSS_REPORT_COL_NET', 'Net (EUR)'));?></th>
					<th scope="col" class="cb-ossreport-num"><?php echo hsc(KText::_('OSS_REPORT_CSV_VAT', 'VAT (EUR)'));?></th>
					<th scope="col"><?php echo hsc(KText::_('OSS_REPORT_COL_CONVERTED', 'Converted from'));?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($report->rows as $row) { ?>
					<tr data-country="<?php echo hsc($row->country);?>" data-rate="<?php echo hsc(number_format($row->rate, 2, '.', ''));?>"<?php echo !empty($row->provisional) ? ' class="cb-ossreport-provisional-row" data-provisional' : '';?>>
						<td><?php echo hsc($this->countryLabel($row->country));?></td>
						<td class="cb-ossreport-num"><?php echo hsc(cbtaxrate($row->rate));?></td>
						<td class="cb-ossreport-num" data-taxable="<?php echo hsc(number_format($row->taxable, 2, '.', ''));?>"><?php echo hsc($this->eur($row->taxable));?></td>
						<td class="cb-ossreport-num" data-vat="<?php echo hsc(number_format($row->vat, 2, '.', ''));?>"><?php echo hsc($this->eur($row->vat));?></td>
						<td class="cb-ossreport-converted text-body-secondary" data-cb-oss-converted><?php echo hsc($this->convertedFrom($row));?><?php if (!empty($row->provisional)) { ?> <span class="badge text-bg-warning cb-ossreport-provisional-badge"><?php echo hsc(KText::_('OSS_PROVISIONAL_ROW_BADGE', 'provisional'));?></span><?php } ?></td>
					</tr>
				<?php } ?>
				<?php foreach ($report->refunds as $row) { ?>
					<tr class="cb-ossreport-refund-row<?php echo !empty($row->provisional) ? ' cb-ossreport-provisional-row' : '';?>"<?php echo !empty($row->provisional) ? ' data-provisional' : '';?> data-cb-oss-refund data-country="<?php echo hsc($row->country);?>" data-rate="<?php echo hsc(number_format($row->rate, 2, '.', ''));?>" data-period="<?php echo hsc($row->period);?>">
						<td><?php echo hsc(sprintf(KText::_('OSS_REPORT_REFUND_ROW', '%1$s · refund of order %2$s'), $this->countryLabel($row->country), $row->number));?></td>
						<td class="cb-ossreport-num"><?php echo hsc(cbtaxrate($row->rate));?></td>
						<td class="cb-ossreport-num" data-taxable="<?php echo hsc(number_format($row->taxable, 2, '.', ''));?>"><?php echo hsc($this->eur($row->taxable));?></td>
						<td class="cb-ossreport-num" data-vat="<?php echo hsc(number_format($row->vat, 2, '.', ''));?>"><?php echo hsc($this->eur($row->vat));?></td>
						<td class="text-body-secondary"><?php echo hsc(sprintf(KText::_('OSS_REPORT_REFUNDED_ON', 'refunded %1$s, declared in %2$s'), KenedoTimeHelper::getFormattedOnly($row->at, 'date'), $this->periodLabel($row->period)));?></td>
					</tr>
				<?php } ?>
			</tbody>
			<tfoot>
				<tr class="cb-ossreport-total-row" data-cb-oss-total-row>
					<th scope="row" colspan="2"><?php echo hsc(KText::_('OSS_REPORT_TOTAL_ROW', 'Total'));?><?php if ($report->provisional) { ?> <span class="badge text-bg-warning cb-ossreport-provisional-badge"><?php echo hsc(KText::_('OSS_PROVISIONAL_ROW_BADGE', 'provisional'));?></span><?php } ?></th>
					<td class="cb-ossreport-num"><?php echo hsc($this->eur($report->totals->taxable));?></td>
					<td class="cb-ossreport-num"><?php echo hsc($this->eur($report->totals->vat));?></td>
					<td></td>
				</tr>
			</tfoot>
		</table>

		<p class="cb-ossreport-total" data-cb-oss-total data-vat="<?php echo hsc(number_format($report->totals->vat, 2, '.', ''));?>">
			<?php echo hsc(sprintf($report->provisional ? KText::_('OSS_PROVISIONAL_TOTAL', 'VAT to pay for the quarter, provisional: %s') : KText::_('OSS_REPORT_TOTAL', 'VAT to pay for the quarter: %s'), $this->eur($report->totals->vat)));?>
		</p>
		<p class="form-text cb-ossreport-scope"><?php echo hsc(sprintf(KText::_('OSS_REPORT_SCOPE_NOTE', '%s orders · only sales to consumers in other EU countries · deliveries to businesses with a VAT ID are in the EC Sales List below.'), (int) $report->documents));?></p>
	<?php } ?>
	</div>
</section>
