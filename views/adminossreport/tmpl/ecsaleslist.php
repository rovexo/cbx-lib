<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The EC Sales List: VAT-free deliveries to businesses in other EU countries, per customer VAT ID, with the customer
 * and the type of supply (ConfigboxTaxReport::ecSalesList()). Orders whose VAT ID VIES did not confirm are left out
 * and named in a line below, which shows them (ecsl_unconfirmed=1) and hides them again.
 *
 * Hooks: [data-cb-ecsl-rows], rows [data-vat-id] (.cb-ossreport-unconfirmed-row for a flagged one), the period select
 * [data-cb-ecsl-period], the line [data-cb-ecsl-unconfirmed] and its link [data-cb-ecsl-unconfirmed-toggle].
 *
 * @var $this ConfigboxViewAdminossreport
 */
$list = $this->ecSalesList;
?>
<section class="card cb-ossreport-card cb-ossreport-ecsl" id="cb-ecsl" data-cb-ec-sales-list>
	<div class="card-body">
	<h2 class="cb-ossreport-heading"><?php echo hsc(KText::_('EC_SALES_LIST_TITLE', 'EC Sales List'));?></h2>
	<p class="form-text"><?php echo hsc(KText::_('EC_SALES_LIST_NOTE', 'The VAT-free deliveries to businesses in other EU countries, per customer VAT ID – the figures for your EC Sales List (recapitulative statement), filed monthly or quarterly.'));?></p>

	<form method="get" action="<?php echo hsc(KLink::getRoute('index.php', false));?>" class="cb-ossreport-period">
		<input type="hidden" name="option" value="com_configbox">
		<input type="hidden" name="controller" value="adminossreport">
		<input type="hidden" name="year" value="<?php echo (int) $this->year;?>">
		<input type="hidden" name="quarter" value="<?php echo (int) $this->quarter;?>">
		<?php if ($this->ecslWithUnconfirmed) { ?>
			<input type="hidden" name="ecsl_unconfirmed" value="1">
		<?php } ?>
		<label for="cb-ecsl-period"><?php echo hsc(KText::_('EC_SALES_LIST_PERIOD', 'Period'));?></label>
		<select class="form-select" name="ecsl" id="cb-ecsl-period" data-cb-ecsl-period data-cb-autosubmit>
			<?php foreach ($this->ecslChoices as $choice) { ?>
				<option value="<?php echo hsc($choice['value']);?>"<?php echo ($choice['value'] === $this->ecslYear.'-'.$this->ecslPeriod) ? ' selected' : '';?>><?php echo hsc($choice['label']);?></option>
			<?php } ?>
		</select>
		<button type="submit" class="btn btn-outline-secondary cb-ossreport-show"><?php echo hsc(KText::_('OSS_REPORT_SHOW', 'Show'));?></button>
		<a class="btn btn-outline-secondary cb-ossreport-csv" href="<?php echo hsc($this->link('exportEcSalesList'));?>" data-cb-ecsl-csv><?php echo hsc(KText::_('OSS_REPORT_EXPORT_CSV', 'Export CSV'));?></a>
	</form>

	<?php if (!$list->rows) { ?>
		<p class="cb-ossreport-empty"><?php echo hsc(KText::_('EC_SALES_LIST_EMPTY', 'No VAT-free deliveries to businesses in other EU countries in this period.'));?></p>
	<?php } else { ?>
		<table class="table cb-ossreport-table" data-cb-ecsl-rows>
			<thead>
				<tr>
					<th scope="col"><?php echo hsc(KText::_('EC_SALES_LIST_CSV_VAT_ID', 'Customer VAT ID'));?></th>
					<th scope="col"><?php echo hsc(KText::_('EC_SALES_LIST_CUSTOMER', 'Customer'));?></th>
					<th scope="col"><?php echo hsc(KText::_('EC_SALES_LIST_CSV_COUNTRY', 'Country'));?></th>
					<th scope="col" class="cb-ossreport-num"><?php echo hsc(KText::_('EC_SALES_LIST_CSV_AMOUNT', 'Amount (EUR)'));?></th>
					<th scope="col" class="cb-ossreport-num"><?php echo hsc(KText::_('EC_SALES_LIST_CSV_DOCUMENTS', 'Orders'));?></th>
					<th scope="col"><?php echo hsc(KText::_('EC_SALES_LIST_TYPE', 'Type'));?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($list->rows as $row) { ?>
					<tr data-vat-id="<?php echo hsc($row->vatId);?>"<?php echo !empty($row->unconfirmed) ? ' class="cb-ossreport-unconfirmed-row" data-unconfirmed' : '';?>>
						<td>
							<?php echo hsc($row->vatId);?>
							<?php if (!empty($row->unconfirmed)) { ?>
								<span class="badge text-bg-warning"><?php echo hsc(KText::_('EC_SALES_LIST_UNCONFIRMED_BADGE', 'Not confirmed'));?></span>
							<?php } ?>
						</td>
						<td data-customer><?php echo hsc($row->customer);?></td>
						<td><?php echo hsc($this->countryLabel($row->country));?></td>
						<td class="cb-ossreport-num" data-amount="<?php echo hsc(number_format($row->amount, 2, '.', ''));?>"><?php echo hsc($this->eur($row->amount));?></td>
						<td class="cb-ossreport-num"><?php echo (int) $row->documents;?></td>
						<td data-type="<?php echo hsc($row->type);?>"><?php echo hsc(ConfigboxTaxReport::ecSalesTypeLabel($row->type));?></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	<?php } ?>

	<?php $unconfirmedCount = count($list->unconfirmed); ?>
	<p class="form-text cb-ossreport-ecsl-scope" data-cb-ecsl-unconfirmed="<?php echo (int) $unconfirmedCount;?>">
		<?php if (!$unconfirmedCount) { ?>
			<?php echo hsc(KText::_('EC_SALES_LIST_ONLY_CONFIRMED', 'Only orders with a VAT ID confirmed by VIES.'));?>
		<?php } elseif (!$this->ecslWithUnconfirmed) { ?>
			<?php
			$text = ($unconfirmedCount === 1)
				? KText::_('EC_SALES_LIST_UNCONFIRMED_LEFT_OUT_ONE', 'Only orders with a VAT ID confirmed by VIES. 1 order with an unconfirmed VAT ID is left out – %sshow it%s.')
				: KText::_('EC_SALES_LIST_UNCONFIRMED_LEFT_OUT_MANY', 'Only orders with a VAT ID confirmed by VIES. %3$s orders with an unconfirmed VAT ID are left out – %1$sshow them%2$s.');
			echo sprintf(hsc($text), '<a href="'.hsc($this->link('', array('ecsl_unconfirmed' => 1))).'#cb-ecsl" data-cb-ecsl-unconfirmed-toggle>', '</a>', $unconfirmedCount);
			?>
		<?php } else { ?>
			<?php
			$text = KText::_('EC_SALES_LIST_UNCONFIRMED_SHOWN', 'Orders with an unconfirmed VAT ID are included and marked: %3$s. Check them before you file – %1$sleave them out%2$s.');
			$numbers = array();
			foreach ($list->unconfirmed as $doc) {
				$numbers[] = $doc->number.' ('.$doc->vatId.')';
			}
			echo sprintf(hsc($text), '<a href="'.hsc($this->link('', array('ecsl_unconfirmed' => 0))).'#cb-ecsl" data-cb-ecsl-unconfirmed-toggle>', '</a>', hsc(implode(', ', $numbers)));
			?>
		<?php } ?>
	</p>
	</div>
</section>
