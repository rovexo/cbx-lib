<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The legal side of a Commerce order in the back office: the customer's withdrawal from the contract, prominently, and
 * what was accepted when ordering - when, how (the checkout, an AI assistant, an integration), whether the box was
 * ticked, one row per text with what happened to it (shown, attached, linked) and a link to the kept version the
 * customer saw ($this->legalVersions), the words on the button they ordered with, and the notice for products made to
 * the customer's specification. The hash of the texts stays in the record (API, privacy export), not on the page - the
 * version links say the same in words. The
 * withdrawal policy and the model form are listed for a consumer's order only ($this->legalIsConsumer).
 *
 * The withdrawal is part `withdrawal` (with its actions; "Record a withdrawal by hand" is part `withdrawal_record`).
 * Uses $this->withdrawal (ConfigboxWithdrawal), $this->withdrawalCard, $this->legalAcceptance (ConfigboxLegalAcceptance),
 * $this->madeToSpecTitles. Nothing for an order without any of them.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$acceptance = $this->legalAcceptance;
if (!$acceptance && !$this->withdrawal && !$this->withdrawalCard) {
	return;
}
$channels = array(
	'storefront' => KText::_('LEGAL_CHANNEL_STOREFRONT', 'Checkout'),
	'classic'    => KText::_('LEGAL_CHANNEL_CLASSIC', 'Classic checkout'),
	'agent'      => KText::_('LEGAL_CHANNEL_AGENT', 'AI assistant, for the customer'),
	'api'        => KText::_('LEGAL_CHANNEL_API', 'Integration'),
);
?>
<?php $this->renderView('withdrawal');?>
<?php if ($acceptance) {
	// One row per text: what happened to it, and the kept version the customer saw
	$rows = array();
	$versionLink = function($key) {
		if (empty($this->legalVersions[$key])) {
			return '';
		}
		$version = $this->legalVersions[$key];
		return '<a class="cb-order-legal-version-link" href="'.hsc($version->url).'" target="_blank" rel="noopener">'.hsc(sprintf(KText::_('LEGAL_ADMIN_VIEW_VERSION', 'view the version of %s'), $version->date)).'</a>';
	};
	$labels = ConfigboxLegalTextVersions::getTextLabels();
	$privacyLabel = KText::_('LEGAL_LINK_PRIVACY', 'Privacy policy');

	$rows['terms'] = array(
		KText::_('LEGAL_ADMIN_ACCEPTED', 'Terms accepted'),
		hsc(((int) $acceptance->accepted === 1) ? KenedoTimeHelper::getFormatted($acceptance->accepted_at, '') : KText::_('LEGAL_ADMIN_NOT_ASKED', 'Not asked'))
			.' · '.hsc(isset($channels[$acceptance->channel]) ? $channels[$acceptance->channel] : $acceptance->channel),
	);
	if ($this->legalIsConsumer) {
		foreach (array('withdrawal' => KText::_('LEGAL_ADMIN_SHOWN_ATTACHED', 'Shown and attached'), 'withdrawalform' => KText::_('LEGAL_ADMIN_ATTACHED', 'Attached')) as $key => $status) {
			if (!empty($this->legalVersions[$key])) {
				$rows[$key] = array($labels[$key], hsc($status));
			}
		}
	}
	if (!empty($acceptance->privacy_url)) {
		$rows['privacy'] = array($privacyLabel, hsc(KText::_('LEGAL_ADMIN_LINKED', 'Linked')).' · <a class="cb-order-legal-privacy-url" href="'.hsc($acceptance->privacy_url).'" target="_blank" rel="noopener">'.hsc(KText::_('LEGAL_ADMIN_PRIVACY_EXTERNAL', 'the page linked at the time')).'</a>');
	}
	elseif (!empty($this->legalVersions['privacy'])) {
		$rows['privacy'] = array($privacyLabel, hsc(KText::_('LEGAL_ADMIN_LINKED', 'Linked')));
	}
	if (!empty($this->legalVersions['deliveryinfo'])) {
		$rows['deliveryinfo'] = array($labels['deliveryinfo'], hsc(KText::_('LEGAL_ADMIN_LINKED', 'Linked')));
	}
	if (!empty($acceptance->order_button)) {
		$rows['orderbutton'] = array(KText::_('LEGAL_ADMIN_ORDER_BUTTON', 'Order button'), hsc(sprintf(KText::_('LEGAL_ADMIN_ORDER_BUTTON_WORDS', '“%s”'), $acceptance->order_button)));
	}
	if ($this->madeToSpecTitles) {
		$rows['madetospec'] = array(KText::_('LEGAL_ADMIN_MADE_TO_SPEC', 'Told: no right of withdrawal (made to specification)'), hsc(implode(', ', $this->madeToSpecTitles)));
	}
	?>
	<div class="cb-order-legal mb-3">
		<h3 class="h6 cb-order-legal-title"><?php echo hsc(KText::_('LEGAL_ADMIN_TITLE', 'Legal acceptance'));?></h3>
		<dl class="row mb-1 cb-order-legal-rows">
			<?php foreach ($rows as $key => $row) {
				$link = $versionLink($key); ?>
				<dt class="col-sm-4 fw-normal text-body-secondary cb-order-legal-label"><?php echo hsc($row[0]);?></dt>
				<dd class="col-sm-8 cb-order-legal-<?php echo hsc($key);?><?php echo ($key === 'terms') ? ' cb-order-legal-accepted' : '';?><?php echo ($key === 'madetospec') ? ' cb-order-legal-made-to-spec' : '';?>"><?php echo $row[1];?><?php echo ($link !== '') ? ' · '.$link : '';?></dd>
			<?php } ?>
		</dl>
	</div>
<?php } ?>
