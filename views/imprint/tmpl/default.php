<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The store's imprint: the head (part legalpage/head) and the text ($this->imprint).
 *
 * @var $this ConfigboxViewImprint
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<article class="cb-legal-page cb-legal-page-imprint">
		<?php $this->renderPartOf('legalpage', 'head'); ?>
		<div class="cb-legal-text cb-legal-text-imprint">
			<?php echo $this->imprint;?>
		</div>
	</article>
</div>
