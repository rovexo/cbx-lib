<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The frame of every HTML e-mail the store sends: the logo (or the store's name) on top, the content,
 * and the store's address, contact and company details at the bottom - all from Store information,
 * each line only when it is filled in.
 *
 * Built for mail clients, not browsers: nested tables, inline styles, 600px wide, no external
 * stylesheet, no web fonts. The style block only adds what clients that read it can use - the narrow
 * layout on phones and a dark scheme. The header band stays white in the dark scheme too, so a logo
 * drawn for light backgrounds stays legible.
 *
 * Addresses in here and in the content are made absolute after rendering
 * (ConfigboxViewEmailtemplate::getViewOutput()).
 *
 * @var $this ConfigboxViewEmailtemplate
 */
$shop = $this->shopData;

$addressLines = array_values(array_filter(array(
	trim((string) $shop->shopaddress1),
	trim((string) $shop->shopaddress2),
	trim($shop->shopzipcode.' '.$shop->shopcity),
	trim((string) $this->shopCountryName),
), 'strlen'));

$contactLines = array();
if (trim((string) $shop->shopphonesales) !== '') {
	$contactLines[] = array(KText::_('Phone'), $shop->shopphonesales, '');
}
if (trim((string) $shop->shopemailsales) !== '') {
	$contactLines[] = array(KText::_('Email'), $shop->shopemailsales, 'mailto:'.trim($shop->shopemailsales));
}
if (trim((string) $shop->shopwebsite) !== '') {
	$website = trim((string) $shop->shopwebsite);
	$contactLines[] = array(KText::_('Web'), preg_replace('#^https?://#i', '', rtrim($website, '/')), preg_match('#^https?://#i', $website) ? $website : '');
}
if (trim((string) $shop->shopfax) !== '') {
	$contactLines[] = array(KText::_('Fax'), $shop->shopfax, '');
}

$legalLines = array();
if (trim((string) $shop->shopowner) !== '') {
	$legalLines[] = array(KText::_('Company Owner'), $shop->shopowner);
}
if (trim((string) $shop->shopuid) !== '') {
	$legalLines[] = array(KText::_('VAT IN'), $shop->shopuid);
}
if (trim((string) $shop->shopcomreg) !== '') {
	$legalLines[] = array(KText::_('Commercial Register ID'), $shop->shopcomreg);
}
if (trim((string) $shop->shoplegalvenue) !== '') {
	$legalLines[] = array(KText::_('Legal Venue'), $shop->shoplegalvenue);
}

$font = "-apple-system, 'Segoe UI', Helvetica, Arial, sans-serif";
?>
<!DOCTYPE html>
<html lang="<?php echo hsc(KText::getLanguageTag());?>">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="color-scheme" content="light dark" />
<meta name="supported-color-schemes" content="light dark" />
<title><?php echo hsc($shop->shopname);?></title>
<style type="text/css">
	body { margin: 0; padding: 0; -webkit-text-size-adjust: 100%; }
	.email-content p { margin: 0 0 16px 0; }
	.email-content table { border-collapse: collapse; }
	.email-content img { max-width: 100%; height: auto; }
	@media only screen and (max-width: 620px) {
		.cbx-mail-card { width: 100% !important; }
		.cbx-mail-pad { padding-left: 20px !important; padding-right: 20px !important; }
	}
	@media (prefers-color-scheme: dark) {
		body, .cbx-mail-bg { background: #0e1318 !important; }
		.cbx-mail-card { border-color: #26303a !important; }
		.cbx-mail-body { background: #161d24 !important; }
		.cbx-mail-body, .cbx-mail-body p, .cbx-mail-body td, .cbx-mail-body th, .cbx-mail-body div, .cbx-mail-body li { color: #e3e8eb !important; }
		.cbx-mail-body a { color: #8ab4ff !important; }
		.cbx-mail-body .invitation-button a { color: #ffffff !important; }
		/* Light cell backgrounds of the content (the order overview's total row) would carry the light
		   text invisibly; buttons keep theirs. */
		.cbx-mail-body td:not(.invitation-button), .cbx-mail-body th { background-color: transparent !important; }
		.cbx-mail-foot { background: #11171d !important; border-top-color: #26303a !important; }
		.cbx-mail-foot, .cbx-mail-foot td, .cbx-mail-foot div, .cbx-mail-foot span { color: #a9b6bd !important; }
		.cbx-mail-foot a { color: #c9d3d8 !important; }
		.cbx-mail-foot .shop-name { color: #e3e8eb !important; }
	}
</style>
</head>
<body style="margin:0;padding:0;background:#f2f4f5;">
<table role="presentation" class="cbx-mail-bg" width="100%" border="0" cellpadding="0" cellspacing="0" bgcolor="#f2f4f5" style="background:#f2f4f5;">
	<tr>
		<td align="center" style="padding:24px 12px;">

			<table role="presentation" class="cbx-mail-card" width="600" border="0" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;border:1px solid #dfe4e6;border-collapse:separate;">

				<tr>
					<td class="cbx-mail-head cbx-mail-pad shop-logo" bgcolor="#ffffff" style="background:#ffffff;padding:22px 32px 20px 32px;border-bottom:1px solid #e6eaec;">
						<?php if ($this->useShopLogo) { ?>
							<img src="<?php echo hsc($this->shopLogoUrl);?>" width="<?php echo (int) $this->shopLogoWidth;?>" height="<?php echo (int) $this->shopLogoHeight;?>" alt="<?php echo hsc($shop->shopname);?>" style="display:block;border:0;outline:none;text-decoration:none;width:<?php echo (int) $this->shopLogoWidth;?>px;height:<?php echo (int) $this->shopLogoHeight;?>px;" />
						<?php } else { ?>
							<div style="font-family:<?php echo $font;?>;font-size:20px;line-height:1.3;font-weight:bold;color:#1b242e;"><?php echo hsc($shop->shopname);?></div>
						<?php } ?>
					</td>
				</tr>

				<tr>
					<td class="cbx-mail-body cbx-mail-pad email-content" bgcolor="#ffffff" style="background:#ffffff;padding:28px 32px 16px 32px;font-family:<?php echo $font;?>;font-size:14px;line-height:1.55;color:#1b242e;">
						<?php echo $this->emailContent;?>
					</td>
				</tr>

				<tr>
					<td class="cbx-mail-foot cbx-mail-pad email-footer" bgcolor="#f7f8f9" style="background:#f7f8f9;padding:20px 32px 22px 32px;border-top:1px solid #e6eaec;font-family:<?php echo $font;?>;font-size:12px;line-height:1.55;color:#5a6b75;">
						<div class="shop-name" style="font-weight:bold;color:#1b242e;"><?php echo hsc($shop->shopname);?></div>
						<?php if ($addressLines) { ?>
							<div class="address"><?php echo hsc(implode(' · ', $addressLines));?></div>
						<?php } ?>
						<?php if ($contactLines) { ?>
							<div class="contact" style="margin-top:6px;">
								<?php foreach ($contactLines as $i => $line) { ?><?php echo ($i ? ' · ' : '');?><span style="white-space:nowrap;"><span class="key"><?php echo hsc($line[0]);?>:</span> <?php if ($line[2] !== '') { ?><a href="<?php echo hsc($line[2]);?>" style="color:#3d4b55;text-decoration:none;"><?php echo hsc($line[1]);?></a><?php } else { echo hsc($line[1]); } ?></span><?php } ?>
							</div>
						<?php } ?>
						<?php if ($legalLines) { ?>
							<div class="legal" style="margin-top:6px;">
								<?php foreach ($legalLines as $i => $line) { ?><?php echo ($i ? ' · ' : '');?><span style="white-space:nowrap;"><span class="key"><?php echo hsc($line[0]);?>:</span> <?php echo hsc($line[1]);?></span><?php } ?>
							</div>
						<?php } ?>
					</td>
				</tr>

			</table>

		</td>
	</tr>
</table>
</body>
</html>
