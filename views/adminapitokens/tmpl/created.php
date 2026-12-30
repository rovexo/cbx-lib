<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A key that was just made, shown this once. $this->mintedToken is the key.
 *
 * @var $this \Rovexo\CbxCore\Api\Views\Admin\ApiTokensView
 */
?>
<section class="card mb-3 cb-api-token-reveal" aria-labelledby="cb-key-created">
	<div class="card-body">
		<h2 class="h5" id="cb-key-created"><?php echo hsc(KText::_('KEY_CREATED', 'The key was created.'));?></h2>
		<div class="alert alert-warning" role="alert"><strong><?php echo hsc(KText::_('KEY_COPY_NOW', 'Copy the key now. It is not shown again.'));?></strong></div>
		<div class="d-flex gap-2 align-items-center mb-3">
			<code class="form-control cb-api-token-value"><?php echo hsc($this->mintedToken);?></code>
			<button type="button" class="btn btn-primary cb-api-usage-copy" data-copy="<?php echo hsc($this->mintedToken);?>" data-copied="<?php echo hsc(KText::_('API_USAGE_COPIED', 'Copied'));?>"><?php echo hsc(KText::_('API_USAGE_COPY', 'Copy'));?></button>
		</div>
		<h3 class="h6"><?php echo hsc(KText::_('KEY_USE_IT', 'Use it'));?></h3>
		<dl class="row mb-0">
			<?php if ($this->controllerName !== 'adminserverkeys') { ?>
				<dt class="col-sm-3"><?php echo hsc(KText::_('KEY_USE_PROGRAM', 'In a program, over the internet'));?></dt>
				<dd class="col-sm-9"><?php echo sprintf(hsc(KText::_('KEY_USE_PROGRAM_TEXT', 'Send it with every request as the header %s.')), '<code>Authorization: Bearer …</code>');?></dd>
			<?php } ?>
			<dt class="col-sm-3"><?php echo hsc(KText::_('KEY_USE_COMMAND', 'On the command line'));?></dt>
			<dd class="col-sm-9"><?php echo sprintf(hsc(KText::_('KEY_USE_COMMAND_TEXT', 'Set the environment variable %s before the command. Do not write the key into the command itself.')), '<code>CBX_KEY</code>');?></dd>
			<?php if ($this->controllerName !== 'adminserverkeys') { ?>
				<dt class="col-sm-3"><?php echo hsc(KText::_('KEY_USE_AI', 'In an AI tool on this server'));?></dt>
				<dd class="col-sm-9 mb-0"><?php echo sprintf(hsc(KText::_('KEY_USE_AI_TEXT', 'Give it the key as %s. Without a key of its own it cannot connect.')), '<code>CBX_KEY</code>');?></dd>
			<?php } ?>
		</dl>
	</div>
</section>
