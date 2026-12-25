<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The VAT ID check the classic order was taxed with: VIES's answer, consultation number and date, "not verified", and
 * Check the VAT ID again. The panel itself is ConfigboxViewAdminvatidcheck (override templates/adminvatidcheck/default.php
 * to change it everywhere, or this part to change it here only). Nothing for an order without a VAT ID.
 *
 * Uses $this->vatIdCheckHtml.
 *
 * @var $this ConfigboxViewAdminorder
 */
if ($this->vatIdCheckHtml === '') {
	return;
}
?>
<section class="card mb-3 cb-doc-card cb-order-vat-id-check">
	<div class="card-body">
		<h2 class="cb-doc-heading"><?php echo hsc(KText::_('VAT_ID_PANEL_HEADING', 'VAT ID check'));?></h2>
		<?php echo $this->vatIdCheckHtml;?>
	</div>
</section>
