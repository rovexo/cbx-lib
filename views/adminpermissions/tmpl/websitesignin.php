<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Who handles what: whether the staff may decide on the website, where the back office has users of its own.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
?>
<h2><?php echo hsc(KText::_('PERMISSIONS_WEBSITE_TITLE', 'Deciding on the website'));?></h2>
<form method="post" action="<?php echo hsc($this->getUrl('handles'));?>" class="cb-permissions-form cb-permissions-narrow cb-permissions-website" data-task="storeWebsiteSignIn">
	<div class="form-check mb-3">
		<input type="hidden" name="website_signin" value="0" />
		<input class="form-check-input" type="checkbox" name="website_signin" value="1" id="cb-website-signin"<?php echo $this->websiteSignIn['isOn'] ? ' checked="checked"' : '';?> />
		<label class="form-check-label" for="cb-website-signin"><?php echo hsc(KText::_('PERMISSIONS_WEBSITE_SIGNIN', 'Staff can sign in on the page Approvals of your website'));?><span class="form-text d-block mt-0"><?php echo hsc(KText::_('PERMISSIONS_WEBSITE_SIGNIN_TEXT', 'With their user of the administration and its second step. They can decide requests and price quotes there, nothing else. If your administration is open to certain networks only, that does not hold for this page.'));?></span></label>
	</div>
	<div class="mb-3">
		<label class="form-label" for="cb-website-url"><?php echo hsc(KText::_('PERMISSIONS_WEBSITE_URL', 'Address of the page'));?></label>
		<div class="d-flex flex-wrap gap-2">
			<input type="text" class="form-control cb-permissions-website-url" id="cb-website-url" readonly="readonly" value="<?php echo hsc($this->websiteSignIn['url']);?>" />
			<button type="button" class="btn btn-outline-secondary cb-permissions-website-copy" data-text-copied="<?php echo hsc(KText::_('PERMISSIONS_WEBSITE_COPIED', 'Copied'));?>"><?php echo hsc(KText::_('PERMISSIONS_WEBSITE_COPY', 'Copy'));?></button>
			<a class="btn btn-outline-secondary" href="<?php echo hsc($this->websiteSignIn['url']);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('PERMISSIONS_WEBSITE_OPEN', 'Open'));?></a>
		</div>
		<div class="form-text"><?php echo hsc(KText::_('PERMISSIONS_WEBSITE_URL_TEXT', 'The e-mails about new requests lead there. If this is off, they lead to the back office.'));?></div>
	</div>
	<div class="alert alert-danger cb-permissions-error" role="alert" hidden="hidden"></div>
	<button type="submit" class="btn btn-primary cb-permissions-save" disabled="disabled"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span><?php echo hsc(KText::_('PERMISSIONS_SAVE', 'Save'));?></button>
</form>
