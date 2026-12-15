<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The store's letterhead on the first page of every store PDF: the logo left (else the store's name),
 * the store's name, address and e-mail right. Lines not set in Store information are left out. The
 * phone number and the VAT ID are in the footer of every page (ConfigboxPdfPage::drawStoreDecoration()),
 * so the letterhead does not repeat them and stays short.
 *
 * @var $this ConfigboxViewPdfdocument
 */
$shop = $this->shopData;
?>
<table class="letterhead">
	<tr>
		<td class="logo">
			<?php if ($this->shopLogoPath) { ?>
				<img src="<?php echo hsc($this->shopLogoPath);?>" style="max-height: 16mm; max-width: 70mm;" alt="" />
			<?php } ?>
		</td>
		<td class="store">
			<div class="name"><?php echo hsc($shop->shopname);?></div>
			<?php foreach (array($shop->shopaddress1, $shop->shopaddress2, trim($shop->shopzipcode.' '.$shop->shopcity), $this->shopCountryName) as $line) {
				if (trim((string) $line) !== '') { ?><div><?php echo hsc($line);?></div><?php }
			} ?>
			<?php if (!empty($shop->shopemailsales)) { ?><div><?php echo hsc($shop->shopemailsales);?></div><?php } ?>
		</td>
	</tr>
</table>
