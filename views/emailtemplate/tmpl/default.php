<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The frame of every HTML e-mail the store sends: the logo (or the store's name) on top, the content,
 * and the company's legal name (ConfigboxStoreHelper::getLegalName()), address, contact and company details at the bottom - all from Store information,
 * each line only when it is filled in - with the links to the store's terms, privacy policy and withdrawal policy
 * where it wrote them (the seller identity the order confirmation needs, in every mail).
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

// The seller's identity as the law asks for it: who manages the company, its register entry (court and number, as
// the store entered it), its VAT ID - in that order, one line
$legalLines = array();
if (trim((string) $shop->shopowner) !== '') {
	$legalLines[] = array(KText::_('SELLER_MANAGING_DIRECTOR', 'Managing director'), $shop->shopowner);
}
if (trim((string) $shop->shopcomreg) !== '') {
	$legalLines[] = array(KText::_('SELLER_COMPANY_REGISTER', 'Company register'), $shop->shopcomreg);
}
if (trim((string) $shop->shopuid) !== '') {
	$legalLines[] = array(KText::_('ORDER_MAIL_SELLER_VAT', 'VAT ID'), $shop->shopuid);
}

// The store's terms, privacy policy and withdrawal policy, where it has their pages (ConfigboxLegalAcceptance) and the
// mail is not about a business order (no withdrawal policy there); the imprint in every mail, where the store wrote one
$legalLinks = array();
$legalPageUrls = ConfigboxLegalAcceptance::getPageUrls(true);
foreach (array(
	'terms'      => KText::_('LEGAL_LINK_TERMS', 'Terms and conditions'),
	'privacy'    => KText::_('LEGAL_LINK_PRIVACY', 'Privacy policy'),
	'withdrawal' => KText::_('LABEL_SHOPDATA_WITHDRAWALPOLICY', 'Withdrawal policy'),
	'imprint'    => KText::_('LEGAL_LINK_IMPRINT', 'Imprint'),
) as $legalKey => $legalTitle) {
	// A business order's mails leave out the withdrawal policy ($this->legalLinkKeys); the imprint is about the seller, never left out
	if (!empty($legalPageUrls[$legalKey]) && ($this->legalLinkKeys === null || $legalKey === 'imprint' || in_array($legalKey, $this->legalLinkKeys, true))) {
		$legalLinks[] = array($legalTitle, $legalPageUrls[$legalKey]);
	}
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
		body, .cbx-mail-bg { background: #0F1317 !important; }
		.cbx-mail-card { border-color: #323A46 !important; }
		.cbx-mail-body { background: #181D24 !important; }
		.cbx-mail-body, .cbx-mail-body p, .cbx-mail-body td, .cbx-mail-body th, .cbx-mail-body div, .cbx-mail-body li, .cbx-mail-body span { color: #E8EBF0 !important; }
		.cbx-mail-body a { color: #6FC7CB !important; }
		.cbx-mail-body .invitation-button a { color: #ffffff !important; }
		/* Light backgrounds of the content (the order overview's total row, a quoted message) would carry
		   the light text invisibly; buttons keep theirs. */
		.cbx-mail-body td:not(.invitation-button), .cbx-mail-body th, .cbx-mail-body div { background-color: transparent !important; }
		.cbx-mail-foot { background: #181D24 !important; border-top-color: #323A46 !important; }
		.cbx-mail-foot, .cbx-mail-foot td, .cbx-mail-foot div, .cbx-mail-foot span { color: #A3ABB7 !important; }
		.cbx-mail-foot a { color: #E8EBF0 !important; }
		.cbx-mail-foot .shop-name { color: #E8EBF0 !important; }
	}
</style>
</head>
<body style="margin:0;padding:0;background:#F3F4EF;">
<table role="presentation" class="cbx-mail-bg" width="100%" border="0" cellpadding="0" cellspacing="0" bgcolor="#F3F4EF" style="background:#F3F4EF;">
	<tr>
		<td align="center" style="padding:24px 12px;">

			<table role="presentation" class="cbx-mail-card" width="600" border="0" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;border:1px solid #D5D8CF;border-collapse:separate;">

				<tr>
					<td class="cbx-mail-head cbx-mail-pad shop-logo" bgcolor="#ffffff" style="background:#ffffff;padding:22px 32px 20px 32px;border-bottom:3px solid <?php echo ConfigboxMailHelper::ACCENT;?>;">
						<?php if ($this->useShopLogo) { ?>
							<img src="<?php echo hsc($this->shopLogoUrl);?>" width="<?php echo (int) $this->shopLogoWidth;?>" height="<?php echo (int) $this->shopLogoHeight;?>" alt="<?php echo hsc($shop->shopname);?>" style="display:block;border:0;outline:none;text-decoration:none;width:<?php echo (int) $this->shopLogoWidth;?>px;height:<?php echo (int) $this->shopLogoHeight;?>px;" />
						<?php } else { ?>
							<div style="font-family:<?php echo $font;?>;font-size:20px;line-height:1.3;font-weight:bold;color:#12161C;"><?php echo hsc($shop->shopname);?></div>
						<?php } ?>
					</td>
				</tr>

				<tr>
					<td class="cbx-mail-body cbx-mail-pad email-content" bgcolor="#ffffff" style="background:#ffffff;padding:28px 32px 16px 32px;font-family:<?php echo $font;?>;font-size:14px;line-height:1.55;color:#12161C;">
						<?php echo $this->emailContent;?>
					</td>
				</tr>

				<tr>
					<td class="cbx-mail-foot cbx-mail-pad email-footer" bgcolor="#FFFFFF" style="background:#FFFFFF;padding:20px 32px 22px 32px;border-top:1px solid #D5D8CF;font-family:<?php echo $font;?>;font-size:12px;line-height:1.55;color:#454C57;">
						<?php // The seller as the law names it: the company's legal name (Store information, Company name), else the shop name ?>
						<div class="shop-name" style="font-weight:bold;color:#12161C;"><?php echo hsc(ConfigboxStoreHelper::getLegalName($shop));?></div>
						<?php if ($addressLines) { ?>
							<div class="address"><?php echo hsc(implode(' · ', $addressLines));?></div>
						<?php } ?>
						<?php if ($contactLines) { ?>
							<div class="contact" style="margin-top:6px;">
								<?php foreach ($contactLines as $i => $line) { ?><?php echo ($i ? ' · ' : '');?><span style="white-space:nowrap;"><span class="key"><?php echo hsc($line[0]);?>:</span> <?php if ($line[2] !== '') { ?><a href="<?php echo hsc($line[2]);?>" style="color:#12161C;text-decoration:none;"><?php echo hsc($line[1]);?></a><?php } else { echo hsc($line[1]); } ?></span><?php } ?>
							</div>
						<?php } ?>
						<?php if ($legalLines) { ?>
							<div class="legal" style="margin-top:6px;">
								<?php foreach ($legalLines as $i => $line) { ?><?php echo ($i ? ' · ' : '');?><span style="white-space:nowrap;"><span class="key"><?php echo hsc($line[0]);?>:</span> <?php echo hsc($line[1]);?></span><?php } ?>
							</div>
						<?php } ?>
						<?php if ($legalLinks) { ?>
							<div class="legal-links" style="margin-top:6px;">
								<?php foreach ($legalLinks as $i => $link) { ?><?php echo ($i ? ' · ' : '');?><a href="<?php echo hsc($link[1]);?>" style="color:#12161C;text-decoration:underline;"><?php echo hsc($link[0]);?></a><?php } ?>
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
