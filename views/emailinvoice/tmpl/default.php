<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewEmailinvoice */
?>

<p><?php echo hsc(ConfigboxUserHelper::getGreeting('EMAIL_INVOICE_SALUTATION', $this->orderRecord->orderAddress->billing_first_name, $this->orderRecord->orderAddress->billing_last_name, $this->orderRecord->orderAddress->billing_salutation));?></p>
<p><?php echo KText::_('EMAIL_INVOICE_TEXT');?></p>

