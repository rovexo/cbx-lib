<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The store's accessibility statement: the head (part legalpage/head) and the text ($this->statement).
 *
 * @var $this ConfigboxViewAccessibilitystatement
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<article class="cb-legal-page cb-legal-page-accessibility">
		<?php $this->renderPartOf('legalpage', 'head'); ?>
		<div class="cb-legal-text cb-legal-text-accessibility">
			<?php echo $this->statement;?>
		</div>
	</article>
</div>
