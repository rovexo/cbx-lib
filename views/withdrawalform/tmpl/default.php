<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewWithdrawalform
 *
 * The page: the head (part legalpage/head - "Legal", the heading, Print with [data-cb-print], configbox/legalpages) and
 * the form in its frame - the store's own ($this->ownForm) or the statutory one (part 'statutory').
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<article class="cb-legal-page cb-legal-page-withdrawalform">
		<?php $this->renderPartOf('legalpage', 'head'); ?>
		<div class="cb-legal-text cb-legal-text-withdrawalform">
			<?php
			if ($this->ownForm !== '') {
				echo $this->ownForm;
			}
			else {
				$this->renderView('statutory');
			}
			?>
		</div>
	</article>
</div>
