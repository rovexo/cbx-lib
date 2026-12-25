<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The welcome. First visit ($this->mode first, part welcome_first): what the setup takes, the six phases, "Let's
 * start". An upgrade that brought new steps ($this->mode upgrade, part welcome_upgrade): what is already set from the
 * shop and what is new or still open.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<div class="cb-sa cb-sa-welcome" data-welcome="<?php echo hsc($this->mode);?>">
	<?php $this->renderView(($this->mode === 'first') ? 'welcome_first' : 'welcome_upgrade'); ?>
</div>
