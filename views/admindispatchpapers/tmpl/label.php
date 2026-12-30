<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The carrier's label of one parcel ($this->parcel), as large as the carrier made it: its barcodes must stay exact.
 *
 * @var $this ConfigboxViewAdmindispatchpapers
 */
$path = $this->getLabelPath($this->parcel['package']);
?>
<div class="label-picture">
	<?php if ($path !== '') { ?><img src="<?php echo hsc($path);?>" alt=""><?php } else { ?>
		<p><?php echo hsc(sprintf(KText::_('CBX_LABEL_LOST', 'The label %1$s of order %2$s is not here. Print it in your account with the carrier.'), $this->parcel['package']->trackingNumber, $this->parcel['order']->getNumber()));?></p>
	<?php } ?>
</div>
