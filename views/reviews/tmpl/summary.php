<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The card beside the reviews: average, bars and "Write a review"; without reviews the invitation to write the first.
 * Uses $this->reviews, count, average, bars, canAddReview, urlForm and checkNote.
 *
 * @var $this ConfigboxViewReviews
 */
?>
<div class="cb-card cb-reviews-summary">

	<?php if ($this->reviews) { ?>

		<?php if ($this->average !== NULL) { ?>
			<div class="cb-reviews-score">
				<span class="cb-reviews-average" aria-hidden="true"><?php echo hsc(ConfigboxRatingsHelper::getAverageText($this->average));?></span>
				<div>
					<?php echo ConfigboxRatingsHelper::getRatingStarHtml($this->average);?>
					<p class="cb-hint"><?php echo hsc(ConfigboxRatingsHelper::getCountText($this->count));?></p>
				</div>
			</div>
		<?php } else { ?>
			<p class="cb-hint"><?php echo hsc(ConfigboxRatingsHelper::getCountText($this->count));?></p>
		<?php } ?>

		<?php if ($this->bars) { ?>
			<ul class="cb-reviews-bars">
				<?php foreach ($this->bars as $bar) { ?>
					<li>
						<span class="visually-hidden"><?php echo hsc(ConfigboxRatingsHelper::getStarsText($bar['stars']).', '.ConfigboxRatingsHelper::getCountText($bar['count']));?></span>
						<span class="cb-reviews-bar-stars" aria-hidden="true"><?php echo $bar['stars'].ConfigboxRatingsHelper::getStarSvg(1);?></span>
						<span class="cb-reviews-bar" aria-hidden="true"><span style="--cb-share:<?php echo (int) $bar['percent'];?>%"></span></span>
						<span class="cb-reviews-bar-count" aria-hidden="true"><?php echo (int) $bar['count'];?></span>
					</li>
				<?php } ?>
			</ul>
		<?php } ?>

		<?php if ($this->canAddReview) { ?>
			<a class="cb-btn cb-btn-outline cb-btn-block trigger-show-review-form" href="<?php echo hsc($this->urlForm);?>"><?php echo hsc(KText::_('Write a review'));?></a>
		<?php } ?>

		<p class="cb-hint cb-reviews-note"><?php echo hsc($this->checkNote);?></p>

	<?php } else { ?>

		<div aria-hidden="true"><?php echo ConfigboxRatingsHelper::getRatingStarHtml(0);?></div>
		<div>
			<p class="cb-title"><?php echo hsc(KText::_('REVIEWS_NONE_TITLE', 'No reviews yet'));?></p>
			<p class="cb-reviews-none-text"><?php echo hsc(KText::_('REVIEWS_NONE_TEXT', 'Do you have this product? Tell others what it is like.'));?></p>
		</div>
		<?php if ($this->canAddReview) { ?>
			<a class="cb-btn cb-btn-outline trigger-show-review-form" href="<?php echo hsc($this->urlForm);?>"><?php echo hsc(KText::_('REVIEW_WRITE_FIRST', 'Write the first review'));?></a>
		<?php } ?>

	<?php } ?>

</div>
