<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdminlegaltextversion
 *
 * A kept version of a legal text: what it is (part 'facts') and the text as it read. Read-only.
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<?php if (!$this->version) { ?>
		<div class="alert alert-warning"><?php echo hsc(KText::_('LEGAL_VERSION_NOT_FOUND', 'This version couldn\'t be found.'));?></div>
	<?php } else { ?>
		<h1 class="h3 cb-legal-version-title"><?php echo hsc($this->textLabel);?></h1>
		<?php $this->renderView('facts'); ?>
		<div class="card cb-legal-version-text">
			<div class="card-body"><?php echo $this->version->content;?></div>
		</div>
	<?php } ?>
</div>
