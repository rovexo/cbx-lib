<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The builder's place on a shop page (configbox/builder fills it).
 *
 * @var $this ConfigboxViewBuilder
 */
?>
<div <?php echo $this->getViewAttributes();?> data-cb-builder
	data-page-type="<?php echo hsc($this->pageType);?>"
	data-product-id="<?php echo (int) $this->productId;?>"
	data-page-id="<?php echo (int) $this->pageId;?>"
	data-list-id="<?php echo (int) $this->listId;?>">
	<?php if (!KRequest::getInt('cb_preview', 0)) { ?>
		<div class="cb-builder-bar cb-builder-bar-loading" aria-hidden="true"></div>
	<?php } ?>
</div>
