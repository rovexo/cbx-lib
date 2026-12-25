<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminassistantapp $this */
?>
<div <?php echo $this->getViewAttributes();?>>
	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
	</div>
	<?php $this->renderView($this->refusal === '' ? 'consent' : 'refused'); ?>
</div>
