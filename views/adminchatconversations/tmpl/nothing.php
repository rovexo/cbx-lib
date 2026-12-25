<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */
?>
<div class="cbc-empty">
	<span class="fa fa-comment cbc-empty-icon" aria-hidden="true"></span>
	<strong class="cbc-empty-title"><?php echo $this->isAgents() ? KText::_('CHAT_AGENTS_NONE', 'No AI agent was here yet') : KText::_('CHAT_JOURNAL_NONE', 'No conversations yet');?></strong>
	<p class="cbc-muted"><?php echo $this->isAgents()
		? KText::_('CHAT_AGENTS_NONE_TEXT', 'A session appears here once a customer\'s own AI assistant has worked in your store.')
		: KText::_('CHAT_JOURNAL_NONE_TEXT', 'They appear here from a visitor\'s first message on, in the product finder, the configurator and the cart.');?></p>
	<?php if (!$this->isAgents() && $this->learning['settings'] === '') { ?>
		<a class="btn btn-outline-secondary cbc-button" href="<?php echo hsc(KenedoPlatform::p()->getUrlBase());?>" target="_blank" rel="noopener"><?php echo KText::_('CHAT_JOURNAL_TRY', 'Try the assistant in your shop');?></a>
	<?php } ?>
</div>
