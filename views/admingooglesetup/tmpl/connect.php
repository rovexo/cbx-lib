<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Step 1: the store's own sign-in client at Google.
 *
 * @var $this ConfigboxViewAdmingooglesetup
 */
?>
<h2 class="h5"><?php echo hsc(KText::_('GOOGLE_SETUP_STEP_CONNECT', 'Connect your Google account'));?></h2>
<?php if ($this->isConnected) { ?>
	<p>
		<?php echo hsc(sprintf(KText::_('GOOGLE_SETUP_CONNECTED_SINCE', 'Connected since %s'), $this->connectedSince));?>
		<button type="button" class="btn btn-sm btn-outline-secondary ms-2 trigger-google-disconnect"><?php echo hsc(KText::_('GOOGLE_SETUP_DISCONNECT', 'Disconnect'));?></button>
	</p>
<?php return; } ?>
<p><?php echo hsc(KText::_('GOOGLE_SETUP_CLIENT_WHY', 'Google wants to know which store is asking. You register yours once, in about ten minutes.'));?>
	<?php echo ConfigboxHelpHelper::getArticleLinkHtml('settings/follow-your-conversions.md', KText::_('GOOGLE_SETUP_SHOW_ME', 'Show me how'), 'let-the-store-do-it');?></p>
<?php
$link = function($key, $text) { ?>
	<a class="cb-google-cloud-link" href="<?php echo hsc($this->cloudUrls[$key]);?>" target="_blank" rel="noopener"><?php echo hsc($text);?></a>
<?php };
?>
<ol class="cb-google-tasks">
	<li>
		<span><?php echo hsc(KText::_('GOOGLE_SETUP_TASK_PROJECT', 'Create a project, for example Store tracking.'));?></span>
		<span class="cb-google-task-links"><?php $link('project', 'Google Cloud');?></span>
	</li>
	<li>
		<span><?php echo hsc(KText::_('GOOGLE_SETUP_TASK_APIS', 'Enable these two interfaces for it.'));?></span>
		<span class="cb-google-task-links"><?php $link('analytics', 'Google Analytics Admin API'); $link('tagmanager', 'Tag Manager API');?></span>
	</li>
	<li>
		<span><?php echo hsc(KText::_('GOOGLE_SETUP_TASK_APP', 'Fill in the page Branding. Under Audience choose Internal if you have Google Workspace; otherwise choose External and click Publish app.'));?>
			<span class="cb-tracking-second"><?php echo hsc(KText::_('GOOGLE_SETUP_TASK_APP_WHY', 'An app in testing loses its connection after seven days.'));?></span></span>
		<span class="cb-google-task-links"><?php $link('branding', 'Branding'); $link('audience', 'Audience');?></span>
	</li>
	<li>
		<span><?php echo hsc(KText::_('GOOGLE_SETUP_TASK_CLIENT', 'Create a client of the type Web application with this redirect address.'));?></span>
		<span class="cb-google-task-links"><?php $link('clients', 'Clients');?></span>
		<div class="cb-google-task-wide">
	<label class="visually-hidden" for="cb-google-redirect"><?php echo hsc(KText::_('GOOGLE_SETUP_REDIRECT', 'Redirect address, to paste at Google'));?></label>
	<div class="input-group">
		<input type="text" class="form-control" id="cb-google-redirect" readonly="readonly" value="<?php echo hsc($this->redirectUri);?>" />
		<button type="button" class="btn btn-outline-secondary trigger-google-copy" data-copy="<?php echo hsc($this->redirectUri);?>" data-done="<?php echo hsc(KText::_('GOOGLE_SETUP_COPIED', 'Copied'));?>"><?php echo hsc(KText::_('GOOGLE_SETUP_COPY', 'Copy'));?></button>
	</div>
		</div>
	</li>
	<li>
		<span><?php echo hsc(KText::_('GOOGLE_SETUP_TASK_PASTE', 'Google shows a client ID and a client secret. Paste them here.'));?></span>
		<div class="cb-google-task-wide"><?php $this->renderView('connectform');?></div>
	</li>
</ol>
<p class="small text-body-secondary"><?php echo hsc(KText::_('GOOGLE_SETUP_TASK_WARNING', 'Google may warn that the app is not verified. It is your own: open the details, continue, and tick every box.'));?></p>
