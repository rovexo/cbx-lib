<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What appears where the form was once a review is sent. configbox/reviews shows .cb-review-thanks.
 *
 * @var $this ConfigboxViewReviews
 */
?>
<?php // Always there, so screen readers announce what appears in it ?>
<div class="cb-review-sent" role="status" tabindex="-1">
	<div class="cb-card cb-review-thanks" hidden>
		<?php echo ConfigboxStorefrontIconHelper::get('check');?>
		<div>
			<p class="cb-title"><?php echo hsc(KText::_('REVIEW_THANKS_TITLE', 'Thank you for your review'));?></p>
			<p><?php echo hsc(KText::_('REVIEW_THANKS_TEXT', 'We read it first. It appears here as soon as it is approved.'));?></p>
		</div>
	</div>
</div>
