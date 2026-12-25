<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The store's terms and conditions: the head (part legalpage/head) and the text ($this->terms).
 *
 * @var $this ConfigboxViewTerms
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<article class="cb-legal-page cb-legal-page-terms">
		<?php $this->renderPartOf('legalpage', 'head'); ?>
		<div class="cb-legal-text cb-legal-text-terms">
			<?php echo $this->terms;?>
		</div>
	</article>
</div>
