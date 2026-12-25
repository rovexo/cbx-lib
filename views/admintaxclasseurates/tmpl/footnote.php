<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Which CBX version shipped the rates and when they were read ($this->shippedVersion, $this->shippedDate), and how an
 * override works.
 *
 * @var $this ConfigboxViewAdmintaxclasseurates
 */
?>
<p class="form-text cb-taxclass-eurates-footnote" data-cb-eurates-footnote>
	<?php if ($this->shippedDate !== '' && $this->shippedVersion !== '') { ?>
		<?php echo hsc(sprintf(KText::_('TAX_CLASS_EU_RATES_FOOTNOTE_VERSIONED', 'Rates as shipped with CBX %1$s, as of %2$s. Edit a rate to override it for this class; clear the field to go back to the shipped rate.'), $this->shippedVersion, $this->shippedDate));?>
	<?php } elseif ($this->shippedDate !== '') { ?>
		<?php echo hsc(sprintf(KText::_('TAX_CLASS_EU_RATES_FOOTNOTE_DATED', 'Rates as shipped with CBX, as of %s. Edit a rate to override it for this class; clear the field to go back to the shipped rate.'), $this->shippedDate));?>
	<?php } else { ?>
		<?php echo hsc(KText::_('TAX_CLASS_EU_RATES_FOOTNOTE', 'Rates as shipped with CBX. Edit a rate to override it for this class; clear the field to go back to the shipped rate.'));?>
	<?php } ?>
	<a href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=admineuvatrates', false));?>"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_ALL_RATES', 'See all rates and their dates'));?></a>
</p>
