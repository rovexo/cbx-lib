<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The privacy step, under its fields: whether the private folders (customer files, invoices) can be opened from the web
 * ($this->privateFolders: state, nginx, server) - a quiet amber line, not an alarm. When they can, the button "How to
 * protect them" opens the help right here - what
 * to do on Apache and on nginx, the lines to copy - and "Check again" asks once more (task checkPrivateFolders, which
 * renders this part again). On a development site the check often cannot tell: "unknown".
 *
 * Hooks: .cb-sa-folders-box, .cb-sa-folders-how[aria-expanded], .cb-sa-folders-check, .cb-sa-copy[data-copy-target].
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$folders = $this->privateFolders;
$lines = array(
	ConfigboxPrivateFolders::STATE_PROTECTED => array('fa-check-circle', KText::_('SETUP_ASSISTANT_FOLDERS_PROTECTED', 'Your private folders cannot be opened from the web.')),
	ConfigboxPrivateFolders::STATE_REACHABLE => array('fa-exclamation-triangle', KText::_('SETUP_FOLDERS_REACHABLE_SHORT', 'Your private folders can be opened from the web.')),
	ConfigboxPrivateFolders::STATE_UNKNOWN => array('fa-question-circle', KText::_('SETUP_ASSISTANT_FOLDERS_UNKNOWN', 'Whether your private folders can be opened from the web is unknown – the check got no answer.')),
);
$line = isset($lines[$folders['state']]) ? $lines[$folders['state']] : $lines[ConfigboxPrivateFolders::STATE_UNKNOWN];
$open = ($folders['state'] !== ConfigboxPrivateFolders::STATE_PROTECTED);
?>
<div class="cb-sa-folders-box" data-cb-sa-folders="<?php echo hsc($folders['state']);?>">
	<p class="cb-sa-folders cb-sa-folders--<?php echo hsc($folders['state']);?>">
		<span class="fa <?php echo $line[0];?>" aria-hidden="true"></span>
		<span><?php echo hsc($line[1]);?></span>
		<?php if ($open) { ?>
			<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-folders-how" aria-expanded="false" aria-controls="cb-sa-folders-help"><?php echo KText::_('SETUP_ASSISTANT_FOLDERS_HOW', 'How to protect them');?> <span class="fa fa-chevron-down cb-sa-folders-how-chevron" aria-hidden="true"></span></button>
		<?php } ?>
	</p>
	<?php if ($open) { ?>
		<div class="cb-sa-folders-help" id="cb-sa-folders-help" hidden>
			<p class="cb-sa-folders-help-title"><?php echo KText::_('SETUP_FOLDERS_HELP_TITLE', 'Protect your private folders');?></p>
			<p><?php echo KText::_('SETUP_FOLDERS_HELP_INTRO', 'CBX keeps uploaded files and documents in folders that must not be reachable from the web. Your server answers for them right now.');?></p>
			<p><strong><?php echo KText::_('SETUP_FOLDERS_HELP_APACHE', 'On Apache');?></strong> – <?php echo KText::_('SETUP_FOLDERS_HELP_APACHE_TEXT', 'the folders’ own .htaccess files do it – check that your host allows them.');?></p>
			<?php if ($folders['nginx'] !== '') { ?>
				<p><strong><?php echo KText::_('SETUP_FOLDERS_HELP_NGINX', 'On nginx');?></strong> – <?php echo KText::_('SETUP_FOLDERS_HELP_NGINX_TEXT', 'add these lines to the site’s configuration:');?></p>
				<div class="cb-sa-folders-code">
					<pre id="cb-sa-folders-nginx"><?php echo hsc($folders['nginx']);?></pre>
					<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-copy" data-copy-target="cb-sa-folders-nginx"><span class="fa fa-copy" aria-hidden="true"></span> <span class="cb-sa-copy-text"><?php echo KText::_('SETUP_COPY', 'Copy');?></span></button>
				</div>
			<?php } ?>
			<p><strong><?php echo KText::_('SETUP_FOLDERS_HELP_THEN', 'Then');?></strong></p>
			<button type="button" class="btn btn-sm btn-outline-primary cb-sa-folders-check">
				<span class="cb-sa-idle"><span class="fa fa-sync-alt" aria-hidden="true"></span> <?php echo KText::_('SETUP_FOLDERS_CHECK_AGAIN', 'Check again');?></span>
				<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECKING', 'Checking…');?></span>
			</button>
		</div>
	<?php } ?>
</div>
