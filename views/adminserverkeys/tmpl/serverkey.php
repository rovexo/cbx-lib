<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The key the commands of this server run with.
 *
 * @var $this \Rovexo\CbxCore\Api\Views\Admin\ServerKeysView
 */
?>
<section class="card mb-3 cb-server-key" data-works="<?php echo $this->serverKey ? '1' : '0';?>">
	<div class="card-body">
		<?php if ($this->serverKey) { ?>
			<div class="alert alert-success mt-0" role="status">
				<strong><?php echo hsc(KText::_('KEYS_SERVER_WORKS', 'The server key works.'));?></strong>
				<?php echo ($this->serverKey['lastUsed'] !== '') ? hsc(sprintf(KText::_('KEYS_SERVER_LAST_USED', 'Last used %s.'), $this->serverKey['lastUsed'])) : '';?>
			</div>
		<?php } elseif (!$this->wasMade) { ?>
			<div class="alert alert-info" role="status"><?php echo hsc(KText::_('KEYS_SERVER_NOT_YET', 'There is no server key yet. The first command that runs on the server makes it by itself.'));?></div>
		<?php } else { ?>
			<div class="alert alert-danger" role="alert"><strong><?php echo hsc(KText::_('KEYS_SERVER_BROKEN', 'The server key does not work, so commands and scheduled jobs stop.'));?></strong> <?php echo hsc(KText::_('KEYS_SERVER_BROKEN_TEXT', 'Its file is missing or belongs to another database. Replace the key.'));?></div>
		<?php } ?>
		<dl class="row mb-2">
			<?php if ($this->serverKey) { ?>
				<dt class="col-sm-3"><?php echo hsc(KText::_('KEYS_COL_MAY_DO', 'May do'));?></dt>
				<dd class="col-sm-9 cb-server-key-may-do"><?php echo hsc($this->serverKey['mayDo']);?></dd>
				<dt class="col-sm-3"><?php echo hsc(KText::_('KEYS_SERVER_MADE', 'Made'));?></dt>
				<dd class="col-sm-9"><?php echo hsc($this->serverKey['created']);?></dd>
			<?php } ?>
			<dt class="col-sm-3"><?php echo hsc(KText::_('KEYS_SERVER_WHERE', 'Works'));?></dt>
			<dd class="col-sm-9"><?php echo hsc(KText::_('KEYS_SERVER_WHERE_TEXT', 'On this server\'s command line only. Refused over the internet.'));?></dd>
			<dt class="col-sm-3"><?php echo hsc(KText::_('KEYS_SERVER_FILE', 'Kept in'));?></dt>
			<dd class="col-sm-9"><?php echo sprintf(hsc(KText::_('KEYS_SERVER_FILE_TEXT', 'The file %s in CBX\'s private data folder. Somebody with full access to the server can read it.')), '<code>server-key.php</code>');?></dd>
			<dt class="col-sm-3"><?php echo hsc(KText::_('KEYS_SERVER_LOST', 'If the file is lost'));?></dt>
			<dd class="col-sm-9"><?php echo sprintf(hsc(KText::_('KEYS_SERVER_LOST_TEXT', 'Replace the key here, or run %s on the server.')), '<code>cbx:key:server --reset</code>');?></dd>
		</dl>
		<div class="d-flex flex-wrap gap-2">
			<?php if ($this->serverKey && $this->mayLimit) { ?>
				<a class="btn btn-outline-secondary cb-server-key-limit" href="<?php echo hsc($this->getLimitUrl());?>"><?php echo hsc(KText::_('KEYS_SERVER_LIMIT', 'Limit what it may do'));?></a>
			<?php } ?>
			<?php if ($this->mayReplace) { ?>
				<button type="button" class="btn btn-outline-secondary cb-server-key-replace" data-sure="<?php echo hsc(KText::_('KEYS_SERVER_REPLACE_SURE', 'Replace it now?'));?>"><span class="spinner-border spinner-border-sm d-none me-1" aria-hidden="true"></span><span class="cb-server-key-replace-label"><?php echo hsc(KText::_('KEYS_SERVER_REPLACE', 'Replace the key'));?></span></button>
			<?php } ?>
		</div>
		<div class="alert alert-danger mt-2 mb-0 cb-server-key-error" role="alert" hidden="hidden"></div>
	</div>
</section>
<h2 class="h5"><?php echo hsc(KText::_('KEYS_SERVER_OTHER', 'Other keys for single jobs'));?></h2>
<p class="text-body-secondary small"><?php echo sprintf(hsc(KText::_('KEYS_SERVER_OTHER_TEXT', 'A job with its own key can do only that job. Give the job the key as the environment variable %s.')), '<code>CBX_KEY</code>');?></p>
