<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One review. Uses $this->review: the fields of ConfigboxModelReviews, wrapperClass (keep it: the script hides the reviews
 * beyond the first by it), ownFields, a store's own fields, and languageLabel, the name of its language where that is not
 * the page's ('' otherwise).
 *
 * @var $this ConfigboxViewReviews
 */
?>
<li data-review-id="<?php echo (int) $this->review->id;?>" class="cb-card cb-review <?php echo hsc($this->review->wrapperClass);?>">
	<div class="cb-review-head">
		<?php if ((float) $this->review->rating > 0) echo ConfigboxRatingsHelper::getRatingStarHtml($this->review->rating);?>
		<?php if (!empty($this->review->date_created)) { ?>
			<time class="cb-hint" datetime="<?php echo hsc(substr($this->review->date_created, 0, 10));?>"><?php echo hsc(KenedoTimeHelper::getFormatted($this->review->date_created, 'date'));?></time>
		<?php } ?>
		<?php if (!empty($this->review->languageLabel)) { ?>
			<span class="cb-badge cb-badge-quiet cb-review-language"><?php echo hsc($this->review->languageLabel);?></span>
		<?php } ?>
	</div>
	<p class="cb-review-text"<?php if (!empty($this->review->language_tag)) { ?> lang="<?php echo hsc($this->review->language_tag);?>"<?php } ?>><?php echo nl2br(hsc($this->review->comment));?></p>
	<?php if ($this->review->ownFields) { ?>
		<dl class="cb-review-fields">
			<?php foreach ($this->review->ownFields as $field) { ?>
				<div data-review-field="<?php echo hsc($field->name);?>">
					<dt><?php echo hsc($field->label);?></dt>
					<dd><?php echo nl2br(hsc($field->value));?></dd>
				</div>
			<?php } ?>
		</dl>
	<?php } ?>
	<p class="cb-review-name"><?php echo hsc($this->review->name);?></p>
</li>
