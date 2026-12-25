<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The EU rates of a tax class. Parts: filters, table (with row), footnote.
 *
 * @var $this ConfigboxViewAdmintaxclasseurates
 */
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_TITLE', 'EU rates of a tax class'));?></h1>
	</div>

	<div class="cb-after-title">
		<?php echo hsc(KText::_('TAX_CLASS_EU_RATES_INTRO', 'For deliveries to EU countries a tax class charges the rate it uses below, as shipped with CBX for every member state. Where you know better, enter the class\'s own rate for a country.'));?>
	</div>

	<section class="cb-taxclass-eurates" data-cb-taxclass-eurates data-class-id="<?php echo (int) $this->classId;?>">
		<div class="cb-taxclass-eurates-body">
			<?php if (!$this->classes) { ?>
				<p class="cb-taxclass-eurates-empty"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_NO_CLASS', 'There is no tax class yet.'));?></p>
			<?php } else { ?>
				<?php $this->renderView('filters');?>
				<?php $this->renderView('table');?>
				<?php $this->renderView('footnote');?>
			<?php } ?>
		</div>
	</section>

</div>
