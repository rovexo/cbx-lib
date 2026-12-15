<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyQuotepricers
 *
 * The people who price quotes: a list of accounts with Add (any account of the site, searchable) and
 * Remove - the same list as Settings › Approvals (accountlist.php).
 */

$name = $this->propertyName;
?>
<div class="cb-quote-pricers">
	<input type="hidden" name="<?php echo hsc($name.'_sent');?>" value="1" />
	<?php
	$accountListIds = ConfigboxQuotePricing::getAccountIds();
	$accountListInput = $name.'[]';
	$accountListLabel = KText::_('QUOTE_PRICERS_LABEL', 'People who price quotes');
	$accountListEmpty = KText::_('QUOTE_PRICERS_NOBODY_YET', 'Nobody yet. Add the people who price quotes.');
	$accountListDomId = 'cb-'.$name;
	include __DIR__.'/accountlist.php';
	?>
	<div class="form-text"><?php echo KText::_('QUOTE_PRICERS_HINT_ACCOUNTS', 'Everybody listed can price quotes and gets an e-mail with a button to the quote; whoever releases the prices first decides. Changes count once you save.');?></div>
</div>
