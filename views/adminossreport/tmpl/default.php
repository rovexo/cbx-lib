<?php
defined('CB_VALID_ENTRY') or die();
/**
 * VAT reports. The parts: threshold (where the store stands against the EUR 10,000), oss (the One-Stop Shop return of
 * the quarter), rates (the exchange rates it converts with), ecsaleslist (the EC Sales List).
 *
 * @var $this ConfigboxViewAdminossreport
 */
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc(KText::_('OSS_REPORT_TITLE', 'VAT reports'));?></h1>
	</div>

	<div class="cb-after-title cb-ossreport-intro">
		<?php echo hsc(KText::_('OSS_REPORT_INTRO', 'The figures for your VAT returns: the One-Stop Shop (OSS) return of a quarter – sales to private customers in other EU countries, taxed at their rates – and the EC Sales List of the VAT-free deliveries to businesses in other EU countries. Check them against your bookkeeping before you file.'));?>
	</div>

	<?php $this->renderView('threshold');?>

	<?php $this->renderView('oss');?>

	<?php $this->renderView('rates');?>

	<?php $this->renderView('ecsaleslist');?>

</div>
