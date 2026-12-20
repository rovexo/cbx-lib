<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */

$baseUrl = 'index.php?option=com_configbox&controller=adminchatconversations';

// A conversation's Close button brings the reader back to THIS list - same filters, same page.
$openSuffix = '&return='.KLink::base64UrlEncode($this->getListUrl(array('limitstart' => $this->offset)));

/*
 * THE STOCK LIST'S MARKUP (external/kenedo/tmpl/default-table.php): toolbar with the title and the
 * Filters button, the text under the title, the folded filter row, the list table, the pagination.
 * Why it is that list's markup and not that list: see the view class.
 */
?>
<?php // The generated attributes carry the admin init calls - see the insights template. ?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->pageTitle);?></h1>
		<?php // Folded until asked for; a filter in use is never hidden (KenedoViewHelper::addFilterToggle). ?>
		<?php echo KenedoViewHelper::addFilterToggle('', $this->isFiltered);?>
	</div>

	<div class="cb-after-title">
		<p class="text-body-secondary cadv-page-intro"><?php echo KText::_('CHAT_JOURNAL_INTRO', 'Every conversation visitors had with the AI assistant, the latest first. Open one to read it message by message and see what the assistant did. The coloured signals show at a glance where something went well or went wrong, and the filters narrow the list by product, date or signal.');?>
		<?php echo KText::_('AGENTJOURNAL_LIST_INTRO', 'Sessions of your customers\' own AI agents are listed with them and marked AI agent: one per connected assistant and day, with what was refused, where it went in circles and what it told you.');?></p>
	</div>

	<?php echo $this->sourceSwitchHtml;?>

	<?php echo $this->scheduleStatusHtml;?>

	<?php // data-cadv-list-url: the address of exactly what is on show - the script puts it into the
	      // address bar after it swapped the list in, so the rules of what a filtered journal's link
	      // looks like stay in getListUrl() alone. ?>
	<form class="cb-filters cb-filters--collapsible<?php echo $this->isFiltered ? ' cb-filters--active' : '';?> cadv-journal-filters" method="get" action="<?php echo hsc(KLink::getRoute($baseUrl, false));?>"
		data-cadv-list-url="<?php echo hsc($this->getListUrl(array('limitstart' => ($this->offset ? $this->offset : ''))));?>">
		<input type="hidden" name="option" value="com_configbox">
		<input type="hidden" name="controller" value="adminchatconversations">
		<input type="hidden" name="filter_period" value="<?php echo hsc((string) $this->filters['period']);?>">
		<?php if ($this->source !== ConfigboxAgentJournalHelper::SOURCE_BOTH) { ?>
			<input type="hidden" name="filter_source" value="<?php echo hsc($this->source);?>">
		<?php } ?>
		<?php if ($this->limit !== 50) { ?>
			<input type="hidden" name="limit" value="<?php echo (int) $this->limit;?>">
		<?php } ?>

		<div class="cb-filter cadv-filter-period"><?php echo $this->periodPickerHtml;?></div>

		<div class="cb-filter input-group cadv-filter-product">
			<select name="filter_product_id" class="cb-list-filter form-select" data-cadv-autosubmit aria-label="<?php echo hsc(KText::_('Product'));?>">
				<option value="0"><?php echo hsc(KenedoProperty::getFilterAllOptionLabel(KText::_('Product')));?></option>
				<?php foreach ($this->productOptions as $option) { ?>
					<option value="<?php echo (int) $option->id;?>" <?php echo ($this->filters['product_id'] == $option->id) ? 'selected' : '';?>>
						<?php echo hsc($option->title !== null ? $option->title : KText::_('(deleted product)').' #'.$option->id);?>
					</option>
				<?php } ?>
			</select>
		</div>

		<div class="cb-filter input-group cadv-filter-search">
			<input type="search" name="search" class="form-control cadv-search" value="<?php echo hsc((string) $this->filters['search']);?>"
				placeholder="<?php echo hsc(KText::_('Search conversations…'));?>"
				title="<?php echo hsc(KText::_('Search references, messages, replies, lessons, tools…'));?>"
				aria-label="<?php echo hsc(KText::_('Search references, messages, replies, lessons, tools…'));?>">
			<button type="submit" class="cb-list-filter-btn btn btn-outline-secondary"><?php echo KText::_('Filter');?></button>
		</div>

		<?php
		// Label, hue, and what the filter keeps - said in the words of what qualifies, after the
		// conditions in ConfigboxModelChatConversations::buildJournalWheres().
		$flagFilters = array(
			'with_errors'     => array(KText::_('With errors'),     'cadv-hue-error',
				KText::_('CHAT_JOURNAL_FILTER_TIP_ERRORS', 'Conversations with at least one turn that ended in a technical error instead of a proper answer.')),
			'with_wishes'     => array(KText::_('With wishes'),     'cadv-hue-wish',
				KText::_('CHAT_JOURNAL_FILTER_TIP_WISHES', 'Conversations in which the assistant put something on the wishlist - a feature, an option or information the shop could not offer. This includes gaps the assistant noticed on its own, without being asked.')),
			'with_unfulfilled'=> array(KText::_('With unfulfilled'), 'cadv-hue-unfulfilled',
				KText::_('CHAT_JOURNAL_FILTER_TIP_UNFULFILLED', 'Conversations in which a visitor asked for something the shop could not do. Narrower than With wishes - only the wishes a visitor\'s own request led to, the strongest sign of demand in the journal.')),
			'with_refusals'   => array(KText::_('With refusals'),   'cadv-hue-refusal',
				KText::_('CHAT_JOURNAL_FILTER_TIP_REFUSALS', 'Conversations in which the shop turned down at least one choice the assistant tried to make, for example an answer that does not exist or that the rules do not allow at that point.')),
			'with_stuck'      => array(KText::_('Did not stick'),   'cadv-hue-confirm',
				KText::_('CHAT_JOURNAL_FILTER_TIP_STUCK', 'Conversations in which the shop accepted a change, but when the assistant checked the configuration afterwards the change was not there. The assistant may have told the visitor about a change that never happened.')),
			'with_findings'   => array(KText::_('AGENTJOURNAL_FILTER_FINDINGS', 'Check findings'), 'cadv-hue-error',
				KText::_('CHAT_JOURNAL_FILTER_TIP_FINDINGS', 'Sessions of your customers\' AI agents in which the store\'s own checks noticed something - answers that do not add up, answers that lack what they promise, signs the agent was lost. Conversations with visitors never have findings.')),
			'with_unacted_cues' => array(KText::_('Ignored a cue'), 'cadv-hue-unfulfilled',
				KText::_('CHAT_JOURNAL_FILTER_TIP_UNACTED', 'Conversations with at least one turn in which it was already clear what to do - which line the visitor meant, or a removal waiting for their yes - and the assistant did nothing. Recorded for visitor conversations since version 3.8.15.')),
			'with_selections' => array(KText::_('Made selections'), 'cadv-hue-selection',
				KText::_('CHAT_JOURNAL_FILTER_TIP_SELECTIONS', 'Conversations in which the assistant changed at least one choice in the configuration.')),
			'in_cart'         => array(KText::_('Reached cart'),    'cadv-hue-cart',
				KText::_('CHAT_JOURNAL_FILTER_TIP_CART', 'Conversations in which the assistant or the AI agent put the configuration into the cart.')),
			'unhappy'         => array(KText::_('Unhappy visitor'), 'cadv-hue-negative',
				KText::_('CHAT_JOURNAL_FILTER_TIP_UNHAPPY', 'Conversations whose tone the analysis judged negative or mixed, from the visitor\'s own words. Only analysed conversations can match.')),
			'unanalyzed'      => array(KText::_('Unanalyzed'),      '',
				KText::_('CHAT_JOURNAL_FILTER_TIP_UNANALYZED', 'Conversations without a current review - never analysed, or the visitor carried on after the last analysis.')),
			'review_given_up' => array(KText::_('CHAT_JOURNAL_FILTER_GIVEN_UP', 'Review given up'), 'cadv-hue-error',
				KText::_('CHAT_JOURNAL_FILTER_TIP_GIVEN_UP', 'Conversations whose review failed several times, so that it is not tried again automatically. Open one to see why and to try again.')),
		);
		?>
		<?php // THE INFO ICON SITS NEXT TO THE PILL, NOT IN IT. Inside the <label>, a click on the icon
		      // would toggle the checkbox - reading the explanation would change the filter. The pill
		      // stays the label of its checkbox; the icon is a sibling with its own tab stop. ?>
		<div class="cadv-filter-pills" role="group" aria-label="<?php echo hsc(KText::_('Signals'));?>">
			<?php foreach ($flagFilters as $name => $filter) { ?>
				<span class="cadv-filter-pill-wrap" data-cadv-filter="<?php echo hsc($name);?>">
					<label class="cadv-filter-pill <?php echo $filter[1];?> <?php echo !empty($this->filters[$name]) ? 'cadv-filter-pill-active' : '';?>">
						<input type="checkbox" name="filter_<?php echo $name;?>" value="1" data-cadv-autosubmit
							<?php echo !empty($this->filters[$name]) ? 'checked' : '';?>>
						<?php echo hsc($filter[0]);?>
					</label>
					<?php echo ConfigboxViewAdminchatconversations::getHelpIcon($filter[0], $filter[2]);?>
				</span>
			<?php } ?>
			<?php if ($this->isFiltered) { ?>
				<a class="btn btn-sm btn-link cadv-filters-clear" href="<?php echo hsc(KLink::getRoute($baseUrl, false));?>"><?php echo KText::_('CHAT_JOURNAL_CLEAR_FILTERS', 'Clear all filters');?></a>
			<?php } ?>
		</div>
	</form>

	<?php
	// One list rather than nine hand-written blocks: adding a signal used to mean copying markup,
	// and the zero rule below had to be repeated per card.
	$statCards = array(
		array(KText::_('Conversations'), (int) $this->stats->conversations, ''),
		array(KText::_('Turns'),         (int) $this->stats->turns,        ''),
		array(KText::_('Selections'),    (int) $this->stats->selections,   'cadv-hue-selection'),
		array(KText::_('Carts'),         (int) $this->stats->carts,        'cadv-hue-cart'),
		array(KText::_('Refusals'),      (int) $this->stats->refusals,     'cadv-hue-refusal'),
		array(KText::_('Did not stick'), (int) $this->stats->stuck,        'cadv-hue-confirm'),
		array(KText::_('Ignored cues'),  (int) $this->stats->unactedCues,  'cadv-hue-unfulfilled'),
		array(KText::_('Wishes'),        (int) $this->stats->wishes,       'cadv-hue-wish'),
		array(KText::_('Unfulfilled'),   (int) $this->stats->unfulfilled,  'cadv-hue-unfulfilled'),
		array(KText::_('Errors'),        (int) $this->stats->errors,       'cadv-hue-error'),
		array(KText::_('Unanalyzed'),    (int) $this->stats->unanalyzed,   ''),
	);
	?>
	<?php // A COUNT OF ZERO IS GOOD NEWS AND MUST NOT LOOK LIKE AN ALARM. "0 Errors" rendered in
	      // alarm red was the first thing the eye landed on, which is precisely backwards: the hue
	      // exists to draw attention to something that HAPPENED. At zero the card goes neutral. ?>
	<?php // What a filter change replaces in effect: dimmed with a spinner over it while the new list
	      // loads (adminChatConversation::loadJournal). The spinner is laid over the cards, so
	      // showing it moves nothing. ?>
	<div class="cadv-journal-results">
	<span class="spinner-border cadv-journal-busy" role="status" aria-label="<?php echo hsc(KText::_('CHAT_JOURNAL_LOADING', 'Loading the conversations'));?>"></span>
	<div class="cadv-stat-cards">
		<?php foreach ($statCards as $card) { ?>
			<div class="cadv-stat-card <?php echo ($card[1] === 0) ? 'cadv-stat-zero' : hsc($card[2]);?>">
				<span class="cadv-stat-number"><?php echo $card[1];?></span>
				<span class="cadv-stat-label"><?php echo hsc($card[0]);?></span>
			</div>
		<?php } ?>
	</div>

	<?php if ($this->isFiltered) { ?>
		<p class="cadv-muted cadv-stats-scope"><?php echo KText::_('The numbers above describe the filtered list below. Clear the filters for the whole journal.');?></p>
	<?php } ?>

	<?php if (!count($this->conversations)) { ?>
		<p class="cadv-empty"><?php echo ($this->source === ConfigboxAgentJournalHelper::SOURCE_AGENT)
			? KText::_('AGENTJOURNAL_LIST_EMPTY', 'No sessions of AI agents match. They appear here once a customer\'s assistant has worked in your store.')
			: KText::_('No conversations match. The journal fills up as visitors talk to the advisor.');?></p>
	<?php } else { ?>

	<div class="cb-list-table-scroll">
	<table class="table cb-list-table cb-list--static cadv-table">
		<thead>
			<tr>
				<th><?php echo KText::_('Reference');?></th>
				<th><?php echo KText::_('Last Activity');?></th>
				<th><?php echo KText::_('Product');?></th>
				<th><?php echo KText::_('Turns');?></th>
				<th><?php echo KText::_('Signals');?></th>
				<th><?php echo KText::_('Tone');?></th>
				<th><?php echo KText::_('Tokens');?></th>
				<th><?php echo KText::_('Analyzed');?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($this->conversations as $conversation) { ?>
				<?php // The whole row opens the conversation (data-cadv-open + the module's
				      // delegated handler); the reference link stays for middle-click/copy. ?>
				<tr class="cb-list-row" data-item-id="<?php echo (int) $conversation->id;?>" data-cadv-open="<?php echo hsc(KLink::getRoute($baseUrl.'&id='.(int) $conversation->id.$openSuffix, false));?>">
					<td>
						<a class="cadv-reference" href="<?php echo hsc(KLink::getRoute($baseUrl.'&id='.(int) $conversation->id.$openSuffix, false));?>">
							<?php echo hsc($conversation->reference);?>
						</a>
						<?php if ($conversation->persona === ConfigboxAgentJournalHelper::PERSONA) { ?>
							<?php echo ConfigboxAgentJournalHelper::renderSourceBadge(ConfigboxAgentJournalHelper::SOURCE_AGENT);?>
							<div class="cadv-muted cadv-agent-who"><?php echo hsc(trim((string) $conversation->connection_name.' · '.trim((string) $conversation->actor_name.((string) $conversation->actor_company !== '' ? ', '.$conversation->actor_company : '')), ' ·'));?></div>
						<?php } ?>
					</td>
					<td class="cadv-time"><?php echo hsc($conversation->updated_at);?></td>
					<td><?php echo hsc($conversation->product_title !== null ? $conversation->product_title : ($conversation->product_id ? '#'.$conversation->product_id : '—'));?></td>
					<td class="cadv-number"><?php echo (int) $conversation->turn_count;?></td>
					<td class="cadv-signals">
						<?php if ($conversation->selection_count > 0) { ?>
							<span class="cadv-chip cadv-hue-selection" title="<?php echo hsc(KText::_('Selections the assistant made'));?>">&#10003; <?php echo (int) $conversation->selection_count;?></span>
						<?php } ?>
						<?php if ($conversation->added_to_cart == '1') { ?>
							<span class="cadv-chip cadv-hue-cart" title="<?php echo hsc(KText::_('Configuration reached the cart'));?>"><?php echo KText::_('cart');?></span>
						<?php } ?>
						<?php if ($conversation->refusal_count > 0) { ?>
							<span class="cadv-chip cadv-hue-refusal" title="<?php echo hsc(KText::_('Selection attempts the API refused'));?>"><?php echo KText::_('refused');?> <?php echo (int) $conversation->refusal_count;?></span>
						<?php } ?>
						<?php if ($conversation->stuck_count > 0) { ?>
							<span class="cadv-chip cadv-hue-confirm" title="<?php echo hsc(KText::_('Changes the engine accepted that the read-back did not find'));?>"><?php echo KText::_('did not stick');?> <?php echo (int) $conversation->stuck_count;?></span>
						<?php } ?>
						<?php if (!empty($conversation->finding_count)) { ?>
							<span class="cadv-chip cadv-hue-error" title="<?php echo hsc(KText::_('AGENTJOURNAL_FINDINGS_CHIP_TITLE', 'What the store\'s own checks noticed in this session'));?>"><?php echo KText::_('AGENTJOURNAL_FINDINGS_CHIP', 'findings');?> <?php echo (int) $conversation->finding_count;?></span>
						<?php } ?>
						<?php if ($conversation->unacted_cue_count > 0) { ?>
							<span class="cadv-chip cadv-hue-unfulfilled" title="<?php echo hsc(KText::_('Turns where the server had resolved what to act on and the assistant called nothing'));?>"><?php echo KText::_('ignored cue');?> <?php echo (int) $conversation->unacted_cue_count;?></span>
						<?php } ?>
						<?php if ($conversation->wish_count > 0) { ?>
							<span class="cadv-chip cadv-hue-wish" title="<?php echo hsc(KText::_('Capability wishes the assistant reported'));?>"><?php echo KText::_('wish');?> <?php echo (int) $conversation->wish_count;?></span>
						<?php } ?>
						<?php if ($conversation->unfulfilled_count > 0) { ?>
							<span class="cadv-chip cadv-hue-unfulfilled" title="<?php echo hsc(KText::_('Visitor requests the advisor could not fulfil'));?>"><?php echo KText::_('unfulfilled');?> <?php echo (int) $conversation->unfulfilled_count;?></span>
						<?php } ?>
						<?php if ($conversation->error_count > 0) { ?>
							<span class="cadv-chip cadv-hue-error" title="<?php echo hsc(KText::_('Turns that ended in an error'));?>"><?php echo KText::_('error');?> <?php echo (int) $conversation->error_count;?></span>
						<?php } ?>
					</td>
					<td>
						<?php if ($conversation->satisfaction && $conversation->satisfaction !== 'no-indication') { ?>
							<span class="cadv-chip cadv-hue-<?php echo hsc($conversation->satisfaction);?>" title="<?php echo hsc((string) $conversation->satisfaction_note);?>"><?php echo hsc(ConfigboxChatAdvisorHelper::getSatisfactionLabel($conversation->satisfaction));?></span>
						<?php } elseif ($conversation->satisfaction === 'no-indication') { ?>
							<span class="cadv-muted" title="<?php echo hsc((string) $conversation->satisfaction_note);?>"><?php echo KText::_('no indication');?></span>
						<?php } else { ?>
							<span class="cadv-muted">&mdash;</span>
						<?php } ?>
					</td>
					<td class="cadv-number cadv-muted"><?php echo (int) $conversation->tokens_in;?> / <?php echo (int) $conversation->tokens_out;?></td>
					<td>
						<?php $failure = empty($conversation->review_failed_at) ? null : ConfigboxChatReviewAttemptsHelper::getState((int) $conversation->id); ?>
						<?php if ($failure && $failure['givenUp']) { ?>
							<span class="cadv-chip cadv-hue-error cadv-review-given-up" title="<?php echo hsc($failure['reason']);?>"><?php echo KText::_('CHAT_REVIEW_CHIP_GIVEN_UP', 'given up');?></span>
						<?php } elseif ($conversation->lessons_learned_at && $conversation->lessons_learned_at < $conversation->updated_at) { ?>
							<span class="cadv-chip cadv-hue-unfulfilled" title="<?php echo hsc(KText::sprintf('Analysed %s, but the conversation continued until %s - the review is out of date.', $conversation->lessons_learned_at, $conversation->updated_at));?>"><?php echo KText::_('stale');?></span>
						<?php } elseif ($conversation->lessons_learned_at) { ?>
							<span class="cadv-chip cadv-hue-analyzed" title="<?php echo hsc($conversation->lessons_learned_at);?>">&#10003;</span>
						<?php } else { ?>
							<span class="cadv-muted">&mdash;</span>
						<?php } ?>
					</td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
	</div>

	<?php // The stock list's pagination: the page size, then the pages - as real links here, which the
	      // script loads in place; without it they are plain page loads of the same address. ?>
	<?php if ($this->total > 5) { ?>
		<div class="cb-pagination">
			<div class="cb-pagination-limit">
				<label class="form-label"><?php echo KText::_('Items per page');?></label>
				<select class="form-select cb-pagination-limit-select" data-cadv-limit data-url="<?php echo hsc($this->getListUrl(array('limit' => '__LIMIT__', 'limitstart' => 0)));?>">
					<?php foreach (ConfigboxViewAdminchatconversations::PAGE_SIZES as $size) { ?>
						<option value="<?php echo (int) $size;?>" <?php echo ($size == $this->limit) ? 'selected="selected"' : '';?>><?php echo (int) $size;?></option>
					<?php } ?>
				</select>
			</div>
			<?php if ($this->total > $this->limit) { ?>
				<nav class="cb-pagination-pages" aria-label="<?php echo hsc(KText::_('Go to page'));?>">
					<ul class="pagination">
						<?php for ($start = 0, $page = 1; $start < $this->total; $start += $this->limit, $page++) { ?>
							<li class="page-item<?php echo ($start == $this->offset) ? ' active' : '';?>">
								<a class="page-link" href="<?php echo hsc($this->getListUrl(array('limitstart' => $start)));?>"><?php echo (int) $page;?></a>
							</li>
						<?php } ?>
					</ul>
				</nav>
			<?php } ?>
		</div>
	<?php } ?>

	<?php } ?>

	</div>

</div>
