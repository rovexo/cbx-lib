<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The review's Delivery row, between "Bill to" and "Payment" - only where the store offers delivery methods in the
 * checkout: the chosen method and its price ("Pallet freight, kerbside · € 106.80"), or where to choose. The page's
 * script keeps it in step ([data-review="delivery"]); for a pick-up it turns the row "Ship to" into "Pick-up at"
 * with the pick-up address.
 */
if (!$this->deliveryOn) {
	return;
}
?>
				<tr class="commerce2-review-row cbx-review-delivery">
					<th scope="row"><?php echo hsc(KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'));?></th>
					<td data-review="delivery"><?php echo hsc($this->getDeliveryReviewText());?></td>
				</tr>
