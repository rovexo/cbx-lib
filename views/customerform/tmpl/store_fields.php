<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The fields the store has added to the customer, each in a row of its own, in the order of their positionForm. To set
 * two beside each other, override this part and put both into one .customer-form-row.
 *
 * @var $this ConfigboxViewCustomerform
 */
foreach ($this->storeFields as $property) { ?>
	<div class="customer-form-row">
		<?php echo $this->getStoreFieldHtml($property);?>
	</div>
<?php }
