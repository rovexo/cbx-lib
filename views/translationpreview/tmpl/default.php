<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The preview's place on a shop page (configbox/translationPreview fills it).
 *
 * @var $this ConfigboxViewTranslationpreview
 */
?>
<div <?php echo $this->getViewAttributes();?> data-cb-translation-preview
	data-product-id="<?php echo (int) $this->productId;?>"
	data-page-id="<?php echo (int) $this->pageId;?>"
	data-list-id="<?php echo (int) $this->listId;?>">
	<div class="cb-translation-bar is-loading" aria-hidden="true"></div>
</div>
