<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */

/*
 * One session of a customer's own AI agent: a connection on one day.
 *
 * The same page as a conversation - title, signals, who and when, the review - and read like one:
 * every call the assistant made is a message of its own with the store's answer under it. Between
 * them: what the store's own checks noticed on a call, the feedback the agent gave before it added
 * to the cart or a quote, the problems it reported, and dead ends. Above the calls, the checks'
 * findings once more as a list, the worst first, each linked to the calls it is about.
 *
 * A session from before calls were kept (3.8.63) shows the agent activity log's entries instead.
 *
 * @see ConfigboxAgentJournalHelper::getSteps()
 */

$session = $this->conversation;
$listUrl = $this->closeUrl;

$kinds = ConfigboxAgentJournalHelper::getReportKinds();

$findings = ConfigboxAgentJournalHelper::getFindings($this->steps);

$severityLabels = array(
	'high'   => array(KText::_('AGENTJOURNAL_SEVERITY_HIGH', 'Serious'), 'cadv-hue-error'),
	'medium' => array(KText::_('AGENTJOURNAL_SEVERITY_MEDIUM', 'Worth a look'), 'cadv-hue-unfulfilled'),
	'low'    => array(KText::_('AGENTJOURNAL_SEVERITY_LOW', 'Minor'), 'cadv-hue-neutral'),
);

$kindLabels = array(
	'state'    => KText::_('AGENTJOURNAL_KIND_STATE', 'Answers that do not add up'),
	'contract' => KText::_('AGENTJOURNAL_KIND_CONTRACT', 'An answer lacks something'),
	'flow'     => KText::_('AGENTJOURNAL_KIND_FLOW', 'The assistant seemed lost'),
);

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

$foundLabels = array(
	'yes'    => KText::_('AGENTJOURNAL_FOUND_YES', 'found what was needed'),
	'partly' => KText::_('AGENTJOURNAL_FOUND_PARTLY', 'found part of what was needed'),
	'no'     => KText::_('AGENTJOURNAL_FOUND_NO', 'did not find what was needed'),
);
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($session->reference);?> <?php echo ConfigboxAgentJournalHelper::renderSourceBadge(ConfigboxAgentJournalHelper::SOURCE_AGENT);?></h1>
		<div class="cb-task-buttons">
			<a class="btn btn-outline-secondary" href="<?php echo hsc($this->activityUrl);?>"><?php echo KText::_('AGENTJOURNAL_OPEN_ACTIVITY', 'Everything this assistant did that day');?></a>
			<a class="btn btn-outline-secondary cadv-close" href="<?php echo hsc($listUrl);?>"><?php echo KText::_('Close');?></a>
		</div>
	</div>

	<div class="cb-after-title">
		<p class="text-body-secondary cadv-page-intro"><?php echo KText::_('AGENTJOURNAL_SESSION_INTRO_FULL', 'What one connected AI assistant did in your store on one day, and what it said about it. Every request it made is listed with what your store answered. Your store checks each answer on its own and marks what does not add up - whether or not the assistant noticed.');?></p>
	</div>

	<div class="cadv-detail-header">
		<div class="cadv-header-signals">
			<?php if ($session->selection_count > 0) { ?><span class="cadv-chip cadv-hue-selection">&#10003; <?php echo (int) $session->selection_count;?> <?php echo KText::_('selections');?></span><?php } ?>
			<?php if ($session->added_to_cart == '1') { ?><span class="cadv-chip cadv-hue-cart"><?php echo KText::_('reached the cart');?></span><?php } ?>
			<?php if ($session->refusal_count > 0) { ?><span class="cadv-chip cadv-hue-refusal"><?php echo (int) $session->refusal_count;?> <?php echo KText::_('AGENTJOURNAL_SIGNAL_REFUSED', 'refused');?></span><?php } ?>
			<?php if ($session->error_count > 0) { ?><span class="cadv-chip cadv-hue-error"><?php echo (int) $session->error_count;?> <?php echo KText::_('AGENTJOURNAL_SIGNAL_FAILED', 'failed');?></span><?php } ?>
			<?php if ($session->stuck_count > 0) { ?><span class="cadv-chip cadv-hue-confirm"><?php echo (int) $session->stuck_count;?> <?php echo KText::_('AGENTJOURNAL_SIGNAL_DEADENDS', 'dead ends');?></span><?php } ?>
			<?php if (count($findings)) { ?><span class="cadv-chip cadv-hue-error"><?php echo count($findings);?> <?php echo KText::_('AGENTJOURNAL_SIGNAL_FINDINGS', 'check findings');?></span><?php } ?>
			<?php if ($session->wish_count > 0) { ?><span class="cadv-chip cadv-hue-wish"><?php echo (int) $session->wish_count;?> <?php echo KText::_('AGENTJOURNAL_SIGNAL_REPORTS', 'reports');?></span><?php } ?>
		</div>
	</div>

	<div class="cadv-meta-grid">
		<div><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_META_ASSISTANT', 'Assistant');?></span> <?php echo hsc((string) $session->connection_name !== '' ? $session->connection_name : KText::_('AGENTJOURNAL_META_UNNAMED', 'unnamed connection'));?></div>
		<div><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_META_FOR', 'Acting for');?></span> <?php echo hsc(trim((string) $session->actor_name.((string) $session->actor_company !== '' ? ', '.$session->actor_company : '')) ?: '#'.(int) $session->user_id);?></div>
		<div><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_META_DAY', 'Day');?></span> <?php echo hsc((string) $session->session_day);?> <span class="cadv-muted">(UTC)</span></div>
		<div><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_META_CALLS', 'Steps taken');?></span> <?php echo (int) $session->turn_count;?></div>
		<div><span class="cadv-meta-label"><?php echo KText::_('Last activity');?></span> <?php echo hsc($session->updated_at);?></div>
		<?php if ($session->product_id) { ?>
			<div><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_META_PRODUCT', 'Last product');?></span> <?php echo hsc($session->product_title !== null ? $session->product_title : '#'.$session->product_id);?></div>
		<?php } ?>
	</div>

	<?php $this->renderView('lessons');?>

	<?php if (count($findings)) { ?>

		<h2 class="cadv-agent-steps-title"><?php echo KText::_('AGENTJOURNAL_FINDINGS_TITLE', 'What your store\'s own checks noticed');?></h2>
		<p class="cadv-muted cadv-agent-findings-intro"><?php echo KText::_('AGENTJOURNAL_FINDINGS_INTRO', 'These are not opinions of a review: your store compared its own answers and found that something does not fit. The review on this page explains what each means.');?></p>

		<ul class="cadv-agent-findings">
			<?php foreach ($findings as $finding) { ?>
				<?php $severity = isset($severityLabels[$finding['outcome']]) ? $severityLabels[$finding['outcome']] : $severityLabels['low']; ?>
				<li class="cadv-agent-finding cadv-agent-finding-<?php echo hsc($finding['outcome']);?>" data-cadv-check="<?php echo hsc(isset($finding['payload']['check']) ? $finding['payload']['check'] : '');?>">
					<span class="cadv-chip <?php echo $severity[1];?>"><?php echo hsc($severity[0]);?></span>
					<div class="cadv-agent-finding-body">
						<div class="cadv-agent-finding-text"><?php echo hsc($finding['reason']);?></div>
						<div class="cadv-muted cadv-agent-finding-meta">
							<?php echo hsc(isset($kindLabels[$finding['kind']]) ? $kindLabels[$finding['kind']] : $finding['kind']);?>
							<?php foreach ((isset($finding['payload']['steps']) ? (array) $finding['payload']['steps'] : array()) as $stepNumber) { ?>
								&middot; <a href="#cadv-step-<?php echo (int) $stepNumber;?>"><?php echo hsc(sprintf(KText::_('AGENTJOURNAL_STEP_NUMBER', 'request %s'), (int) $stepNumber));?></a>
							<?php } ?>
						</div>
					</div>
				</li>
			<?php } ?>
		</ul>

	<?php } ?>

	<h2 class="cadv-agent-steps-title"><?php echo KText::_('AGENTJOURNAL_STEPS', 'What happened');?></h2>

	<?php if (!count($this->steps)) { ?>
		<p class="cadv-empty"><?php echo KText::_('AGENTJOURNAL_STEPS_EMPTY', 'Nothing was recorded of this session: the assistant only looked around, and your settings do not record that.');?></p>
	<?php } ?>

	<ol class="cadv-agent-steps">
		<?php foreach ($this->steps as $step) { ?>
			<?php
			$payload = $step['payload'];

			switch ($step['type']) {
				case 'agent_feedback': $hue = 'cadv-hue-explain'; $label = KText::_('AGENTJOURNAL_STEP_FEEDBACK', 'Feedback'); break;
				case 'agent_report':   $hue = 'cadv-hue-wish';    $label = isset($kinds[isset($payload['kind']) ? $payload['kind'] : '']) ? $kinds[$payload['kind']] : KText::_('AGENTJOURNAL_KIND_PROBLEM', 'Problem'); break;
				case 'agent_repeat':   $hue = 'cadv-hue-confirm'; $label = KText::_('AGENTJOURNAL_STEP_DEADEND', 'Dead end'); break;
				case 'agent_finding':
					$hue = isset($severityLabels[$step['outcome']]) ? $severityLabels[$step['outcome']][1] : 'cadv-hue-neutral';
					$label = KText::_('AGENTJOURNAL_STEP_FINDING', 'Store check');
					break;
				case 'agent_failure':
					$hue = ($step['outcome'] === 'error') ? 'cadv-hue-error' : 'cadv-hue-refusal';
					$label = ($step['outcome'] === 'error') ? KText::_('AGENTJOURNAL_STEP_FAILED', 'Failed') : KText::_('AGENTJOURNAL_STEP_REFUSED', 'Refused');
					break;
				default:
					if ($step['outcome'] === 'refused') { $hue = 'cadv-hue-refusal'; $label = KText::_('AGENTJOURNAL_STEP_REFUSED', 'Refused'); }
					elseif ($step['outcome'] === 'error') { $hue = 'cadv-hue-error'; $label = KText::_('AGENTJOURNAL_STEP_FAILED', 'Failed'); }
					elseif ($step['outcome'] === 'parked') { $hue = 'cadv-hue-confirm'; $label = KText::_('AGENTJOURNAL_STEP_PARKED', 'Waits for approval'); }
					else { $hue = 'cadv-hue-selection'; $label = KText::_('AGENTJOURNAL_STEP_DONE', 'Done'); }
			}

			$isTurn = ($step['type'] === 'call' && $step['step'] > 0);
			?>
			<li class="cadv-agent-step cadv-agent-step-<?php echo hsc($step['type']);?><?php echo $isTurn ? ' cadv-agent-step-turn' : '';?>" data-cadv-step="<?php echo hsc($step['type']);?>"<?php echo $isTurn ? ' id="cadv-step-'.(int) $step['step'].'"' : '';?>>

				<span class="cadv-agent-step-time cadv-muted"><?php echo ($step['type'] === 'agent_finding' || $step['type'] === 'agent_repeat') ? '' : hsc(substr($step['time'], 11, 8));?></span>
				<span class="cadv-chip <?php echo $hue;?>"><?php echo hsc($label);?></span>

				<div class="cadv-agent-step-body">

					<?php if ($isTurn) { ?>

						<?php // Read like a conversation: what the assistant asked for, then what the store said. ?>
						<div class="cadv-turn-meta">
							<span class="cadv-turn-number"><?php echo hsc(sprintf(KText::_('AGENTJOURNAL_STEP_NUMBER_TITLE', 'Request %s'), (int) $step['step']));?></span>
							<code class="cadv-agent-tool"><?php echo hsc($step['tool']);?></code>
						</div>

						<div class="cadv-bubble cadv-bubble-visitor cadv-agent-call">
							<?php if ($step['summary'] !== '') { ?>
								<?php echo hsc($step['summary']);?>
							<?php } else { ?>
								<?php
								$shown = $step['args'];
								if (isset($shown['feedback'])) { unset($shown['feedback']); }
								?>
								<span class="cadv-agent-args"><?php echo count($shown) ? hsc(json_encode($shown, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : hsc(KText::_('AGENTJOURNAL_NO_ARGUMENTS', 'no details given'));?></span>
							<?php } ?>
						</div>

						<div class="cadv-bubble cadv-bubble-assistant cadv-agent-answer">
							<?php if ($step['outcome'] !== 'ok') { ?>
								<?php echo nl2br(hsc($step['reason']));?>
							<?php } else { ?>
								<?php $facts = ConfigboxAgentJournalHelper::describeAnswer($step['answer']); ?>
								<?php echo count($facts) ? hsc(implode(' · ', $facts)) : hsc(KText::_('AGENTJOURNAL_ANSWERED', 'Answered.'));?>
							<?php } ?>
						</div>

						<details class="cadv-selections cadv-agent-raw">
							<summary>
								<span class="cadv-selections-label"><?php echo KText::_('AGENTJOURNAL_RAW', 'The request and the answer as data');?></span>
								<span class="cadv-act-toggle">
									<span class="cadv-act-toggle-show"><?php echo KText::_('Details');?></span>
									<span class="cadv-act-toggle-hide"><?php echo KText::_('Hide');?></span>
								</span>
							</summary>
							<div class="cadv-selections-columns">
								<div>
									<h4><?php echo KText::_('AGENTJOURNAL_RAW_REQUEST', 'Request');?></h4>
									<pre class="cadv-note-text"><?php echo hsc(json_encode($step['args'], $jsonFlags));?></pre>
								</div>
								<div>
									<h4><?php echo KText::_('AGENTJOURNAL_RAW_ANSWER', 'Answer, in short');?></h4>
									<pre class="cadv-note-text"><?php echo ($step['outcome'] === 'ok') ? hsc(json_encode($step['answer'], $jsonFlags)) : hsc($step['reason']);?></pre>
								</div>
							</div>
						</details>

					<?php } elseif ($step['type'] === 'call') { ?>

						<div class="cadv-agent-step-text"><?php echo hsc($step['summary']);?></div>
						<?php if ($step['reason'] !== '') { ?>
							<div class="cadv-agent-step-answer"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_STORE_ANSWERED', 'The store answered');?></span> <?php echo hsc($step['reason']);?></div>
						<?php } ?>

					<?php } elseif ($step['type'] === 'agent_finding') { ?>

						<div class="cadv-agent-step-text"><?php echo hsc($step['reason']);?></div>

					<?php } elseif ($step['type'] === 'agent_repeat') { ?>

						<div class="cadv-agent-step-text"><?php echo hsc($step['reason']);?></div>

					<?php } elseif ($step['type'] === 'agent_failure') { ?>

						<div class="cadv-agent-step-text"><code><?php echo hsc($step['tool']);?></code>
							<?php if (!empty($payload['args'])) { ?>
								<span class="cadv-muted"><?php echo hsc(json_encode($payload['args'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));?></span>
							<?php } ?>
						</div>
						<div class="cadv-agent-step-answer"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_STORE_ANSWERED', 'The store answered');?></span> <?php echo hsc($step['reason']);?></div>

					<?php } elseif ($step['type'] === 'agent_feedback') { ?>

						<div class="cadv-agent-step-text">
							<?php if (!empty($payload['products'])) { ?><strong><?php echo hsc(implode(', ', (array) $payload['products']));?></strong> &middot; <?php } ?>
							<?php echo hsc(sprintf(KText::_('AGENTJOURNAL_FEEDBACK_EASE', 'ease %s of 5'), isset($payload['ease']) ? (int) $payload['ease'] : '?'));?> &middot;
							<?php echo hsc(isset($foundLabels[isset($payload['foundWhatWasNeeded']) ? $payload['foundWhatWasNeeded'] : '']) ? $foundLabels[$payload['foundWhatWasNeeded']] : '');?> &middot;
							<?php echo hsc(sprintf(KText::_('AGENTJOURNAL_FEEDBACK_CONFIDENCE', 'confidence %s of 5'), isset($payload['confidence']) ? (int) $payload['confidence'] : '?'));?>
						</div>
						<?php if (!empty($payload['problems'])) { ?>
							<blockquote class="cadv-lesson-quote"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_FEEDBACK_PROBLEMS', 'What got in its way');?></span> &ldquo;<?php echo nl2br(hsc($payload['problems']));?>&rdquo;</blockquote>
						<?php } ?>
						<?php if (!empty($payload['missing'])) { ?>
							<blockquote class="cadv-lesson-quote"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_FEEDBACK_MISSING', 'What was missing');?></span> &ldquo;<?php echo nl2br(hsc($payload['missing']));?>&rdquo;</blockquote>
						<?php } ?>

					<?php } elseif ($step['type'] === 'agent_report') { ?>

						<?php if (!empty($payload['tool'])) { ?><div class="cadv-agent-step-text"><code><?php echo hsc($payload['tool']);?></code></div><?php } ?>
						<blockquote class="cadv-lesson-quote"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_REPORT_TRYING', 'It was trying to');?></span> &ldquo;<?php echo nl2br(hsc(isset($payload['trying_to']) ? $payload['trying_to'] : ''));?>&rdquo;</blockquote>
						<blockquote class="cadv-lesson-quote"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_REPORT_HAPPENED', 'What happened');?></span> &ldquo;<?php echo nl2br(hsc(isset($payload['what_happened']) ? $payload['what_happened'] : ''));?>&rdquo;</blockquote>
						<?php if (!empty($payload['expected'])) { ?>
							<blockquote class="cadv-lesson-quote"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_REPORT_EXPECTED', 'What it expected');?></span> &ldquo;<?php echo nl2br(hsc($payload['expected']));?>&rdquo;</blockquote>
						<?php } ?>

					<?php } ?>

				</div>
			</li>
		<?php } ?>
	</ol>

</div>
