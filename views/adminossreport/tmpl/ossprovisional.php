<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The notice of a provisional One-Stop Shop return (ConfigboxTaxReport::ossReport() ->provisional): the ECB has not
 * published the rate of the quarter's last day yet, so the currencies are converted at the latest rate, and the return
 * must not be filed. It turns final by itself once the rate is there - read from the ECB or entered by hand below.
 *
 * Hooks: [data-cb-oss-provisional-notice], its currencies [data-cb-oss-provisional-currencies].
 *
 * @var $this ConfigboxViewAdminossreport
 */
$report = $this->report;
if (empty($report->provisional)) {
	return;
}
?>
<div class="alert alert-warning cb-ossreport-provisional" role="alert" data-cb-oss-provisional-notice>
	<p class="cb-ossreport-provisional-heading"><strong><?php echo hsc(KText::_('OSS_PROVISIONAL_HEADING', 'Provisional – do not file this return yet'));?></strong></p>
	<p class="cb-ossreport-provisional-text"><?php echo hsc(sprintf(KText::_('OSS_PROVISIONAL_NOTICE', 'The ECB rate for %s is not available yet. Totals in other currencies are shown with the latest published rate and marked “provisional”:'), KenedoTimeHelper::getFormattedOnly($report->until.' 12:00:00', 'date')));?>
		<span data-cb-oss-provisional-currencies><?php echo hsc(ConfigboxTaxReport::provisionalCurrencies($report));?></span>.</p>
	<p class="cb-ossreport-provisional-final"><?php echo hsc(KText::_('OSS_PROVISIONAL_FINAL', 'The return is recalculated as soon as the rate is published, and is then final. Read the rates from the ECB below, or enter the rate by hand.'));?></p>
</div>
