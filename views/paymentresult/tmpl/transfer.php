<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewPaymentresult
 *
 * How to transfer the money: $this->instructions as the provider wrote them when the order was placed (kind, headline,
 * lines, reference; for a Swiss QR bill also creditor, amount, currency, qrPayload), $this->qrSvg the drawn code.
 * A button .cb-copy-btn copies its data-copy. The IBAN shows in groups of four and is copied without spaces; the amount
 * shows as amounts do everywhere in the store (cbdocprice) and is copied as the bank form wants it (119.00).
 */

/** A transfer detail with its copy button. $class goes to the figure's cell; $copy is what the button copies, if not $value. */
$transferRow = function($label, $value, $class = '', $copy = null) {
	?>
	<tr>
		<th scope="row"><?php echo hsc($label);?></th>
		<td<?php echo $class ? ' class="'.$class.'"' : '';?>><?php echo hsc($value);?></td>
		<td class="cbx-transfer-copy"><button type="button" class="cb-link cb-copy-btn" data-copy="<?php echo hsc($copy === null ? $value : $copy);?>" aria-label="<?php echo hsc(KText::_('PAYMENTS_RESULT_COPY', 'Copy').' - '.$label);?>"><span class="cb-copy-idle"><?php echo KText::_('PAYMENTS_RESULT_COPY', 'Copy');?></span><span class="cb-copy-done" aria-hidden="true"><?php echo KText::_('PAYMENTS_RESULT_COPIED', 'Copied');?></span></button></td>
	</tr>
	<?php
};
?>
<div class="cbx-transfer-instructions">

	<?php if ($this->qrSvg !== '') { ?>
		<?php /* Our own renderer's output from our own payload — raw on purpose; the
		         data-payload attribute is what integrations and the E2E read. */ ?>
		<div class="cbx-transfer-qr" data-payload="<?php echo hsc($this->instructions['qrPayload']);?>"><?php echo $this->qrSvg;?></div>
	<?php } ?>

	<div class="cbx-transfer-details">
		<h2 class="cbx-transfer-headline"><?php echo hsc($this->instructions['headline'] ?? KText::_('PAYMENTS_RESULT_TRANSFER_HEADLINE'));?></h2>

		<?php if (($this->instructions['kind'] ?? '') == 'swissqrbill') { ?>
			<table class="cbx-transfer-table">
				<tr><th scope="row"><?php echo KText::_('Account holder');?></th><td colspan="2"><?php echo hsc($this->instructions['creditor']['name']);?></td></tr>
				<?php
				$transferRow('IBAN', ConfigboxPaymentUrls::formatIban($this->instructions['creditor']['iban']), 'cbx-transfer-iban', ConfigboxPaymentUrls::ibanCompact($this->instructions['creditor']['iban']));
				$transferRow(KText::_('Amount'), cbdocprice((float) $this->instructions['amount'], (string) $this->instructions['currency']), 'cbx-transfer-amount', (string) $this->instructions['amount']);
				$transferRow(KText::_('Reference'), $this->instructions['reference'], 'cbx-transfer-reference');
				?>
			</table>
			<p class="cb-hint cbx-transfer-reference-note"><?php echo KText::_('PAYMENTS_RESULT_REFERENCE_NOTE');?></p>
		<?php } else { ?>
			<?php foreach ((array) ($this->instructions['lines'] ?? array()) as $line) { ?>
				<p class="cbx-transfer-line"><?php echo hsc($line);?></p>
			<?php } ?>
			<?php if (!empty($this->instructions['reference'])) { ?>
				<p class="cbx-transfer-reference"><?php echo hsc($this->instructions['reference']);?></p>
			<?php } ?>
		<?php } ?>
	</div>
</div>
