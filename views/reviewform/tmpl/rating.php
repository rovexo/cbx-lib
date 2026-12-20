<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The stars: five radio buttons named rating. Their message belongs to the first, so its id has to be the message's
 * without "_error". Uses $this->ratingWords and $this->rating.
 *
 * @var $this ConfigboxViewReviewform
 */
?>
<fieldset class="cb-form-field cb-rating-input" aria-describedby="review-rating_error">
	<legend class="cb-label"><?php echo hsc(KText::_('REVIEW_RATING_LABEL', 'Your rating'));?></legend>
	<div class="cb-rating-row">
		<div class="cb-rating-options">
			<?php foreach ($this->ratingWords as $stars => $word) { ?>
				<label>
					<input type="radio" id="review-rating<?php if ($stars > 1) echo '-'.$stars;?>" name="rating" value="<?php echo $stars;?>" aria-label="<?php echo hsc(ConfigboxRatingsHelper::getStarsText($stars).', '.$word);?>"<?php if ($this->rating === $stars) echo ' checked';?> required data-required="1" data-message-missing="<?php echo hsc(KText::_('REVIEW_RATING_MISSING', 'Choose one to five stars.'));?>" />
					<?php echo ConfigboxRatingsHelper::getStarSvg(1);?>
				</label>
			<?php } ?>
		</div>
		<?php // The radio buttons say the word themselves; this shows it. All words share one place, so it keeps its width. ?>
		<div class="cb-rating-words" aria-hidden="true">
			<span data-stars="0"><?php echo hsc(KText::_('REVIEW_RATING_CHOOSE', 'Choose a rating'));?></span>
			<?php foreach ($this->ratingWords as $stars => $word) { ?>
				<span data-stars="<?php echo $stars;?>"><?php echo hsc($word);?></span>
			<?php } ?>
		</div>
	</div>
	<p class="cb-error-text" id="review-rating_error"></p>
</fieldset>
