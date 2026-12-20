<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The quote's facts as a small table: who asked, or the totals and the validity ($this->facts).
 * @var $this ConfigboxViewCommerce2Quotemail
 */
?>
<table role="presentation" style="border-collapse:collapse;margin:0 0 <?php echo ($this->kind === 'requested') ? '16px' : '20px';?> 0;">
	<?php foreach ($this->facts as $label => $value) { ?>
		<tr><td style="padding:4px 16px 4px 0;color:<?php echo $this->muted;?>;vertical-align:top;"><?php echo hsc($label);?></td><td style="padding:4px 0;font-weight:600;"><?php echo hsc($value);?></td></tr>
	<?php } ?>
</table>
