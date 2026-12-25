<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The store's withdrawal policy: the head (part legalpage/head), the text ($this->refundPolicy) and "How to withdraw"
 * (part 'howto').
 *
 * @var $this ConfigboxViewRefundpolicy
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<article class="cb-legal-page cb-legal-page-refundpolicy">
		<?php $this->renderPartOf('legalpage', 'head'); ?>
		<div class="cb-legal-text cb-legal-text-refundpolicy">
			<?php echo $this->refundPolicy;?>
		</div>
		<?php $this->renderView('howto'); ?>
	</article>
</div>
