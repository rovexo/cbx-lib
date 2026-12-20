<?php
defined('CB_VALID_ENTRY') or die();
/**
 * To the person who asked for the quote: its prices are set.
 * @var $this ConfigboxViewCommerce2Quotemail
 */
?>
<h2 style="margin:0 0 12px 0;font-size:20px;"><?php echo hsc($this->subject);?></h2>
<p style="margin:0 0 12px 0;"><?php echo hsc($this->intro);?></p>
<?php
$this->renderView('facts');
echo ConfigboxMailHelper::button($this->buttonUrl, $this->buttonLabel, '0');
