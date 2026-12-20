<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */

// Back to the journal list the reader came from, with its filters and page (see the view).
$listUrl = $this->closeUrl;

// A session of a customer's AI agent has its own page.
if ($this->conversation && $this->isAgentSession) {
	$this->renderView('agent');
	return;
}
?>
<?php // The generated attributes carry the admin init calls - see the insights template. ?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if (!$this->conversation) { ?>
		<p class="cadv-empty"><?php echo KText::_('This conversation does not exist (anymore).');?></p>
		<p><a href="<?php echo hsc($listUrl);?>">&laquo; <?php echo KText::_('Back to the journal');?></a></p>
	<?php } else { $conversation = $this->conversation; ?>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($conversation->reference);?></h1>
		<div class="cb-task-buttons">
			<?php // A conversation a shop team wants us to look at, in a form they can attach to a
			      // mail or a ticket. A screenshot loses the tool calls, which are the half that
			      // says what happened. ?>
			<a class="btn btn-outline-secondary" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations&task=export&id='.(int) $conversation->id, false));?>">
				<?php echo KText::_('Export as Markdown');?>
			</a>
			<a class="btn btn-outline-secondary cadv-close" href="<?php echo hsc($listUrl);?>"><?php echo KText::_('Close');?></a>
		</div>
	</div>

	<div class="cadv-detail-header">
		<div class="cadv-header-signals">
			<?php if ($conversation->selection_count > 0) { ?><span class="cadv-chip cadv-hue-selection">&#10003; <?php echo (int) $conversation->selection_count;?> <?php echo KText::_('selections');?></span><?php } ?>
			<?php if ($conversation->added_to_cart == '1') { ?><span class="cadv-chip cadv-hue-cart"><?php echo KText::_('reached the cart');?></span><?php } ?>
			<?php if ($conversation->refusal_count > 0) { ?><span class="cadv-chip cadv-hue-refusal"><?php echo (int) $conversation->refusal_count;?> <?php echo KText::_('refusals');?></span><?php } ?>
			<?php if ($conversation->stuck_count > 0) { ?><span class="cadv-chip cadv-hue-confirm"><?php echo (int) $conversation->stuck_count;?> <?php echo KText::_('did not stick');?></span><?php } ?>
			<?php if ($conversation->unacted_cue_count > 0) { ?><span class="cadv-chip cadv-hue-unfulfilled"><?php echo (int) $conversation->unacted_cue_count;?> <?php echo KText::_('ignored cues');?></span><?php } ?>
			<?php if ($conversation->wish_count > 0) { ?><span class="cadv-chip cadv-hue-wish"><?php echo (int) $conversation->wish_count;?> <?php echo KText::_('wishes');?></span><?php } ?>
			<?php if ($conversation->unfulfilled_count > 0) { ?><span class="cadv-chip cadv-hue-unfulfilled"><?php echo (int) $conversation->unfulfilled_count;?> <?php echo KText::_('unfulfilled');?></span><?php } ?>
			<?php if ($conversation->error_count > 0) { ?><span class="cadv-chip cadv-hue-error"><?php echo (int) $conversation->error_count;?> <?php echo KText::_('errors');?></span><?php } ?>
		</div>
	</div>

	<div class="cadv-meta-grid">
		<div><span class="cadv-meta-label"><?php echo KText::_('Product');?></span> <?php echo hsc($conversation->product_title !== null ? $conversation->product_title : '#'.$conversation->product_id);?> <span class="cadv-muted">(#<?php echo (int) $conversation->product_id;?>)</span></div>
		<div><span class="cadv-meta-label"><?php echo KText::_('Cart position');?></span> #<?php echo (int) $conversation->cart_position_id;?></div>
		<div><span class="cadv-meta-label"><?php echo KText::_('Visitor');?></span> <?php echo hsc($this->userDisplay);?></div>
		<div><span class="cadv-meta-label"><?php echo KText::_('Started');?></span> <?php echo hsc($conversation->created_at);?></div>
		<div><span class="cadv-meta-label"><?php echo KText::_('Last activity');?></span> <?php echo hsc($conversation->updated_at);?></div>
		<div><span class="cadv-meta-label"><?php echo KText::_('Model');?></span> <?php echo hsc($conversation->model);?> (<?php echo hsc($conversation->persona);?>)</div>
		<div><span class="cadv-meta-label"><?php echo KText::_('Tokens in/out');?></span> <?php echo (int) $conversation->tokens_in;?> / <?php echo (int) $conversation->tokens_out;?></div>
		<?php if ($conversation->page_url) { ?>
			<div class="cadv-meta-wide"><span class="cadv-meta-label"><?php echo KText::_('Page');?></span> <a href="<?php echo hsc($conversation->page_url);?>" target="_blank" rel="noopener"><?php echo hsc($conversation->page_url);?></a></div>
		<?php } ?>
	</div>

	<?php // The lessons panel lives in its own template so the analysis can re-render exactly it,
	      // and only it, when the AJAX call comes back. See tmpl/lessons.php. ?>
	<?php $this->renderView('lessons');?>

	<div class="cadv-timeline">
		<?php foreach ($this->turns as $turn) { ?>

			<div class="cadv-turn">

				<div class="cadv-turn-meta">
					<span class="cadv-turn-number"><?php echo KText::_('Turn');?> <?php echo (int) $turn->ordering;?></span>
					<span class="cadv-muted"><?php echo hsc($turn->created_at);?> &middot; <?php echo (int) $turn->tokens_in;?>/<?php echo (int) $turn->tokens_out;?> tok &middot; <?php echo hsc(ConfigboxCurrencyHelper::getFormattedDecimal($turn->duration_ms / 1000, 1, false));?> s</span>
					<?php // WHERE THEY WERE. It decides which tools existed at all, so it is the first
					      // thing worth knowing about a turn that did nothing. Only recorded since 3.8.15. ?>
					<?php if ($turn->surface) { ?>
						<span class="cadv-turn-surface"><?php echo hsc(ConfigboxChatAdvisorHelper::getSurfaceLabel($turn->surface));?></span>
					<?php } ?>
				</div>

				<div class="cadv-bubble cadv-bubble-visitor"><?php echo nl2br(hsc($turn->visitor_message));?></div>

				<?php // WHAT THE MODEL WAS TOLD, verbatim, next to what it did with it. Shut by default:
				      // it is a debugging surface, and it is long. ?>
				<?php if ($turn->prompt_note) { ?>
					<details class="cadv-selections cadv-prompt-note">
						<summary>
							<span class="cadv-selections-label"><?php echo KText::_('State note the server put in front of the model');?></span>
							<span class="cadv-act-toggle">
								<span class="cadv-act-toggle-show"><?php echo KText::_('Details');?></span>
								<span class="cadv-act-toggle-hide"><?php echo KText::_('Hide');?></span>
							</span>
						</summary>
						<?php // Its own class, NOT .cadv-act-json: that one means "the raw input of a tool
						      // call", and the one-card spec counts any of them outside an action card as
						      // the timeline having come apart. The state note is neither. Same look. ?>
						<pre class="cadv-note-text"><?php echo hsc($turn->prompt_note);?></pre>
					</details>
				<?php } ?>

				<?php // ONE card per thing that happened. The journal stores a tool call and what it
				      // meant as two rows; buildTimeline() pairs them back, so a wishlist item or a
				      // selection appears once - human reading on the summary, raw tool input behind
				      // the expander. ?>
				<?php foreach ($turn->timeline as $entry) { ?>

					<?php if ($entry['kind'] === 'reasoning') { ?>

						<?php // The model writes Markdown; rendered, not shown as asterisks. ?>
						<div class="cadv-reasoning">&#8618; <?php echo ConfigboxChatAdvisorHelper::renderModelText($entry['event']->detail);?></div>

					<?php } elseif ($entry['kind'] === 'banner') { ?>

						<div class="cadv-error-banner">
							<?php echo ($entry['event']->event_type === 'dropped_confirmation') ? KText::_('Confirmation flag dropped') : KText::_('Error');?>
							&mdash; <?php echo hsc((string) $entry['event']->detail);?>
						</div>

					<?php } else { ?>

						<?php
						$card = $this->getActionCard($entry);
						$hasBody = ($card['details'] !== '' || $card['quote'] !== '' || $card['payload'] !== '');
						?>

						<?php // Without a body there is nothing to expand, so it renders as a plain
						      // card rather than a <details> that opens onto nothing. ?>
						<<?php echo $hasBody ? 'details' : 'div';?> class="cadv-act <?php echo hsc($card['hue']);?> <?php echo hsc(isset($card['pillModifier']) ? $card['pillModifier'] : '');?>">

							<<?php echo $hasBody ? 'summary' : 'div';?> class="cadv-act-head">
								<span class="cadv-act-icon" aria-hidden="true"><?php echo $card['icon'];?></span>
								<span class="cadv-act-pill"><?php echo hsc($card['pill']);?></span>
								<span class="cadv-act-title"><?php echo hsc($card['title']);?></span>
								<?php if ($card['outcome'] !== '') { ?>
									<span class="cadv-act-outcome"><?php echo hsc($card['outcome']);?></span>
								<?php } ?>
								<?php // A bare chevron was too quiet to read as a control - the cards look like
								      // rendered output, so nothing said they open. It is a labelled chip now,
								      // and the label says which way it goes. ?>
								<?php if ($hasBody) { ?>
									<span class="cadv-act-toggle">
										<span class="cadv-act-toggle-show"><?php echo KText::_('Details');?></span>
										<span class="cadv-act-toggle-hide"><?php echo KText::_('Hide');?></span>
									</span>
								<?php } ?>
							</<?php echo $hasBody ? 'summary' : 'div';?>>

							<?php if ($hasBody) { ?>
								<div class="cadv-act-body">

									<?php if ($card['details'] !== '') { ?>
										<div class="cadv-act-details"><?php echo nl2br(hsc($card['details']));?></div>
									<?php } ?>

									<?php if ($card['quote'] !== '') { ?>
										<blockquote class="cadv-act-quote">
											<span class="cadv-act-quote-label"><?php echo KText::_('Visitor asked');?></span>
											&bdquo;<?php echo hsc($card['quote']);?>&ldquo;
										</blockquote>
									<?php } ?>

									<?php if ($card['payload'] !== '') { ?>
										<div class="cadv-act-raw">
											<span class="cadv-act-raw-label">
												<?php echo KText::_('Raw call');?>
												<?php if ($card['toolName'] !== '') { ?><code><?php echo hsc($card['toolName']);?></code><?php } ?>
											</span>
											<pre class="cadv-act-json"><?php echo hsc($card['payload']);?></pre>
										</div>
									<?php } ?>

								</div>
							<?php } ?>

						</<?php echo $hasBody ? 'details' : 'div';?>>

					<?php } ?>

				<?php } ?>

				<?php if ($turn->error) { ?>
					<div class="cadv-error-banner"><?php echo KText::_('Error');?>: <?php echo hsc($turn->error);?></div>
				<?php } ?>

				<?php if ($turn->reply) { ?>
					<div class="cadv-bubble cadv-bubble-assistant"><?php echo ConfigboxChatAdvisorHelper::renderModelText($turn->reply);?></div>
				<?php } ?>

				<?php if ($turn->before !== $turn->after) { ?>
					<details class="cadv-selections">
						<summary>
							<span class="cadv-selections-label"><?php echo KText::_('Selections changed in this turn');?></span>
							<span class="cadv-act-toggle">
								<span class="cadv-act-toggle-show"><?php echo KText::_('Details');?></span>
								<span class="cadv-act-toggle-hide"><?php echo KText::_('Hide');?></span>
							</span>
						</summary>
						<div class="cadv-selections-columns">
							<div>
								<h4><?php echo KText::_('Before');?></h4>
								<?php foreach ($turn->before as $line) { ?>
									<div class="cadv-selection-line <?php echo in_array($line, $turn->after, true) ? '' : 'cadv-selection-gone';?>"><?php echo hsc($line);?></div>
								<?php } ?>
							</div>
							<div>
								<h4><?php echo KText::_('After');?></h4>
								<?php foreach ($turn->after as $line) { ?>
									<div class="cadv-selection-line <?php echo in_array($line, $turn->before, true) ? '' : 'cadv-selection-new';?>"><?php echo hsc($line);?></div>
								<?php } ?>
							</div>
						</div>
					</details>
				<?php } else { ?>
					<details class="cadv-selections">
						<summary class="cadv-muted">
							<span class="cadv-selections-label"><?php echo KText::_('Selections (unchanged)');?></span>
							<span class="cadv-act-toggle">
								<span class="cadv-act-toggle-show"><?php echo KText::_('Details');?></span>
								<span class="cadv-act-toggle-hide"><?php echo KText::_('Hide');?></span>
							</span>
						</summary>
						<div class="cadv-selections-columns">
							<div>
								<?php foreach ($turn->after as $line) { ?>
									<div class="cadv-selection-line"><?php echo hsc($line);?></div>
								<?php } ?>
							</div>
						</div>
					</details>
				<?php } ?>

			</div>

		<?php } ?>
	</div>

	<?php } ?>

</div>
