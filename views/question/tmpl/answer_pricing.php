<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuestion */
/**
 * UNREFERENCED. Nothing calls getViewOutput('answer_pricing') — each question type's default.php
 * inlines this markup instead. Kept in step with the presentation split so it is not stale, but
 * mind that it needs $answer and $answerPresentation from the CALLING template's scope, and
 * getViewOutput() includes a template with the VIEW's scope, not the caller's. Wiring it up as-is
 * would hand it undefined variables — pass what it needs explicitly, or inline it like the others.
 */
?>
<span class="answer-price-display">

	<span class="answer-price-wrapper" <?php echo ($answerPresentation->price == 0) ? 'style="display:none"':'';?>>
		<?php if ($answerPresentation->wasPrice != 0) { ?>
			<span class="answer-was-price answer-was-price-<?php echo intval($answer->id);?>"> <?php echo cbprice($answerPresentation->wasPrice);?></span>
		<?php } ?>
		<span class="answer-price answer-price-<?php echo intval($answer->id);?>"> <?php echo cbprice($answerPresentation->price);?></span>
		<span class="answer-price-label answer-price-label-<?php echo intval($answer->id);?>"><?php echo hsc($this->priceLabel);?></span>
	</span>

	<span class="answer-price-recurring-wrapper" <?php echo ($answerPresentation->priceRecurring == 0) ? 'style="display:none"':'';?>>
		<?php if ($answerPresentation->wasPriceRecurring != 0) { ?>
			<span class="answer-was-price-recurring answer-was-price-recurring-<?php echo intval($answer->id);?>"> <?php echo cbprice($answerPresentation->wasPriceRecurring);?></span>
		<?php } ?>
		<span class="answer-price-recurring answer-price-recurring-<?php echo intval($answer->id);?>"><?php echo cbprice($answerPresentation->priceRecurring);?></span>
		<span class="answer-price-recurring-label answer-price-recurring-label-<?php echo intval($answer->id);?>"><?php echo hsc($this->priceLabelRecurring);?></span>
	</span>

</span>
