<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The conversations, over the transcript: search across everything said, one row per conversation (built by the
 * script from listConversations), and how long they are kept.
 *
 * Hooks: .cb-assistant-history-panel, .cb-assistant-history-query, .cb-assistant-history-list, .cb-assistant-history-note.
 *
 * @var ConfigboxViewAdminassistant $this
 */
?>
<section class="cb-assistant-history-panel" hidden aria-label="<?php echo hsc(KText::_('Your conversations'));?>">

	<div class="cb-assistant-history-search">
		<?php echo ConfigboxViewAdminassistant::getIcon('search');?>
		<input type="search" class="cb-assistant-history-query" autocomplete="off"
			placeholder="<?php echo hsc(KText::_('Search your conversations'));?>"
			aria-label="<?php echo hsc(KText::_('Search your conversations'));?>">
	</div>

	<ul class="cb-assistant-history-list"></ul>

	<p class="cb-assistant-history-note" hidden></p>

</section>
