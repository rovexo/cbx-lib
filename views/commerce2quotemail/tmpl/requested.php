<?php
defined('CB_VALID_ENTRY') or die();
/**
 * To the people who price quotes: a quote waits for their prices.
 * @var $this ConfigboxViewCommerce2Quotemail
 */
?>
<h2 style="margin:0 0 12px 0;font-size:20px;"><?php echo hsc($this->subject);?></h2>
<?php
$this->renderView('facts');
if ($this->lines) {
	$this->renderView('lines');
}
echo ConfigboxMailHelper::button($this->buttonUrl, $this->buttonLabel);
?>
<p style="margin:0;color:<?php echo $this->muted;?>;font-size:13px;"><?php echo hsc($this->footer);?></p>
