<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The agent activity entries, grouped by day - the list both the back office's "Agent activity"
 * screen and the customer's account show. Included by ConfigboxAgentLogHelper::renderEntries().
 *
 * @var object[][] $days    Y-m-d => rows; the newest day first, a day's rows oldest first
 * @var array      $options audience ('admin' | 'customer'), emptyText, lastDay
 * @var array      $labels  categories, outcomes, kinds
 */

$isAdmin = ($options['audience'] === 'admin');

if (!$days) { ?>
	<div class="cb-agentlog-empty"><?php echo hsc(($options['emptyText'] !== '') ? $options['emptyText'] : KText::_('AGENTLOG_EMPTY', 'Nothing here yet. What an AI assistant does shows up in this list.'));?></div>
<?php }

foreach ($days as $day => $rows) {

	// A page that goes on in the day the one before ended with does not repeat the heading.
	$continues = ($options['lastDay'] === $day);
	?>
	<section class="cb-agentlog-day<?php echo $continues ? ' cb-agentlog-day-continued' : '';?>" data-day="<?php echo hsc($day);?>">

		<?php if (!$continues) { ?>
			<h3 class="cb-agentlog-day-title"><?php echo hsc(ConfigboxAgentLogHelper::getDayLabel($day));?></h3>
		<?php } ?>

		<ol class="cb-agentlog-list">
			<?php foreach ($rows as $row) {

				$detail = ConfigboxAgentLogHelper::getDetail($row);
				$sentence = ConfigboxAgentLogHelper::getSentence($row);
				$outcome = (string) $row->outcome;
				$level = (int) $row->level;
				$kind = isset($labels['kinds'][$row->kind]) ? (string) $row->kind : 'other';
				$subjectUrl = $isAdmin ? ConfigboxAgentLogHelper::getSubjectAdminUrl($row) : '';
				$subjectLabel = ConfigboxAgentLogHelper::getSubjectLabel($row);
				$category = ConfigboxAgentLogHelper::getCategoryOfTool((string) $row->tool);
				$isNotable = ConfigboxAgentLogHelper::isNotable($row);

				// What was refused or failed did not happen, and the line says so before anything else.
				if ($outcome === ConfigboxAgentLogHelper::OUTCOME_REFUSED || $outcome === ConfigboxAgentLogHelper::OUTCOME_ERROR) {
					$sentence = sprintf(KText::_('AGENTLOG_NOT_DONE', 'Not done - %s'), $sentence);
				}

				// The document's number in the sentence is the link to it.
				$sentenceHtml = hsc($sentence);

				if ($subjectUrl !== '' && $subjectLabel !== '' && strpos($sentence, $subjectLabel) !== false) {
					$at = strpos($sentenceHtml, hsc($subjectLabel));
					$sentenceHtml = substr($sentenceHtml, 0, $at)
						.'<a class="cb-agentlog-subject ajax-target-link" href="'.hsc($subjectUrl).'">'.hsc($subjectLabel).'</a>'
						.substr($sentenceHtml, $at + strlen(hsc($subjectLabel)));
					$subjectUrl = '';
				}

				$who = array();

				if ($isAdmin) {
					if (trim((string) $row->user_name) !== '') { $who[] = '<span class="cb-agentlog-user">'.hsc($row->user_name).'</span>'; }
					if (trim((string) $row->company_name) !== '') { $who[] = '<span class="cb-agentlog-company">'.hsc($row->company_name).'</span>'; }
				}

				if (trim((string) $row->connection_name) !== '') {
					$who[] = '<span class="cb-agentlog-connection">'.sprintf(hsc(KText::_('AGENTLOG_VIA', 'via %s')), hsc($row->connection_name)).'</span>';
				}

				// The agent that signed the request (RFC 9421: Web Bot Auth, Visa, Mastercard) - confirmed
				// against a key directory the store trusts, or only claimed.
				// The line names the agent (its name, or the host it claims); the key id is a detail.
				$agentIdentity = isset($row->agent_identity) ? trim((string) $row->agent_identity) : '';
				$agentName = trim((string) preg_replace(array('/^unverified: /', '/^claims /', '/\s*(·\s*)?key \S*$/u'), '', $agentIdentity));
				if ($agentIdentity !== '') {
					$who[] = !empty($row->agent_verified)
						? '<span class="cb-agentlog-agent cb-agentlog-agent-verified">'.sprintf(hsc(KText::_('AGENTLOG_SIGNED_BY', 'signed by %s')), hsc($agentName)).'</span>'
						: '<span class="cb-agentlog-agent cb-agentlog-agent-unverified">'.sprintf(hsc(KText::_('AGENTLOG_SIGNED_UNCONFIRMED', 'signature not confirmed: %s')), hsc($agentName !== '' ? $agentName : $agentIdentity)).'</span>';
				}
				?>
				<li class="cb-agentlog-entry cb-agentlog-level-<?php echo $level;?> cb-agentlog-outcome-<?php echo hsc($outcome);?><?php echo $isNotable ? ' cb-agentlog-notable' : '';?>"
					data-entry-id="<?php echo (int) $row->id;?>" data-tool="<?php echo hsc($row->tool);?>" data-level="<?php echo $level;?>" data-category="<?php echo hsc($category);?>" data-outcome="<?php echo hsc($outcome);?>" data-token-id="<?php echo (int) $row->token_id;?>">

					<time class="cb-agentlog-time" datetime="<?php echo hsc(gmdate('c', strtotime($row->occurred.' UTC')));?>" title="<?php echo hsc(KenedoTimeHelper::getFormatted($row->occurred, 'datetime'));?>"><?php echo hsc(KenedoTimeHelper::getFormatted($row->occurred, 'H:i'));?></time>

					<span class="cb-agentlog-icon cb-agentlog-kind-<?php echo hsc($kind);?>" title="<?php echo hsc($labels['kinds'][$kind]);?>"><?php echo ConfigboxAgentLogHelper::getIcon($kind);?></span>

					<div class="cb-agentlog-body">

						<div class="cb-agentlog-line">
							<?php if ($isNotable) { ?>
								<span class="cb-agentlog-notable-mark" title="<?php echo hsc(KText::_('AGENTLOG_NOTABLE', 'Notable'));?>"><?php echo ConfigboxAgentLogHelper::getIcon('notable');?><span class="visually-hidden"><?php echo hsc(KText::_('AGENTLOG_NOTABLE', 'Notable'));?>:</span></span>
							<?php } ?>
							<span class="cb-agentlog-sentence"><?php echo $sentenceHtml;?></span>
							<?php if ($row->amount !== null) { ?>
								<span class="cb-agentlog-amount"><?php echo hsc(ConfigboxAgentLogHelper::formatAmount($row->amount, $row->currency));?> <span class="cb-agentlog-amount-net"><?php echo KText::_('AGENTLOG_NET', 'net');?></span></span>
							<?php } ?>
							<?php if ($outcome !== ConfigboxAgentLogHelper::OUTCOME_OK && isset($labels['outcomes'][$outcome])) { ?>
								<span class="cb-agentlog-badge cb-agentlog-badge-<?php echo hsc($outcome);?>"><?php echo hsc($labels['outcomes'][$outcome]);?></span>
							<?php } ?>
						</div>

						<?php if (trim((string) $row->reason) !== '') { ?>
							<div class="cb-agentlog-reason">
								<span class="cb-agentlog-reason-label"><?php echo ($outcome === ConfigboxAgentLogHelper::OUTCOME_PARKED) ? KText::_('AGENTLOG_REASON_PARKED', 'Why it waits') : KText::_('AGENTLOG_REASON', 'What the assistant was told');?></span>
								<?php echo hsc($row->reason);?>
							</div>
						<?php } ?>

						<div class="cb-agentlog-meta">
							<?php echo implode('<span class="cb-agentlog-sep" aria-hidden="true">·</span>', $who);?>
							<?php if ($subjectUrl !== '') { ?>
								<span class="cb-agentlog-sep" aria-hidden="true">·</span><a class="cb-agentlog-subject ajax-target-link" href="<?php echo hsc($subjectUrl);?>"><?php echo hsc(($subjectLabel !== '') ? $subjectLabel : KText::_('AGENTLOG_OPEN_SUBJECT', 'Open'));?></a>
							<?php } ?>
							<?php
							// What this step led to: the quote or order it ended in (not the row's own subject).
							$ledTo = array();
							foreach ((array) ($row->ledTo ?? array()) as $target) {
								if ($target['type'] === (string) $row->subject_type && (int) $target['id'] === (int) $row->subject_id) {
									continue;
								}
								$text = sprintf(($target['type'] === 'order') ? KText::_('AGENTLOG_LED_TO_ORDER', 'Led to order %s') : KText::_('AGENTLOG_LED_TO_QUOTE', 'Led to quote %s'), ($target['label'] !== '') ? $target['label'] : '#'.$target['id']);
								$url = ConfigboxAgentLogHelper::getLedToUrl($target['type'], $target['id'], $options['audience']);
								$ledTo[] = ($url !== '')
									? '<a class="cb-agentlog-led-to'.($isAdmin ? ' ajax-target-link' : '').'" data-target="'.hsc($target['type'].':'.$target['id']).'" href="'.hsc($url).'">'.hsc($text).'</a>'
									: '<span class="cb-agentlog-led-to" data-target="'.hsc($target['type'].':'.$target['id']).'">'.hsc($text).'</span>';
							}
							if ($ledTo) { ?>
								<span class="cb-agentlog-sep" aria-hidden="true">·</span><?php echo implode('<span class="cb-agentlog-sep" aria-hidden="true">·</span>', $ledTo);?>
							<?php } ?>
							<?php if ($who || $subjectUrl !== '' || $ledTo) { ?><span class="cb-agentlog-sep" aria-hidden="true">·</span><?php } ?>
							<button type="button" class="cb-agentlog-more" aria-expanded="false" aria-controls="cb-agentlog-detail-<?php echo (int) $row->id;?>"><?php echo KText::_('AGENTLOG_DETAILS', 'Details');?></button>
						</div>

						<div class="cb-agentlog-detail" id="cb-agentlog-detail-<?php echo (int) $row->id;?>" hidden="hidden">
							<dl class="cb-agentlog-facts">
								<div><dt><?php echo KText::_('AGENTLOG_FACT_WHEN', 'When');?></dt><dd><?php echo hsc(KenedoTimeHelper::getFormatted($row->occurred, 'datetime'));?></dd></div>
								<div><dt><?php echo KText::_('AGENTLOG_FACT_LEVEL', 'Kind of entry');?></dt><dd><?php echo hsc(isset($labels['categories'][$category]) ? $labels['categories'][$category] : $category);?></dd></div>
								<div><dt><?php echo KText::_('AGENTLOG_FACT_OUTCOME', 'How it ended');?></dt><dd><?php echo hsc(isset($labels['outcomes'][$outcome]) ? $labels['outcomes'][$outcome] : $outcome);?></dd></div>
								<?php if ($row->duration_ms !== null) { ?>
									<div><dt><?php echo KText::_('AGENTLOG_FACT_DURATION', 'Took');?></dt><dd><?php echo ((int) $row->duration_ms >= 1000) ? hsc(number_format((int) $row->duration_ms / 1000, 1, KText::_('DECIMAL_MARK', '.'), '')).' s' : (int) $row->duration_ms.' ms';?></dd></div>
								<?php } ?>
								<?php if (!empty($row->agent_protocol)) { ?>
									<div><dt><?php echo KText::_('AGENTLOG_FACT_PROTOCOL', 'Protocol');?></dt><dd><?php echo hsc(strtoupper((string) $row->agent_protocol));?></dd></div>
								<?php } ?>
								<?php if ($isAdmin && $agentIdentity !== '') { ?>
									<div><dt><?php echo KText::_('AGENTLOG_FACT_SIGNATURE', 'Signature');?></dt><dd><?php echo hsc($agentIdentity);?></dd></div>
								<?php } ?>
								<?php if ($isAdmin) { ?>
									<div><dt><?php echo KText::_('AGENTLOG_FACT_TOOL', 'Tool called');?></dt><dd><code><?php echo hsc($row->tool);?></code></dd></div>
									<?php if (trim((string) $row->request_id) !== '') { ?>
										<div><dt><?php echo KText::_('AGENTLOG_FACT_REQUEST', 'Request');?></dt><dd><code><?php echo hsc($row->request_id);?></code></dd></div>
									<?php } ?>
									<?php if ($row->token_id) { ?>
										<div><dt><?php echo KText::_('AGENTLOG_FACT_CONNECTION', 'Connection');?></dt><dd><?php echo hsc($row->connection_name);?> <span class="cb-agentlog-faint">#<?php echo (int) $row->token_id;?></span></dd></div>
									<?php } ?>
								<?php } ?>
							</dl>

							<?php if ($isAdmin && !empty($detail['args'])) { ?>
								<div class="cb-agentlog-json">
									<div class="cb-agentlog-json-title"><?php echo KText::_('AGENTLOG_FACT_ARGS', 'What the assistant sent');?></div>
									<pre><?php echo hsc(json_encode($detail['args'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));?></pre>
								</div>
							<?php } ?>

							<?php if ($isAdmin && !empty($detail['result'])) { ?>
								<div class="cb-agentlog-json">
									<div class="cb-agentlog-json-title"><?php echo KText::_('AGENTLOG_FACT_RESULT', 'What the store answered, in short');?></div>
									<pre><?php echo hsc(json_encode($detail['result'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));?></pre>
								</div>
							<?php } ?>

							<?php if ($isAdmin && !empty($detail['cut'])) { ?>
								<p class="cb-agentlog-faint"><?php echo KText::_('AGENTLOG_DETAIL_CUT', 'The details of this call were too long to keep.');?></p>
							<?php } ?>
						</div>

					</div>
				</li>
			<?php } ?>
		</ol>

	</section>
<?php }
