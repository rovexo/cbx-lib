<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The icon set the script takes its icons from (a step's kind, a card's buttons): one <svg> per name. Override it to
 * draw the panel with icons of your own; keep the names (ConfigboxViewAdminassistant::getIconPaths()).
 *
 * @var ConfigboxViewAdminassistant $this
 */
?>
<template class="cb-assistant-icon-set">
	<?php foreach (array_keys(ConfigboxViewAdminassistant::getIconPaths()) as $name) { ?>
		<span data-icon="<?php echo hsc($name);?>"><?php echo ConfigboxViewAdminassistant::getIcon($name);?></span>
	<?php } ?>
</template>
