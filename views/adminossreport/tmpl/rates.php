<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The exchange rates the return converts with (a provisional one - the latest rate while the quarter's own is not
 * published - carries [data-provisional] and a badge), Read the ECB's rates (busy state while it runs: the module toggles
 * .cb-ossreport-running), and entering a rate by hand.
 *
 * @var $this ConfigboxViewAdminossreport
 */
$report = $this->report;
?>
<section class="card cb-ossreport-card cb-ossreport-rates" data-cb-oss-rates>
	<div class="card-body">
	<h3 class="cb-ossreport-subheading"><?php echo hsc(KText::_('OSS_REPORT_RATES_TITLE', 'Exchange rates'));?></h3>

	<?php if ($report->rates) { ?>
		<ul class="alert alert-info cb-ossreport-rate-list">
			<?php foreach ($report->rates as $rate) { ?>
				<li data-currency="<?php echo hsc($rate->currency);?>"<?php echo !empty($rate->provisional) ? ' data-provisional' : '';?>>
					<?php echo hsc(sprintf(KText::_('OSS_REPORT_RATE_USED', '1 EUR = %1$s %2$s (%3$s, %4$s)'), rtrim(rtrim(number_format($rate->rate, 6, '.', ''), '0'), '.'), $rate->currency, KenedoTimeHelper::getFormattedOnly($rate->date, 'date'),
						($rate->source === 'manual') ? KText::_('OSS_REPORT_RATE_SOURCE_MANUAL', 'entered by hand') : KText::_('OSS_REPORT_RATE_SOURCE_ECB', 'European Central Bank')));?>
					<?php if (!empty($rate->provisional)) { ?><span class="badge text-bg-warning cb-ossreport-provisional-badge"><?php echo hsc(KText::_('OSS_PROVISIONAL_ROW_BADGE', 'provisional'));?></span><?php } ?>
				</li>
			<?php } ?>
		</ul>
	<?php } else { ?>
		<p class="form-text"><?php echo hsc(KText::_('OSS_REPORT_RATES_NONE', 'All amounts of the quarter are in euro.'));?></p>
	<?php } ?>

	<div class="cb-ossreport-rate-actions">
		<form method="post" action="<?php echo hsc($this->link('fetchRates'));?>" class="cb-ossreport-fetch" data-cb-oss-fetch>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="history" value="<?php echo ($report->until < gmdate('Y-m-d', strtotime('-85 days'))) ? 1 : 0;?>">
			<button type="submit" class="btn btn-outline-secondary cb-ossreport-fetch-button">
				<span class="cb-ossreport-fetch-idle"><?php echo hsc(KText::_('ECB_RATES_FETCH', 'Read the rates from the ECB'));?></span>
				<span class="cb-ossreport-fetch-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('ECB_RATES_FETCHING', 'Reading the rates…'));?></span>
			</button>
		</form>

		<form method="post" action="<?php echo hsc($this->link('saveRate'));?>" class="cb-ossreport-manual" data-cb-oss-manual>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<span class="cb-ossreport-manual-label"><?php echo hsc(KText::_('ECB_RATE_MANUAL', 'Enter a rate by hand:'));?></span>
			<label class="visually-hidden" for="cb-ossreport-currency"><?php echo hsc(KText::_('ECB_RATE_MANUAL_CURRENCY', 'Currency'));?></label>
			<input class="form-control cb-ossreport-currency" type="text" name="currency" id="cb-ossreport-currency" maxlength="3" placeholder="USD" value="<?php echo hsc($report->missingRates ? $report->missingRates[0] : (!empty($report->provisionalRates) ? $report->provisionalRates[0]->currency : ''));?>">
			<label class="visually-hidden" for="cb-ossreport-rate-date"><?php echo hsc(KText::_('ECB_RATE_MANUAL_DATE', 'Day'));?></label>
			<input class="form-control cb-ossreport-rate-date" type="date" name="rate_date" id="cb-ossreport-rate-date" value="<?php echo hsc($report->until);?>">
			<label class="visually-hidden" for="cb-ossreport-rate"><?php echo hsc(KText::_('ECB_RATE_MANUAL_RATE', 'Units per euro'));?></label>
			<input class="form-control cb-ossreport-rate" type="text" inputmode="decimal" name="rate" id="cb-ossreport-rate" placeholder="1.08">
			<button type="submit" class="btn btn-outline-secondary"><?php echo hsc(KText::_('ECB_RATE_MANUAL_SAVE', 'Save the rate'));?></button>
		</form>
	</div>
	</div>
</section>
