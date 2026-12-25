<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What VIES said about the address's VAT ID, with Check the VAT ID again. The panel itself is
 * ConfigboxViewAdminvatidcheck (override templates/adminvatidcheck/default.php to change it everywhere).
 *
 * Uses $this->vatIdCheckHtml.
 *
 * @var $this ConfigboxViewAddress
 */
if ($this->vatIdCheckHtml === '') {
	return;
}
?>
<section class="card mb-3 cb-doc-card cb-address-vat-id-check">
	<div class="card-body">
		<?php echo $this->vatIdCheckHtml;?>
	</div>
</section>
