<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A product's reviews: on the left the average with "Write a review", beside it the reviews - three, the rest behind
 * "Show all". The form opens above them (configbox/reviews; without JavaScript the link's #write-review opens it).
 *
 * Parts that can be overridden alone: summary, list, review, thanks.
 *
 * @var $this ConfigboxViewReviews
 */
$headingTag = $this->isPartOfProductPage ? 'h2' : 'h1';
?>
<div <?php echo $this->getViewAttributes();?>>
<section class="cb-reviews<?php echo $this->reviews ? '' : ' is-empty';?>" id="reviews" aria-labelledby="cb-reviews-title">

	<<?php echo $headingTag;?> class="cb-reviews-title" id="cb-reviews-title" tabindex="-1"><?php echo hsc($this->isPartOfProductPage ? KText::_('Reviews') : sprintf(KText::_('REVIEWS_PAGE_TITLE', 'Reviews of %s'), $this->product->title));?></<?php echo $headingTag;?>>

	<div class="cb-reviews-grid">

		<?php $this->renderView('summary');?>

		<div class="cb-reviews-main">

			<?php if ($this->canAddReview) { ?>

				<div class="wrapper-review-form<?php echo $this->formIsOpen ? ' is-open' : '';?>" id="write-review"><?php echo $this->formHtml;?></div>

				<?php $this->renderView('thanks');?>

			<?php } ?>

			<?php if ($this->reviews) { ?>

				<?php $this->renderView('list');?>

				<p class="cb-hint cb-reviews-note-below"><?php echo hsc($this->checkNote);?></p>

			<?php } ?>

		</div>

	</div>

</section>
</div>
