<?php
defined('CB_VALID_ENTRY') or die();
/**
 * To the person who asked for the quote: the store declined it ($this->kind "declined") or sent it back for changes
 * ("returned"), with the store's message.
 * @var $this ConfigboxViewCommerce2Quotemail
 */
?>
<h2 style="margin:0 0 12px 0;font-size:20px;"><?php echo hsc($this->subject);?></h2>
<p style="margin:0 0 12px 0;"><?php echo hsc($this->intro);?></p>
<div style="margin:0 0 16px 0;padding:12px 16px;border-left:4px solid <?php echo $this->accent;?>;background:#F3F4EF;"><?php echo nl2br(hsc($this->storeMessage));?></div>
<p style="margin:0 0 20px 0;"><?php echo hsc($this->nextText);?></p>
<?php
echo ConfigboxMailHelper::button($this->buttonUrl, $this->buttonLabel, '0');
