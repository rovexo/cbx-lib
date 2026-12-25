<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the EU's VIES service said about the customer's VAT ID (ConfigboxVatIdValidation), as a notice with a title:
 * - confirmed: "VAT ID … confirmed" (the reverse-charge note above the part says what that means for the tax),
 * - not valid / not a VAT ID of its country: a framed notice saying VAT is charged, with a link to the addresses,
 * - VIES not answering: VAT charged for now (or VAT-free on condition, under the store's policy "accept and flag").
 * Nothing when no check was needed for the order. An icon leads the notice (a warning sign for "not valid", an info
 * sign otherwise), as on the board.
 *
 * Uses $this->summaryVatIdCheck (ConfigboxVatIdValidation::describe(), or null), set by summary.php.
 *
 * @var $this ConfigboxViewCart
 */
$check = $this->summaryVatIdCheck;
if (!$check || $check->status === ConfigboxVatIdValidation::STATUS_UNSUPPORTED || ($check->status === ConfigboxVatIdValidation::STATUS_UNCHECKED && !$check->notVerified)) {
	return;
}
$addressesUrl = (KenedoPlatform::p()->isLoggedIn() && ConfigboxCommerce2Settings::isEnabled()) ? KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('addresses'), false) : '';

switch ($check->status) {
	case ConfigboxVatIdValidation::STATUS_VALID:
		$tone = 'confirmed';
		$title = sprintf(KText::_('VAT_ID_NOTICE_CONFIRMED_TITLE', 'VAT ID %s confirmed'), $check->vatId);
		$text = '';
		break;
	case ConfigboxVatIdValidation::STATUS_INVALID:
		$tone = 'rejected';
		$title = sprintf(KText::_('VAT_ID_NOTICE_REJECTED_TITLE', 'We could not confirm VAT ID %s'), $check->vatId);
		$text = KText::_('VAT_ID_NOTICE_REJECTED_TEXT', 'The EU register says this number is not valid, so we charge VAT.');
		break;
	case ConfigboxVatIdValidation::STATUS_BAD_INPUT:
		$tone = 'rejected';
		$title = sprintf(KText::_('VAT_ID_NOTICE_REJECTED_TITLE', 'We could not confirm VAT ID %s'), $check->vatId);
		$text = KText::_('VAT_ID_NOTICE_BAD_INPUT_TEXT', 'This is not the form of a VAT ID of its country, so we charge VAT. A VAT ID begins with the country code, for example DE123456789.');
		break;
	default:
		$tone = 'unavailable';
		$title = KText::_('VAT_ID_NOTICE_UNAVAILABLE_TITLE', 'We could not check your VAT ID just now');
		$text = $check->accepted
			? KText::_('VAT_ID_NOTICE_UNAVAILABLE_ACCEPTED_TEXT', 'The EU\'s VAT check service is not answering. The order is VAT-free on condition that your number is confirmed; we check it again shortly.')
			: KText::_('VAT_ID_NOTICE_UNAVAILABLE_TEXT', 'The EU\'s VAT check service is not answering. We charge VAT for now; once your number is confirmed we refund the VAT.');
}
?>
<div class="cb-notice cb-vat-id-notice cb-vat-id-notice-<?php echo hsc($tone);?><?php echo ($tone === 'rejected') ? ' cb-notice-danger' : '';?>" role="status" data-vat-id-status="<?php echo hsc($check->status);?>">
	<span class="cb-vat-id-notice-icon" aria-hidden="true">
		<?php if ($tone === 'rejected') { ?>
			<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 3l8 14H2z"/><path d="M10 8v4"/><path d="M10 14.6v.1"/></svg>
		<?php } else { ?>
			<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="10" r="7.5"/><path d="M10 9v5"/><path d="M10 6.2v.1"/></svg>
		<?php } ?>
	</span>
	<span class="cb-vat-id-notice-body">
		<strong class="cb-vat-id-notice-title"><?php echo hsc($title);?></strong>
		<?php if ($text !== '') { ?>
			<span class="cb-vat-id-notice-text"><?php echo hsc($text);?>
				<?php if ($tone === 'rejected' && $addressesUrl !== '') { ?>
					<a class="cb-link cb-vat-id-notice-link" href="<?php echo hsc($addressesUrl);?>"><?php echo hsc(KText::_('VAT_ID_NOTICE_CHECK_ADDRESS', 'Check the number in your billing address.'));?></a>
				<?php } ?>
			</span>
		<?php } ?>
	</span>
</div>
