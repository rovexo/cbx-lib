<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Our template of an imprint (legal notice): the seller details the store entered in Store information, and the places
 * to fill in. The texts here are headings and labels only; every fact - name, address, register, VAT ID, managing
 * director - comes from the store's data ($this->legalTemplate), what is not entered is marked to fill in. What a
 * country asks for beyond that is left to the store and its adviser.
 *
 * The legal step's editor dialog inserts it into the open language tab ("Start from"). Override it in the
 * customization folder (templates/adminsetupassistant/legaltemplate_imprint.php) to start from your own wording.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$t = $this->legalTemplate;
$fill = '<mark>'.hsc(KText::_('SETUP_LEGAL_FILL_IN', '[fill in]')).'</mark>';
$or = function($value) use ($fill) {
	return (trim((string) $value) !== '') ? hsc(trim((string) $value)) : $fill;
};
?>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_IMPRINT_PROVIDER', 'Provider of this website');?></h3>
<p><?php echo $or($t['storeName']);?><br /><?php echo $or($t['address']);?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_IMPRINT_CONTACT', 'Contact');?></h3>
<p>
	<?php echo hsc(KText::_('ORDER_MAIL_SELLER_PHONE', 'Phone'));?>: <?php echo $or($t['phone']);?><br />
	<?php echo hsc(KText::_('ORDER_MAIL_SELLER_EMAIL', 'E-mail'));?>: <?php echo $or($t['email']);?>
</p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_IMPRINT_REPRESENTED', 'Represented by');?></h3>
<p><?php echo $or($t['managingDirector']);?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_IMPRINT_REGISTER', 'Register entry');?></h3>
<p><?php echo $or($t['companyRegister']);?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_IMPRINT_TAX', 'Tax identification');?></h3>
<p>
	<?php echo hsc(KText::_('ORDER_MAIL_SELLER_VAT', 'VAT ID'));?>: <?php echo $or($t['vatId']);?>
	<?php if ($t['taxNumber'] !== '') { ?><br /><?php echo hsc(KText::_('SETUP_LEGAL_TPL_IMPRINT_TAX_NUMBER', 'Tax number'));?>: <?php echo hsc($t['taxNumber']);?><?php } ?>
</p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_IMPRINT_MORE', 'Further details');?></h3>
<p><mark>[<?php echo hsc(KText::_('SETUP_LEGAL_TPL_IMPRINT_MORE_HINT', 'fill in where it applies to your business: a supervisory authority, a professional chamber, the person responsible for the content'));?>]</mark></p>
