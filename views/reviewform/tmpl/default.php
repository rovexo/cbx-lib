<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The form for a review: stars, text, name. configbox/reviews checks and sends it; what the server has to say about a
 * field stands in the line under it (<id>_error), anything else under the buttons.
 *
 * Parts that can be overridden alone: rating (the stars) and field (one field of the store's own).
 *
 * @var $this ConfigboxViewReviewform
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<form class="cb-card cb-review-form" method="post" action="<?php echo hsc($this->formAction);?>" aria-labelledby="cb-review-form-title" novalidate>

		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="productId" value="<?php echo (int) $this->productId;?>" />

		<h3 class="cb-title cb-review-form-title" id="cb-review-form-title"><?php echo hsc(KText::_('Write a review'));?></h3>

		<?php $this->renderView('rating');?>

		<div class="cb-form-field">
			<label class="cb-label" for="review-comment"><?php echo hsc(KText::_('YOUR REVIEW', 'Your review'));?></label>
			<textarea class="cb-field" id="review-comment" name="comment" rows="5" maxlength="<?php echo ConfigboxModelReviews::COMMENT_MAX;?>" required data-required="1" data-message-missing="<?php echo hsc(KText::_('REVIEW_COMMENT_MISSING', 'Write a few words about the product.'));?>" aria-describedby="review-comment_error"><?php echo hsc($this->comment);?></textarea>
			<p class="cb-error-text" id="review-comment_error"></p>
		</div>

		<div class="cb-form-field">
			<label class="cb-label" for="review-name"><?php echo hsc(KText::_('REVIEW_NAME_LABEL', 'Name shown with the review'));?></label>
			<input class="cb-field" type="text" id="review-name" name="name" value="<?php echo hsc($this->name);?>" maxlength="<?php echo ConfigboxModelReviews::NAME_MAX;?>" autocomplete="name" required data-required="1" data-message-missing="<?php echo hsc(KText::_('REVIEW_NAME_MISSING', 'Enter a name for the review.'));?>" aria-describedby="review-name_error" />
			<p class="cb-error-text" id="review-name_error"></p>
		</div>

		<?php foreach ($this->ownFields as $field) {
			$this->field = $field;
			$this->renderView('field');
		} ?>

		<?php // Nobody sees this field; bots fill it in (ConfigboxModelReviews::HONEYPOT). ?>
		<div class="cb-review-trap" aria-hidden="true">
			<label for="review-trap"><?php echo hsc(KText::_('LOCATOR_TRAP', 'Leave this field empty'));?></label>
			<input type="text" id="review-trap" name="<?php echo hsc(ConfigboxModelReviews::HONEYPOT);?>" value="" tabindex="-1" autocomplete="off" />
		</div>

		<div class="cb-review-form-actions">
			<button type="submit" class="cb-btn cb-btn-primary">
				<span class="cb-btn-label-idle"><?php echo hsc(KText::_('REVIEW_SEND', 'Send review'));?></span>
				<span class="cb-btn-label-busy" aria-hidden="true" data-label="<?php echo hsc(KText::_('REVIEW_SENDING', 'Sending…'));?>"></span>
			</button>
			<button type="button" class="cb-link trigger-cancel-review"><?php echo hsc(KText::_('Cancel'));?></button>
		</div>

		<div class="cb-review-form-foot">
			<p class="cb-error-text cb-review-form-problem" role="alert" data-message-offline="<?php echo hsc(KText::_('REVIEW_FAILED', 'Your review could not be saved. Please try again later.'));?>"></p>
			<p class="cb-hint"><?php echo hsc(KText::_('REVIEW_FORM_NOTE', 'We read every review before it appears here.'));?></p>
		</div>

	</form>
</div>
