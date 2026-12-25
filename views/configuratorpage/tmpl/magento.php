<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewConfiguratorpage */
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if ($this->canQuickEdit) { ?>
		<?php echo $this->pageEditButtonsHtml;?>
	<?php } ?>

	<?php if ($this->agentHandoff) { ?>
		<div class="alert alert-info configurator-agent-handoff" role="status">
			<strong class="configurator-agent-handoff-title"><?php echo hsc(sprintf(KText::_('AGENT_HANDOFF_PREPARED_BY', 'Prepared by your agent %s'), $this->agentHandoff['name']));?></strong>
			<span class="configurator-agent-handoff-text"><?php echo ($this->agentHandoff['mode'] === 'edit')
				? KText::_('AGENT_HANDOFF_TEXT_EDIT', 'This is a line of your cart. Change what you like and save it - that updates the line in your cart.')
				: KText::_('AGENT_HANDOFF_TEXT_CONFIGURE', 'Look at it, change what you like and add it to your cart when it suits you.');?></span>
		</div>
	<?php } ?>

	<?php if ($this->showPageHeading) { ?>
		<h1 class="page-title page-title-configurator-page"><?php echo hsc($this->pageHeading);?></h1>
	<?php } ?>

	<?php if ($this->showTabNavigation) { ?>
		<?php echo $this->tabNavigationHtml;?>
	<?php } ?>

	<?php if (!empty($this->page->description)) { ?>
		<div class="configurator-page-description"><?php echo $this->page->description; ?></div>
	<?php } ?>

	<?php if (empty($this->questionsHtml)) { ?>
		<div class="configurator-page-no-elements-note">
			<p><?php echo KText::_('There are no questions on this page.');?></p>
		</div>
	<?php } else { ?>
		<div class="configurator-page-questions clearfix">
			<?php echo implode('', $this->questionsHtml); ?>
		</div>
	<?php } ?>

	<?php // Back and Next only: the cart and quote buttons are in Magento's product page ?>
	<?php if ($this->showButtonNavigation) { ?>
		<?php echo $this->getViewOutput('navigation');?>
	<?php } ?>

	<?php echo $this->getConfigurationLinksHtml();?>

	<div id="configurator-data" data-json="<?php echo hsc($this->configuratorDataJson);?>"></div>

	<?php if ($this->structuredData) { ?>
		<script type="application/ld+json"><?php echo $this->structuredData;?></script>
	<?php } ?>

</div>


