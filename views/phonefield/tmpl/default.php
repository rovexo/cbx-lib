<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The phone number field. Keep both attribute lists: configbox/phonefield works with data-cb-phone on the frame
 * and .cb-phone-number on the input inside it. Everything around and between them is yours.
 *
 * @var $this ConfigboxViewPhonefield
 */
?>
<div<?php echo $this->renderAttributes($this->getFrameAttributes());?>><input<?php echo $this->renderAttributes($this->getInputAttributes());?> /></div>
