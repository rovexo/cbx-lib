<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The reviews (each one the template 'review') and the button that shows the rest of them.
 * Uses $this->reviews, count and countVisibleReviewsInitial.
 *
 * @var $this ConfigboxViewReviews
 */
?>
<ul class="review-list" id="cb-review-list">
	<?php foreach ($this->reviews as $review) { ?>
		<?php
		$this->review = $review;
		$this->renderView('review');
		?>
	<?php } ?>
</ul>

<?php if ($this->count > $this->countVisibleReviewsInitial) { ?>
	<button type="button" class="cb-btn cb-btn-outline cb-disclosure-inline trigger-toggle-all-reviews" aria-expanded="false" aria-controls="cb-review-list" data-text-less="<?php echo hsc(KText::_('REVIEWS_SHOW_FEWER', 'Show fewer reviews'));?>"><?php echo hsc(sprintf(KText::_('REVIEWS_SHOW_ALL', 'Show all %s reviews'), $this->count));?></button>
<?php } ?>
