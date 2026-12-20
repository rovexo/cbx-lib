<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The detail of one recommendation, the body of the dialog. Left: what it is and why - the text, the
 * visitors' words with their conversations, the brief, the review for the software vendor, and the
 * notes of the people working on it. Right: the status buttons, who has it and by when, the payoff,
 * and the history. Every control answers with this template again (the controller's answerWorkflow()),
 * so what shows is what the server kept.
 */

$rec = $this->detail;
$id = (int) $rec->id;
$pill = $this->getStatusPill($rec->status);
$overdue = ConfigboxRecommendationWorkflow::isOverdue($rec);
$mayManage = ConfigboxRecommendationWorkflow::mayManage($rec);
$mayWork = ConfigboxRecommendationWorkflow::mayWork($rec);
$allowed = ConfigboxRecommendationWorkflow::getAllowedStatuses($rec);
$isVendor = ($rec->stakeholder === ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR);
$vendorPending = ConfigboxRecommendationWorkflow::awaitsVendorReview($rec) && !$this->relayOn;
$journalBase = 'index.php?option=com_configbox&controller=adminchatconversations';
$quickAssignees = $this->getQuickAssignees($rec);
$searchUrl = ConfigboxBackOfficeAccounts::getSearchUrl();
// Taking it yourself: a group's person without a supervisor, while nobody (or somebody else) has it.
$canTake = !ConfigboxRecommendationWorkflow::isSupervised() && $this->currentUserId > 0 && (int) $rec->assigned_to_id !== $this->currentUserId
	&& in_array($rec->status, ConfigboxRecommendationWorkflow::ACTIVE_STATUSES, true)
	&& in_array((string) $rec->stakeholder, ConfigboxRecommendationWorkflow::getAudiencesOf($this->currentUserId), true);
$quotes = array();
foreach ($rec->evidence as $evidence) {
	if ($evidence->quote !== null && $evidence->quote !== '') {
		$quotes[] = $evidence;
	}
}
?>
<div class="cbr-detail" data-cbr-detail-rec="<?php echo $id;?>" data-cbr-detail-status="<?php echo hsc($rec->status);?>">

	<div class="cbr-detail-head">
		<h3 class="cbr-detail-title"><?php echo hsc($rec->title);?></h3>
		<div class="cbr-row-chips">
			<span class="cadv-chip <?php echo hsc($pill['cssClass']);?> cbr-status-pill" data-cbr-detail-pill><?php echo hsc($pill['label']);?></span>
			<?php if ($overdue) { ?>
				<span class="cadv-chip cadv-hue-error"><span class="fa fa-clock" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATION_OVERDUE', 'Overdue');?></span>
			<?php } ?>
			<span class="cadv-chip cadv-hue-neutral"><?php echo hsc(isset($this->audienceLabels[$rec->stakeholder]) ? $this->audienceLabels[$rec->stakeholder] : $rec->stakeholder);?></span>
			<?php if ($rec->created_by_id !== null) { ?>
				<span class="cadv-chip cadv-hue-explain"><span class="fa fa-user-pen" aria-hidden="true"></span> <?php echo hsc(sprintf(KText::_('RECOMMENDATION_WRITTEN_BY', 'Written by %s'), $rec->created_by_name));?></span>
			<?php } else { ?>
				<span class="cadv-chip cadv-hue-analyzed"><?php echo KText::_('RECOMMENDATION_FROM_ANALYSIS', 'From the conversation analysis');?></span>
			<?php } ?>
			<?php if (!empty($rec->reopened_at) && in_array($rec->status, ConfigboxRecommendationWorkflow::ACTIVE_STATUSES, true)) { ?>
				<span class="cadv-chip cadv-hue-error"><?php echo KText::_('RECOMMENDATION_CAME_BACK', 'Came back');?></span>
			<?php } ?>
			<?php if ($rec->blocks_purchase == '1') { ?>
				<span class="cadv-chip cadv-severity-high"><?php echo KText::_('blocks purchases');?></span>
			<?php } ?>
			<?php if ($rec->severity) { ?>
				<span class="cadv-chip cadv-severity-<?php echo hsc($rec->severity);?>"><?php echo hsc($this->getSeverityLabel($rec->severity));?></span>
			<?php } ?>
			<?php if ($rec->fix_complexity) { ?>
				<span class="cadv-chip cadv-hue-neutral"><?php echo hsc($this->getFixLabel($rec->fix_complexity));?></span>
			<?php } ?>
		</div>
		<?php if ($rec->status === ConfigboxRecommendationWorkflow::STATUS_DISMISSED && $rec->status_note) { ?>
			<p class="cbr-detail-reason"><strong><?php echo KText::_('RECOMMENDATION_DISMISSED_BECAUSE', 'Dismissed because');?>:</strong> <?php echo hsc($rec->status_note);?></p>
		<?php } ?>
	</div>

	<p class="cbr-detail-error alert alert-danger" role="alert" data-cbr-detail-error hidden></p>
	<p class="cbr-detail-message alert alert-success" role="status" data-cbr-detail-message hidden></p>

	<div class="row g-4">

		<div class="col-lg-8 cbr-detail-main">

			<?php if ($rec->body) { ?>
				<div class="cbr-detail-body"><?php echo ConfigboxChatAdvisorHelper::renderModelText($rec->body);?></div>
			<?php } ?>

			<?php if ($rec->evidence_notes) { ?>
				<section class="cbr-section">
					<h4 class="cbr-section-title"><?php echo KText::_('RECOMMENDATION_FIELD_EVIDENCE_NOTES', 'What it is based on');?></h4>
					<p class="cbr-evidence-notes"><?php echo nl2br(hsc($rec->evidence_notes));?></p>
				</section>
			<?php } ?>

			<?php if (count($rec->evidence)) { ?>
				<section class="cbr-section">
					<h4 class="cbr-section-title"><?php echo KText::_('RECOMMENDATION_EVIDENCE_HEADING', 'What visitors said');?> <span class="badge rounded-pill text-bg-secondary" title="<?php echo hsc(KText::_('RECOMMENDATION_EVIDENCE_COUNT', 'Conversations behind it'));?>"><?php echo count($rec->evidence);?></span></h4>
					<?php foreach ($quotes as $evidence) { ?>
						<figure class="cadv-customer-question cbr-quote">
							<figcaption>
								<?php echo (isset($evidence->source) && $evidence->source === ConfigboxAgentJournalHelper::SOURCE_AGENT) ? KText::_('AGENTJOURNAL_EVIDENCE_AGENT', 'An AI agent said') : KText::_('A visitor asked');?>
								<?php if ($this->isJournalUser && $evidence->conversation_id) { ?>
									<a class="cadv-reference" href="<?php echo hsc(KLink::getRoute($journalBase.'&search='.urlencode($evidence->conversation_ref), false));?>" title="<?php echo hsc(KText::_('Open this conversation in the journal'));?>"><?php echo hsc($evidence->conversation_ref);?></a>
								<?php } else { ?>
									<span class="cadv-muted">(<?php echo hsc($evidence->conversation_ref);?>)</span>
								<?php } ?>
								<?php if (!empty($evidence->redacted_at)) { ?>
									<span class="cadv-chip cadv-hue-neutral"><?php echo KText::_('RECOMMENDATION_QUOTE_EDITED', 'edited for privacy');?></span>
								<?php } ?>
							</figcaption>
							<blockquote>&ldquo;<?php echo hsc($evidence->quote);?>&rdquo;</blockquote>
						</figure>
					<?php } ?>
					<?php if (count($quotes) < count($rec->evidence)) { ?>
						<p class="cadv-muted"><?php echo KText::_('RECOMMENDATION_EVIDENCE_WITHOUT_QUOTE', 'Conversations without a quote:');?>
							<?php foreach ($rec->evidence as $evidence) {
								if ($evidence->quote === null || $evidence->quote === '') { ?>
									<span class="cadv-reference"><?php echo hsc($evidence->conversation_ref);?></span>
							<?php }
							} ?>
						</p>
					<?php } ?>
				</section>
			<?php } ?>

			<?php if ($rec->dev_brief) { ?>
				<details class="cadv-brief cbr-collapsible">
					<summary><span class="fa fa-chevron-right cbr-chevron" aria-hidden="true"></span> <?php echo KText::_('Ready-made brief for a developer or AI coding agent');?></summary>
					<textarea class="cadv-brief-text" readonly rows="7"><?php
						$briefRefs = array();
						foreach ($rec->evidence as $evidence) {
							$briefRefs[] = $evidence->conversation_ref;
						}
						echo hsc($rec->title."\n\n".$rec->dev_brief.(count($briefRefs) ? "\n\nJournal references: ".implode(', ', $briefRefs) : ''));
					?></textarea>
					<button type="button" class="cadv-copy-button" data-cadv-copy>
						<span class="cadv-copy-idle"><?php echo KText::_('Copy');?></span>
						<span class="cadv-copy-done"><?php echo KText::_('Copied');?></span>
					</button>
				</details>
			<?php } ?>

			<?php // THE SOFTWARE VENDOR: while the relay is off, read it, take out what should not leave,
			      // then send it or keep it back. ?>
			<?php if ($isVendor && $vendorPending && $mayManage) { ?>
				<section class="cbr-section cbr-vendor" data-cbr-vendor>
					<h4 class="cbr-section-title"><span class="fa fa-paper-plane" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATION_VENDOR_REVIEW_TITLE', 'Before it goes to the software vendor');?></h4>
					<p class="cadv-muted"><?php echo KText::_('RECOMMENDATION_VENDOR_REVIEW_INTRO', 'This is what the vendor will get. Change the text, and take names or anything private out of what visitors said - or remove a quote completely. Your changes are kept here too.');?></p>
					<div class="mb-2">
						<label class="form-label" for="cbr-vendor-title-<?php echo $id;?>"><?php echo KText::_('RECOMMENDATION_FIELD_TITLE', 'Title');?></label>
						<input type="text" class="form-control" id="cbr-vendor-title-<?php echo $id;?>" name="title" value="<?php echo hsc($rec->title);?>" />
					</div>
					<div class="mb-2">
						<label class="form-label" for="cbr-vendor-body-<?php echo $id;?>"><?php echo KText::_('RECOMMENDATION_FIELD_BODY', 'What it is about');?></label>
						<textarea class="form-control" id="cbr-vendor-body-<?php echo $id;?>" name="body" rows="4"><?php echo hsc((string) $rec->body);?></textarea>
					</div>
					<?php if ($rec->customer_question !== null) { ?>
						<div class="mb-2">
							<label class="form-label" for="cbr-vendor-question-<?php echo $id;?>"><?php echo KText::_('RECOMMENDATION_FIELD_QUESTION', 'The question that sums it up');?></label>
							<input type="text" class="form-control" id="cbr-vendor-question-<?php echo $id;?>" name="customer_question" value="<?php echo hsc((string) $rec->customer_question);?>" />
						</div>
					<?php } ?>
					<?php foreach ($quotes as $evidence) { ?>
						<div class="cbr-vendor-quote" data-cbr-vendor-quote="<?php echo (int) $evidence->id;?>">
							<label class="form-label" for="cbr-vendor-quote-<?php echo (int) $evidence->id;?>"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_QUOTE_LABEL', 'Quote from %s'), $evidence->conversation_ref));?></label>
							<div class="input-group">
								<textarea class="form-control" id="cbr-vendor-quote-<?php echo (int) $evidence->id;?>" name="quote[<?php echo (int) $evidence->id;?>]" rows="2"><?php echo hsc($evidence->quote);?></textarea>
								<button type="button" class="btn btn-outline-danger" data-cbr-quote-remove aria-label="<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_QUOTE_REMOVE_LABEL', 'Remove the quote from %s'), $evidence->conversation_ref));?>">
									<span class="fa fa-times" aria-hidden="true"></span> <?php echo KText::_('ACCOUNT_LIST_REMOVE', 'Remove');?>
								</button>
							</div>
						</div>
					<?php } ?>
					<?php if (!ConfigboxChatVendorRelayHelper::sendsVerbatim()) { ?>
						<p class="cadv-muted"><?php echo KText::_('RECOMMENDATION_VENDOR_NO_QUOTES', 'Your settings send no visitor quotes to the vendor - only the text above and the numbers.');?></p>
					<?php } ?>
					<div class="cbr-actions">
						<button type="button" class="btn btn-outline-secondary btn-sm" data-cbr-task="vendorReviseAjax">
							<span class="cbr-idle"><?php echo KText::_('RECOMMENDATION_VENDOR_SAVE', 'Save the changes');?></span>
							<span class="cbr-busy"><span class="spinner-border spinner-border-sm" role="status"></span> <?php echo KText::_('RECOMMENDATIONS_SAVING', 'Saving…');?></span>
						</button>
						<button type="button" class="btn btn-primary btn-sm" data-cbr-task="vendorSendAjax" data-cbr-save-first="vendorReviseAjax">
							<span class="cbr-idle"><span class="fa fa-paper-plane" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATION_VENDOR_SEND', 'Send to the software vendor');?></span>
							<span class="cbr-busy"><span class="spinner-border spinner-border-sm" role="status"></span> <?php echo KText::_('RECOMMENDATION_VENDOR_SENDING', 'Sending…');?></span>
						</button>
						<button type="button" class="btn btn-outline-danger btn-sm" data-cbr-task="vendorKeepAjax" data-cbr-needs-note>
							<span class="cbr-idle"><?php echo KText::_('RECOMMENDATION_VENDOR_KEEP', 'Keep it back');?></span>
							<span class="cbr-busy"><span class="spinner-border spinner-border-sm" role="status"></span> <?php echo KText::_('RECOMMENDATIONS_SAVING', 'Saving…');?></span>
						</button>
					</div>
					<p class="form-text"><?php echo KText::_('RECOMMENDATION_VENDOR_KEEP_HINT', 'To keep it back, write why in the note on the right first.');?></p>
				</section>
			<?php } elseif ($isVendor && ($rec->vendor_review !== null || $rec->relay)) { ?>
				<section class="cbr-section">
					<h4 class="cbr-section-title"><span class="fa fa-paper-plane" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATION_VENDOR_STATE_TITLE', 'The software vendor');?></h4>
					<p class="mb-0">
						<?php if ((string) $rec->vendor_review === ConfigboxRecommendationWorkflow::VENDOR_DISMISSED) { ?>
							<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_STATE_KEPT', 'Kept back by %1$s on %2$s.'), $rec->vendor_reviewed_by_name, $this->formatTime($rec->vendor_reviewed_at)));?>
						<?php } elseif ((string) $rec->vendor_review === ConfigboxRecommendationWorkflow::VENDOR_SENT) { ?>
							<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_STATE_SENT_BY', 'Sent by %1$s on %2$s.'), $rec->vendor_reviewed_by_name, $this->formatTime($rec->vendor_reviewed_at)));?>
						<?php } elseif ($rec->relay && $rec->relay->sent_at) { ?>
							<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_STATE_SENT_AUTO', 'Sent automatically on %s.'), $this->formatTime($rec->relay->sent_at)));?>
						<?php } elseif ($rec->relay && $rec->relay->status === 'rejected') { ?>
							<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_REJECTED', 'The software vendor did not take it: %s'), (string) $rec->relay->last_error));?>
						<?php } elseif ($this->relayOn) { ?>
							<?php echo KText::_('RECOMMENDATION_VENDOR_STATE_NEXT_RUN', 'Goes out automatically with the next analysis run.');?>
						<?php } ?>
						<?php if ($rec->relay && $rec->relay->hub_id) { ?>
							<span class="cadv-muted"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_HUB_NUMBER', 'Their number: %s'), (int) $rec->relay->hub_id));?></span>
						<?php } ?>
					</p>
				</section>
			<?php } ?>

			<?php // THE NOTES - the people working on it, in order. ?>
			<section class="cbr-section cbr-notes" data-cbr-notes>
				<h4 class="cbr-section-title"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_NOTES_TITLE', 'Notes (%s)'), count($rec->notes)));?></h4>
				<?php if (!count($rec->notes)) { ?>
					<p class="cadv-muted cbr-notes-empty"><?php echo KText::_('RECOMMENDATION_NOTES_EMPTY', 'No notes yet. Whoever works on it writes here what they did and found.');?></p>
				<?php } ?>
				<ol class="cbr-thread">
					<?php foreach ($rec->notes as $note) {
						$noteInitials = '';
						foreach (array_slice(preg_split('/\s+/u', trim((string) $note->user_name)), 0, 2) as $part) {
							$noteInitials .= mb_strtoupper(mb_substr($part, 0, 1));
						}
						?>
						<li class="cbr-thread-item<?php echo ((int) $note->user_id === $this->currentUserId) ? ' cbr-thread-item--mine' : '';?>">
							<span class="cbr-avatar" aria-hidden="true"><?php echo hsc($noteInitials);?></span>
							<div class="cbr-thread-bubble">
								<div class="cbr-thread-meta"><strong><?php echo hsc($note->user_name);?></strong> <time class="cadv-muted" datetime="<?php echo hsc($note->created_at);?>"><?php echo hsc($this->formatTime($note->created_at));?></time></div>
								<div class="cbr-thread-text"><?php echo nl2br(hsc($note->note));?></div>
							</div>
						</li>
					<?php } ?>
				</ol>
				<?php if ($mayWork) { ?>
					<div class="cbr-note-form">
						<label class="visually-hidden" for="cbr-note-<?php echo $id;?>"><?php echo KText::_('RECOMMENDATION_NOTE_ADD_LABEL', 'Your note');?></label>
						<textarea class="form-control" id="cbr-note-<?php echo $id;?>" name="note_text" rows="2" placeholder="<?php echo hsc(KText::_('RECOMMENDATION_NOTE_PLACEHOLDER', 'What you did, found or need - kept on this recommendation'));?>"></textarea>
						<button type="button" class="btn btn-secondary btn-sm" data-cbr-task="noteAjax">
							<span class="cbr-idle"><?php echo KText::_('RECOMMENDATION_NOTE_ADD', 'Add the note');?></span>
							<span class="cbr-busy"><span class="spinner-border spinner-border-sm" role="status"></span> <?php echo KText::_('RECOMMENDATIONS_SAVING', 'Saving…');?></span>
						</button>
					</div>
				<?php } ?>
			</section>

		</div>

		<div class="col-lg-4 cbr-detail-side">

			<?php // STATUS ?>
			<section class="cbr-card" data-cbr-status-card>
				<h4 class="cbr-card-title"><?php echo KText::_('RECOMMENDATIONS_FILTER_STATUS', 'Status');?></h4>
				<p class="mb-2"><span class="cadv-chip <?php echo hsc($pill['cssClass']);?> cbr-status-pill"><?php echo hsc($pill['label']);?></span>
					<?php if ($rec->status_changed_at) { ?><span class="cadv-muted"><?php echo hsc($this->formatTime($rec->status_changed_at));?></span><?php } ?></p>
				<?php if ($allowed || ($vendorPending && $mayManage)) { ?>
					<label class="form-label" for="cbr-status-note-<?php echo $id;?>"><?php echo KText::_('RECOMMENDATION_STATUS_NOTE', 'Note with the change');?></label>
					<textarea class="form-control form-control-sm mb-2" id="cbr-status-note-<?php echo $id;?>" name="status_note" rows="2" placeholder="<?php echo hsc(KText::_('RECOMMENDATION_STATUS_NOTE_PLACEHOLDER', 'Optional - needed to dismiss'));?>"></textarea>
					<div class="cbr-status-buttons">
						<?php foreach ($allowed as $status) {
							$primary = in_array($status, array(ConfigboxRecommendationWorkflow::STATUS_COMPLETED, ConfigboxRecommendationWorkflow::STATUS_REVIEW), true)
								|| ($status === ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS && $rec->status === ConfigboxRecommendationWorkflow::STATUS_OPEN);
							$danger = ($status === ConfigboxRecommendationWorkflow::STATUS_DISMISSED);
							?>
							<button type="button" class="btn btn-sm <?php echo $danger ? 'btn-outline-danger' : ($primary ? 'btn-primary' : 'btn-outline-secondary');?>"
								data-cbr-task="statusAjax" data-cbr-status="<?php echo hsc($status);?>"<?php echo $danger ? ' data-cbr-needs-note' : '';?>>
								<span class="cbr-idle"><?php echo hsc($this->getStatusActionLabel($status, $rec));?></span>
								<span class="cbr-busy"><span class="spinner-border spinner-border-sm" role="status"></span> <?php echo KText::_('RECOMMENDATIONS_SAVING', 'Saving…');?></span>
							</button>
						<?php } ?>
					</div>
				<?php } elseif (!$mayWork) { ?>
					<p class="cadv-muted mb-0"><?php echo KText::_('RECOMMENDATION_READ_ONLY', 'You can read this one; the people it is handed to work on it.');?></p>
				<?php } ?>
			</section>

			<?php // WHO HAS IT, BY WHEN - not for the software vendor's: those are sent or kept back. ?>
			<?php if (!$isVendor) { ?>
			<section class="cbr-card" data-cbr-assign-card>
				<h4 class="cbr-card-title"><?php echo KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE', 'Who has it');?></h4>
				<p class="mb-2 cbr-who">
					<?php if ($rec->assigned_to_id !== null) { ?>
						<span class="fa fa-user" aria-hidden="true"></span> <strong><?php echo hsc($rec->assigned_to_name);?></strong><?php echo ((int) $rec->assigned_to_id === $this->currentUserId) ? ' '.KText::_('(you)') : '';?>
					<?php } else { ?>
						<span class="text-body-secondary"><?php echo KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_NONE', 'Nobody yet');?></span>
					<?php } ?>
				</p>
				<p class="mb-2 cbr-deadline<?php echo $overdue ? ' cbr-deadline--overdue' : '';?>">
					<span class="fa fa-calendar" aria-hidden="true"></span>
					<?php echo $rec->deadline ? hsc(sprintf(KText::_('RECOMMENDATION_DEADLINE_ON', 'Deadline %s'), $this->formatDate($rec->deadline))) : KText::_('RECOMMENDATION_NO_DEADLINE', 'No deadline');?>
				</p>

				<?php if ($canTake) { ?>
					<button type="button" class="btn btn-primary btn-sm" data-cbr-task="assignAjax" data-cbr-user="<?php echo (int) $this->currentUserId;?>">
						<span class="cbr-idle"><span class="fa fa-hand" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATION_TAKE', 'Take it');?></span>
						<span class="cbr-busy"><span class="spinner-border spinner-border-sm" role="status"></span> <?php echo KText::_('RECOMMENDATIONS_SAVING', 'Saving…');?></span>
					</button>
				<?php } ?>

				<?php if ($mayManage && in_array($rec->status, ConfigboxRecommendationWorkflow::ACTIVE_STATUSES, true)) { ?>
					<div class="cbr-assign-form" data-cbr-assign-form>
						<label class="form-label" for="cbr-assignee-<?php echo $id;?>"><?php echo KText::_('RECOMMENDATION_ASSIGN_TO', 'Hand it to');?></label>
						<select class="form-select form-select-sm mb-2" id="cbr-assignee-<?php echo $id;?>" name="assignee_quick" data-cbr-assignee-quick>
							<option value="0"><?php echo KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_NONE', 'Nobody yet');?></option>
							<?php foreach ($quickAssignees as $userId => $name) { ?>
								<option value="<?php echo hsc($userId);?>" <?php echo ((int) $rec->assigned_to_id === (int) $userId) ? 'selected' : '';?>><?php echo hsc($name);?></option>
							<?php } ?>
							<?php if ($rec->assigned_to_id !== null && !isset($quickAssignees[(string) (int) $rec->assigned_to_id])) { ?>
								<option value="<?php echo (int) $rec->assigned_to_id;?>" selected><?php echo hsc($rec->assigned_to_name);?></option>
							<?php } ?>
							<option value="other"><?php echo KText::_('RECOMMENDATION_ASSIGN_SOMEBODY_ELSE', 'Somebody else…');?></option>
						</select>
						<div class="mb-2" data-cbr-assignee-other hidden>
							<label class="form-label" for="cbr-assignee-search-<?php echo $id;?>"><?php echo KText::_('RECOMMENDATION_ASSIGN_SEARCH', 'Any account of your website');?></label>
							<select class="form-select form-select-sm" id="cbr-assignee-search-<?php echo $id;?>" name="assignee_search" data-picker-search-url="<?php echo hsc($searchUrl);?>" data-picker-min-chars="0" placeholder="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>">
								<option value=""><?php echo KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address');?></option>
							</select>
							<?php if (ConfigboxBackOfficeAccounts::getOfferedNote() !== '') { ?>
								<p class="form-text"><?php echo hsc(ConfigboxBackOfficeAccounts::getOfferedNote());?></p>
							<?php } ?>
						</div>
						<label class="form-label" for="cbr-deadline-<?php echo $id;?>"><?php echo KText::_('RECOMMENDATION_FIELD_DEADLINE', 'Deadline');?></label>
						<input type="date" class="form-control form-control-sm mb-2" id="cbr-deadline-<?php echo $id;?>" name="deadline" value="<?php echo hsc((string) $rec->deadline);?>" />
						<label class="form-label" for="cbr-assign-note-<?php echo $id;?>"><?php echo KText::_('RECOMMENDATION_ASSIGN_NOTE', 'A word for them (in the e-mail)');?></label>
						<textarea class="form-control form-control-sm mb-2" id="cbr-assign-note-<?php echo $id;?>" name="assign_note" rows="2"></textarea>
						<button type="button" class="btn btn-primary btn-sm" data-cbr-task="assignAjax">
							<span class="cbr-idle"><?php echo KText::_('RECOMMENDATION_ASSIGN_SAVE', 'Hand it over');?></span>
							<span class="cbr-busy"><span class="spinner-border spinner-border-sm" role="status"></span> <?php echo KText::_('RECOMMENDATIONS_SAVING', 'Saving…');?></span>
						</button>
					</div>
				<?php } ?>
			</section>
			<?php } ?>

			<?php // PAYOFF ?>
			<?php if ($rec->effect || $rec->effort) { ?>
				<section class="cbr-card">
					<h4 class="cbr-card-title"><?php echo KText::_('RECOMMENDATION_PAYOFF_TITLE', 'Payoff');?></h4>
					<div class="cbr-score" title="<?php echo hsc(KText::_('Effect: how much fixing this helps visitors (1-5). Effort: how much work it looks like (1-5). Payoff is effect divided by effort - what one unit of work buys. Higher = do first.'));?>">
						<div class="cbr-score-ratio"><?php echo hsc(ConfigboxCurrencyHelper::getFormattedDecimal($rec->ratio, 1, false));?>&times;</div>
						<div class="cbr-meter-row">
							<span><?php echo KText::_('effect');?> <?php echo (int) $rec->effect;?>/5</span>
							<span class="cbr-meter"><span style="width: <?php echo (int) $rec->effect * 20;?>%"></span></span>
						</div>
						<div class="cbr-meter-row">
							<span><?php echo KText::_('effort');?> <?php echo (int) $rec->effort;?>/5</span>
							<span class="cbr-meter cbr-meter--effort"><span style="width: <?php echo (int) $rec->effort * 20;?>%"></span></span>
						</div>
					</div>
					<p class="cadv-muted mb-0"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_FIRST_SEEN', 'First seen: %s'), $this->formatDate($rec->first_seen_at ?: $rec->created_at)));?> · <span class="fa fa-comments" aria-hidden="true"></span> <?php echo (int) $rec->occurrences;?></p>
				</section>
			<?php } ?>

			<?php // HISTORY ?>
			<details class="cbr-card cbr-collapsible cbr-history" <?php echo (count($rec->history) <= 4) ? 'open' : '';?>>
				<summary class="cbr-card-title"><span class="fa fa-chevron-right cbr-chevron" aria-hidden="true"></span> <?php echo hsc(sprintf(KText::_('RECOMMENDATION_HISTORY_TITLE', 'History (%s)'), count($rec->history)));?></summary>
				<?php if (!count($rec->history)) { ?>
					<p class="cadv-muted mb-0"><?php echo KText::_('RECOMMENDATION_HISTORY_EMPTY', 'Nothing changed yet.');?></p>
				<?php } ?>
				<ol class="cbr-timeline">
					<?php foreach (array_reverse($rec->history) as $entry) { ?>
						<li class="cbr-timeline-item cbr-timeline-item--<?php echo hsc($entry->event);?>">
							<span class="cbr-timeline-what"><?php echo hsc($this->describeHistory($entry));?></span>
							<time class="cadv-muted" datetime="<?php echo hsc($entry->created_at);?>"><?php echo hsc($this->formatTime($entry->created_at));?></time>
							<?php if ($entry->note) { ?>
								<span class="cbr-timeline-note"><?php echo nl2br(hsc($entry->note));?></span>
							<?php } ?>
						</li>
					<?php } ?>
				</ol>
			</details>

		</div>
	</div>

</div>
