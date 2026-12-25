<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The store's delivery information: the head (part legalpage/head) and the text ($this->deliveryInfo).
 *
 * @var $this ConfigboxViewDeliveryinfo
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<article class="cb-legal-page cb-legal-page-deliveryinfo">
		<?php $this->renderPartOf('legalpage', 'head'); ?>
		<div class="cb-legal-text cb-legal-text-deliveryinfo">
			<?php echo $this->deliveryInfo;?>
		</div>
	</article>
</div>
