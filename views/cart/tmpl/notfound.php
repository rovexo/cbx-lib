<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCart */
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cart-not-found-notice">
		<p><?php echo KText::_('This cart does not exist.'); ?></p>
	</div>

</div>
