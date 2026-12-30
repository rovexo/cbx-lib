<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Booking the carrier to fetch the ticked parcels: first the price, then the booking.
 *
 * @var $this ConfigboxViewAdmindispatch
 */
$isAsked = KRequest::getString('pickup', '') === $this->group;
$isOffered = $isAsked && KRequest::getInt('offered', 0) === 1;
$price = $isOffered ? KRequest::getString('price', '') : '';
$currency = $isOffered ? KRequest::getString('currency', '') : '';
$panelId = 'cb-pickup-'.substr(md5($this->group), 0, 8);
$tomorrow = date('Y-m-d', strtotime('+1 weekday'));
?>
<div class="cb-dispatch-pickup" data-cb-dispatch-pickup>
	<button type="button" class="cb-disclosure" aria-expanded="<?php echo $isAsked ? 'true' : 'false';?>" aria-controls="<?php echo hsc($panelId);?>"><?php echo hsc(KText::_('CBX_PICKUP_BOOK_TITLE', 'Book a pick-up'));?></button>
	<div id="<?php echo hsc($panelId);?>"<?php echo $isAsked ? '' : ' hidden';?>>
		<div class="cb-dispatch-fields">
			<div><label class="form-label" for="<?php echo $panelId;?>-day"><?php echo hsc(KText::_('CBX_PICKUP_DAY', 'Day'));?></label><input class="form-control" type="date" id="<?php echo $panelId;?>-day" name="pickup_day" min="<?php echo date('Y-m-d');?>" value="<?php echo hsc($isAsked ? KRequest::getString('day', $tomorrow) : $tomorrow);?>" data-cb-pickup-field></div>
			<div><label class="form-label" for="<?php echo $panelId;?>-from"><?php echo hsc(KText::_('CBX_PICKUP_FROM', 'From'));?></label><input class="form-control" type="time" id="<?php echo $panelId;?>-from" name="pickup_from" value="<?php echo hsc($isAsked ? KRequest::getString('from', '14:00') : '14:00');?>" data-cb-pickup-field></div>
			<div><label class="form-label" for="<?php echo $panelId;?>-until"><?php echo hsc(KText::_('CBX_PICKUP_UNTIL', 'Until'));?></label><input class="form-control" type="time" id="<?php echo $panelId;?>-until" name="pickup_until" value="<?php echo hsc($isAsked ? KRequest::getString('until', '17:00') : '17:00');?>" data-cb-pickup-field></div>
			<?php if ($isOffered) { ?>
				<input type="hidden" name="pickup_price" value="<?php echo hsc($price);?>">
				<button type="submit" class="btn btn-primary" name="do" value="book" data-cb-dispatch-busy data-cb-pickup-book>
					<span class="cb-idle"><?php echo hsc(($price !== '') ? sprintf(KText::_('CBX_PICKUP_BOOK_FOR', 'Book for %s'), $this->texts->getMoney((float) $price, $currency)) : KText::_('CBX_PICKUP_BOOK', 'Book'));?></span>
					<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_LABELS_ASKING', 'Asking the carriers…'));?></span>
				</button>
			<?php } ?>
			<button type="submit" class="btn btn-outline-secondary" name="do" value="offer" data-cb-dispatch-busy data-cb-pickup-offer<?php echo $isOffered ? ' hidden' : '';?>>
				<span class="cb-idle"><?php echo hsc(KText::_('CBX_PICKUP_ASK', 'Ask for the price'));?></span>
				<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_LABELS_ASKING', 'Asking the carriers…'));?></span>
			</button>
		</div>
		<?php if ($isOffered && $price === '') { ?><p class="form-text"><?php echo hsc(KText::_('CBX_PICKUP_NO_PRICE', 'The carrier names no price beforehand. See your contract with it.'));?></p><?php } ?>
	</div>
</div>
