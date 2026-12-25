<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */

/*
 * Every request of a session with the store's answer, as data. Between them: what the store's own checks noticed on a
 * call, the feedback the agent gave before it added to the cart or a quote, the problems it reported, and dead ends.
 * Above them the checks' findings once more as a list, the worst first, each linked to the calls it is about.
 *
 * A session from before calls were kept (3.8.63) shows the agent activity log's entries instead.
 *
 * @see ConfigboxAgentJournalHelper::getSteps()
 */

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
						<blockquote class="cadv-lesson-quote"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_FEEDBACK_PROBLEMS', 'What got in its way');?></span> <?php echo nl2br(hsc(sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), $payload['problems'])));?></blockquote>
					<?php } ?>
					<?php if (!empty($payload['missing'])) { ?>
						<blockquote class="cadv-lesson-quote"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_FEEDBACK_MISSING', 'What was missing');?></span> <?php echo nl2br(hsc(sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), $payload['missing'])));?></blockquote>
					<?php } ?>

				<?php } elseif ($step['type'] === 'agent_report') { ?>

					<?php if (!empty($payload['tool'])) { ?><div class="cadv-agent-step-text"><code><?php echo hsc($payload['tool']);?></code></div><?php } ?>
					<blockquote class="cadv-lesson-quote"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_REPORT_TRYING', 'It was trying to');?></span> <?php echo nl2br(hsc(sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), isset($payload['trying_to']) ? $payload['trying_to'] : '')));?></blockquote>
					<blockquote class="cadv-lesson-quote"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_REPORT_HAPPENED', 'What happened');?></span> <?php echo nl2br(hsc(sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), isset($payload['what_happened']) ? $payload['what_happened'] : '')));?></blockquote>
					<?php if (!empty($payload['expected'])) { ?>
						<blockquote class="cadv-lesson-quote"><span class="cadv-meta-label"><?php echo KText::_('AGENTJOURNAL_REPORT_EXPECTED', 'What it expected');?></span> <?php echo nl2br(hsc(sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), $payload['expected'])));?></blockquote>
					<?php } ?>

				<?php } ?>

			</div>
		</li>
	<?php } ?>
</ol>
