<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What a list says where it is empty: one sentence and, where the store has a product list, the way there. Reads
 * $this->emptyClass (the hook class of the list's empty state) and $this->emptyText.
 *
 * @var $this ConfigboxViewCommerce2customer
 */
?>
	<div class="c2p-empty c2p-empty-next <?php echo hsc($this->emptyClass);?>">
		<p><?php echo hsc($this->emptyText);?></p>
		<?php if ($this->urlProducts !== '') { ?>
			<a class="cb-btn cb-btn-outline" href="<?php echo hsc($this->urlProducts);?>"><?php echo KText::_('COMMERCE2_PARTNER_NEW_QUOTE', 'Configure a product');?></a>
		<?php } ?>
	</div>
