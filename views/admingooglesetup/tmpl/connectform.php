<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The store's sign-in client at Google, and the button that leads there. configbox/googleSetup enables the button once it
 * listens: the browser's own submit leads nowhere.
 *
 * @var $this ConfigboxViewAdmingooglesetup
 */
?>
<form method="post" class="cb-google-connect-form" autocomplete="off">
	<div class="cb-google-client">
	<div>
	<label class="form-label" for="cb-google-client-id"><?php echo hsc(KText::_('GOOGLE_SETUP_CLIENT_ID', 'Client ID'));?></label>
	<input type="text" class="form-control" id="cb-google-client-id" name="client_id" value="<?php echo hsc((string) $this->connection->client_id);?>" required="required" />
	</div>
	<div>
	<label class="form-label" for="cb-google-client-secret"><?php echo hsc(KText::_('GOOGLE_SETUP_CLIENT_SECRET', 'Client secret'));?></label>
	<input type="password" class="form-control" id="cb-google-client-secret" name="client_secret" autocomplete="new-password" placeholder="<?php echo $this->hasSecret ? hsc(KText::_('GOOGLE_SETUP_SECRET_STORED', 'Stored. Leave empty to keep it.')) : '';?>" />
	</div>
	</div>
	<button type="submit" class="btn btn-primary" disabled="disabled"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span><?php echo hsc(KText::_('GOOGLE_SETUP_CONNECT', 'Connect with Google'));?></button>
</form>
