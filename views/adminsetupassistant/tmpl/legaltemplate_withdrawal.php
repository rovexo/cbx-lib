<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Our template of a withdrawal policy after the EU model, with the store's address filled in. The store's adviser checks it.
 *
 * The legal step's editor dialog inserts it into the open language tab ("Start from"). Override it in the
 * customization folder (templates/adminsetupassistant/legaltemplate_withdrawal.php) to start from your own wording; a part
 * legaltemplate_<key> for another text adds a template for that one (ConfigboxSetupLegalTexts::getTemplateHtml()).
 *
 * The figures are data, never words of the text: the period is the store's setting (withdrawal_period_days, from the
 * delivery or the order: withdrawal_period_start), the refund deadline the law of the store's country
 * (ConfigboxComplianceRules::getWithdrawalTerms() - without a figure there, the text names none). Both are in
 * $this->legalTemplate (withdrawalDays, withdrawalStart, refundDays).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$t = $this->legalTemplate;
$fill = '<mark>'.hsc(KText::_('SETUP_LEGAL_FILL_IN', '[fill in]')).'</mark>';
?>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_WD_RIGHT', 'Right of withdrawal');?></h3>
<p><?php echo hsc(($t['withdrawalStart'] === ConfigboxWithdrawal::START_ORDER)
	? sprintf(KText::_('SETUP_LEGAL_TPL_WD_RIGHT_ORDER', 'You have the right to withdraw from this contract within %1$s days without giving any reason. The period ends %1$s days after the day the contract was concluded.'), $t['withdrawalDays'])
	: sprintf(KText::_('SETUP_LEGAL_TPL_WD_RIGHT_DELIVERY', 'You have the right to withdraw from this contract within %1$s days without giving any reason. The period ends %1$s days after the day on which you, or a person you name, took possession of the goods.'), $t['withdrawalDays']));?></p>
<p><?php echo hsc(sprintf(KText::_('SETUP_LEGAL_TPL_WD_HOW', 'To withdraw, tell us – %1$s, %2$s – of your decision by a clear statement, for example by e-mail. You may use the model withdrawal form, but you do not have to.'), $t['storeName'], trim($t['address'].($t['email'] !== '' ? ', '.$t['email'] : ''), ', ')));?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_WD_EFFECTS', 'Effects of withdrawal');?></h3>
<p><?php echo hsc(($t['refundDays'] !== null)
	? sprintf(KText::_('SETUP_LEGAL_TPL_WD_EFFECTS_DAYS', 'We refund all payments we received from you, including the standard delivery costs, within %s days of the day we learn of your withdrawal.'), $t['refundDays'])
	: KText::_('SETUP_LEGAL_TPL_WD_EFFECTS_PROMPTLY', 'We refund all payments we received from you, including the standard delivery costs, without undue delay after we learn of your withdrawal.'));?></p>
<h3><?php echo KText::_('SETUP_LEGAL_TPL_WD_EXCEPTION', 'Products made to your specification');?></h3>
<p><?php echo KText::_('SETUP_LEGAL_TPL_WD_EXCEPTION_TEXT', 'There is no right of withdrawal for goods made to your specification or clearly personalised.');?></p>
