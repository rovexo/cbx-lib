<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAccountsecurity
 *
 * "Your data": the customer downloads a copy of what the store keeps about them (ConfigboxControllerPrivacy,
 * configbox/dataDownload - busy: "Preparing…" and the note that it can take a minute), and reads how to ask for its
 * deletion (the store's e-mail address). After a download the button rests for a day ($this->dataDownloadWaitText says
 * until when; ConfigboxPrivacy::getCustomerDownloadWait()). Overridable alone:
 * templates/accountsecurity/yourdata.php.
 */
$shop = ConfigboxStoreHelper::getStoreRecord();
$storeEmail = trim((string) (!empty($shop->shopemailsupport) ? $shop->shopemailsupport : ($shop->shopemailsales ?? '')));
$privacyUrl = (class_exists('ConfigboxPrivacyLinks') && method_exists('ConfigboxPrivacyLinks', 'getPrivacyPolicyUrl')) ? (string) ConfigboxPrivacyLinks::getPrivacyPolicyUrl() : '';
?>
<section class="cb-card c2p-card cb-account-yourdata" id="account-yourdata">
	<div class="c2p-card-head">
		<h2><?php echo KText::_('PRIVACY_YOURDATA_TITLE', 'Your data');?></h2>
	</div>
	<p class="cb-account-yourdata-text"><?php echo KText::_('PRIVACY_YOURDATA_TEXT_ALL', 'Download everything we keep about you: account, addresses, quotes, orders, uploaded files and chats with our assistant. You get one ZIP file.');?></p>
	<form class="cb-data-download-form cb-account-yourdata-form" method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=privacy&task=downloadMyData&output_mode=view_only', false));?>"
		data-text-failed="<?php echo hsc(KText::_('PRIVACY_EXPORT_FAILED', 'The download couldn\'t be prepared. Please try again.'));?>">
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<div class="c2p-actions">
			<button type="submit" class="cb-btn cb-btn-primary cb-account-yourdata-download"<?php echo ($this->dataDownloadWaitText !== '') ? ' disabled="disabled"' : '';?>>
				<span class="spinner-border spinner-border-sm cb-data-download-busy" aria-hidden="true" hidden></span>
				<span class="cb-data-download-label-idle"><?php echo ConfigboxStorefrontIconHelper::get('download');?><?php echo KText::_('PRIVACY_YOURDATA_DOWNLOAD', 'Download my data');?></span>
				<span class="cb-data-download-label-busy" hidden><?php echo KText::_('PRIVACY_YOURDATA_PREPARING', 'Preparing…');?></span>
			</button>
		</div>
		<?php if ($this->dataDownloadWaitText !== '') { ?>
			<p class="cb-hint cb-account-yourdata-wait"><?php echo hsc($this->dataDownloadWaitText);?></p>
		<?php } ?>
		<p class="cb-hint cb-data-download-busy-note" hidden><?php echo KText::_('PRIVACY_YOURDATA_BUSY_NOTE', 'This can take a minute. The download starts by itself.');?></p>
		<p class="cb-hint cb-data-download-problem" role="alert" hidden></p>
	</form>
	<p class="c2p-muted cb-account-yourdata-delete">
		<?php if ($storeEmail !== '') { ?>
			<?php echo sprintf(hsc(KText::_('PRIVACY_YOURDATA_DELETE_WRITE', 'To have your data deleted, write to %s.')), '<a class="cb-link cb-link-inline" href="mailto:'.hsc($storeEmail).'">'.hsc($storeEmail).'</a>');?>
		<?php } else { ?>
			<?php echo KText::_('PRIVACY_YOURDATA_DELETE', 'Want us to delete your data? Please contact us. Orders and invoices are kept as long as tax law requires; everything else is anonymised.');?>
		<?php } ?>
		<?php if ($privacyUrl !== '') { ?>
			<a class="cb-link cb-link-inline cb-account-yourdata-policy" href="<?php echo hsc($privacyUrl);?>"><?php echo KText::_('PRIVACY_POLICY_LINK', 'Privacy policy');?></a>
		<?php } ?>
	</p>
</section>
