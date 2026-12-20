<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCart */
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-card cb-cart-empty cart-not-found-notice">
		<p><?php echo KText::_('This cart does not exist.'); ?></p>
	</div>

</div>
