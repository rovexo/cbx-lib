<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminsetupassistant */

$step = $this->step;
$state = $step['state'];
$type = $step['type'];
$total = count($this->steps);

$badgeClass = function ($stateKey) {
	switch ($stateKey) {
		case ConfigboxSetupAssistant::STEP_DONE:    return 'cb-sa-badge cb-sa-badge--done';
		case ConfigboxSetupAssistant::STEP_TODO:    return 'cb-sa-badge cb-sa-badge--todo';
		case ConfigboxSetupAssistant::STEP_SKIPPED: return 'cb-sa-badge cb-sa-badge--skipped';
	}
	return 'cb-sa-badge cb-sa-badge--review';
};
$stateIcon = function ($stateKey) {
	switch ($stateKey) {
		case ConfigboxSetupAssistant::STEP_DONE:    return 'fa-check-circle';
		case ConfigboxSetupAssistant::STEP_TODO:    return 'fa-exclamation-circle';
		case ConfigboxSetupAssistant::STEP_SKIPPED: return 'fa-forward';
	}
	return 'fa-circle';
};
?>
<div <?php echo $this->getViewAttributes();?> data-step="<?php echo hsc($this->currentKey);?>" data-step-type="<?php echo hsc($type);?>" data-form-token="<?php echo hsc($this->formToken);?>" data-text-failed="<?php echo hsc(KText::_('SETUP_CHECK_FAILED', 'That did not work. Please try again.'));?>" data-text-copied="<?php echo hsc(KText::_('SETUP_ASSISTANT_COPIED', 'Copied'));?>" data-text-saved-open="<?php echo hsc(KText::_('SETUP_ASSISTANT_SAVED_STILL_OPEN', 'Saved. This is still missing:'));?>" data-text-new-tab="<?php echo hsc(KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)'));?>" data-texts="<?php echo hsc(json_encode($this->jsTexts));?>" data-inline-items="<?php echo hsc(json_encode($this->inlineItems));?>">

	<div class="cb-sa">

		<nav class="cb-sa-progress" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_PROGRESS_LABEL', 'Setup steps'));?>">
			<h2 class="cb-sa-progress-title"><?php echo KText::_('SETUP_ASSISTANT_TITLE', 'Setup assistant');?></h2>
			<p class="cb-sa-progress-count"><?php echo hsc(sprintf(KText::_('SETUP_ASSISTANT_STEP_OF', 'Step %d of %d'), $this->position, $total));?></p>
			<div class="cb-sa-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $total;?>" aria-valuenow="<?php echo (int) $this->position;?>" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_PROGRESS_LABEL', 'Setup steps'));?>"><span style="width:<?php echo round(100 * $this->position / max(1, $total));?>%"></span></div>

			<p class="cb-sa-first-steps">
				<span class="fa <?php echo $this->firstSteps['ok'] ? 'fa-check-circle' : 'fa-exclamation-circle';?>" aria-hidden="true"></span>
				<?php echo hsc($this->firstSteps['text']);?> -
				<a href="<?php echo hsc($this->urlFirstSteps);?>" target="_blank" rel="noopener"><?php echo $this->firstSteps['ok'] ? KText::_('SETUP_ASSISTANT_FIRST_STEPS_DONE', 'done') : KText::_('SETUP_ASSISTANT_FIRST_STEPS_OPEN', 'check the store information');?><span class="visually-hidden"> <?php echo KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)');?></span></a>
			</p>

			<ol class="cb-sa-steps">
				<?php $number = 0; foreach ($this->steps as $key => $listStep) { $number++; $isCurrent = ($key === $this->currentKey); ?>
					<li class="cb-sa-steps-item<?php echo $isCurrent ? ' is-current' : '';?>" data-step-key="<?php echo hsc($key);?>" data-step-state="<?php echo hsc($listStep['state']['state']);?>">
						<a href="<?php echo hsc($listStep['url']);?>"<?php echo $isCurrent ? ' aria-current="step"' : '';?>>
							<span class="cb-sa-steps-number" aria-hidden="true"><?php echo (int) $number;?></span>
							<span class="cb-sa-steps-title"><?php echo hsc($listStep['title']);?></span>
							<span class="cb-sa-steps-state <?php echo $badgeClass($listStep['state']['state']);?>"><span class="fa <?php echo $stateIcon($listStep['state']['state']);?>" aria-hidden="true"></span> <?php echo hsc(ConfigboxSetupAssistant::getStateLabel($listStep['state']['state']));?></span>
						</a>
					</li>
				<?php } ?>
			</ol>
		</nav>

		<section class="cb-sa-step" aria-labelledby="cb-sa-step-title">

			<header class="cb-sa-step-header">
				<h1 class="cb-sa-step-title" id="cb-sa-step-title" tabindex="-1"><?php echo hsc($step['title']);?></h1>
				<span class="cb-sa-step-state <?php echo $badgeClass($state['state']);?>" role="status"><span class="fa <?php echo $stateIcon($state['state']);?>" aria-hidden="true"></span> <span class="cb-sa-step-state-text"><?php echo hsc(ConfigboxSetupAssistant::getStateLabel($state['state']));?></span></span>
			</header>

			<p class="cb-sa-step-intro"><?php echo hsc($step['intro']);?></p>

			<?php // For somebody new to ConfigBox: what the step is for, what skipping it means, the guide's section on it and the words it uses. ?>
			<?php if ($step['about'] !== '' || $step['skip'] !== '' || $this->helpLinkHtml !== '' || $this->stepTerms) { ?>
				<div class="card cb-sa-explain" data-help-anchor="<?php echo hsc($step['help']);?>">
					<div class="card-body">
						<?php if ($step['about'] !== '') { ?>
							<p class="cb-sa-explain-about"><strong><?php echo KText::_('SETUP_ASSISTANT_ABOUT_LABEL', 'What it is for:');?></strong> <?php echo hsc($step['about']);?></p>
						<?php } ?>
						<?php if ($step['skip'] !== '') { ?>
							<p class="cb-sa-explain-skip"><strong><?php echo KText::_('SETUP_ASSISTANT_SKIP_LABEL', 'If you skip it:');?></strong> <?php echo hsc($step['skip']);?></p>
						<?php } ?>
						<?php if ($this->helpLinkHtml !== '') { ?>
							<p class="cb-sa-explain-more"><?php echo $this->helpLinkHtml;?></p>
						<?php } ?>
					</div>
					<?php if ($this->stepTerms) { ?>
						<div class="cb-sa-terms-wrap">
							<button type="button" class="cb-disclosure cb-sa-terms-toggle" aria-expanded="false" aria-controls="cb-sa-terms">
								<span><?php echo KText::_('SETUP_ASSISTANT_TERMS_TOGGLE', 'What do these words mean?');?></span>
								<span class="cb-disclosure-hint"><?php echo hsc(implode(', ', array_map(function ($term) { return $term['term']; }, $this->stepTerms)));?></span>
							</button>
							<dl class="cb-sa-terms" id="cb-sa-terms" hidden>
								<?php foreach ($this->stepTerms as $termKey => $term) { ?>
									<div class="cb-sa-term" data-term="<?php echo hsc($termKey);?>">
										<dt><?php echo hsc($term['term']);?></dt>
										<dd><?php echo hsc($term['text']);?></dd>
									</div>
								<?php } ?>
							</dl>
						</div>
					<?php } ?>
				</div>
			<?php } ?>

			<?php if ($this->mayAct == false) { ?>
				<div class="alert alert-warning"><?php echo KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.');?></div>
			<?php } ?>

			<?php // What the checklist still finds for this step - live, from the checks themselves. ?>
			<div class="cb-sa-open"<?php echo $state['items'] ? '' : ' hidden';?>>
				<p class="cb-sa-open-lead"><span class="fa fa-exclamation-circle" aria-hidden="true"></span><span class="cb-sa-open-lead-text"><?php echo KText::_('SETUP_ASSISTANT_STILL_OPEN', 'Still missing:');?></span></p>
				<ul class="cb-sa-open-list">
					<?php foreach ($state['items'] as $item) {
						// The accounts in no group are listed in full under the step, where they can be placed.
						$isAccounts = ($item['key'] === 'groups-backfill' && $this->unplaced);
						// The sales partners: each opens its record in a dialog; one button fixes them all.
						$isPartners = ($item['key'] === 'partner-order-pricing' && $this->partnerFixPlan);
						// Settled on this page (the accounts below, the shop step's payment methods): no link away.
						$isInline = in_array($item['key'], $this->inlineItems, true);
						?>
						<li data-setup-check="<?php echo hsc($item['key']);?>">
							<strong><?php echo hsc($item['title']);?></strong>
							<?php if ($isAccounts) { ?>
								<span class="cb-sa-open-problem"><?php echo KText::_('SETUP_ASSIGN_SEE_BELOW', 'They are listed below - tick the ones you know and put them into a group.');?></span>
							<?php } else { ?>
								<span class="cb-sa-open-problem"><?php echo hsc($item['problem']);?></span>
							<?php } ?>
							<?php if ($isPartners) { ?>
								<ul class="cb-sa-partners">
									<?php foreach ($this->partnerFixPlan as $index => $entry) { $problemItem = isset($item['problemItems'][$index]) ? $item['problemItems'][$index] : array('text' => ''); ?>
										<li data-partner-id="<?php echo (int) $entry['id'];?>">
											<button type="button" class="btn btn-link cb-sa-partner-edit" data-partner-id="<?php echo (int) $entry['id'];?>"><?php echo hsc($entry['name']);?></button>
											<?php if ($problemItem['text'] !== '') { ?><span class="cb-sa-partner-why">- <?php echo hsc($problemItem['text']);?></span><?php } ?>
										</li>
									<?php } ?>
								</ul>
								<?php if ($this->mayAct && $this->hasFixablePartners()) { ?>
									<button type="button" class="btn btn-outline-primary btn-sm cb-sa-partner-fix">
										<span class="fa fa-wrench" aria-hidden="true"></span> <?php echo KText::_('SETUP_PARTNER_FIX_BUTTON', 'Let them order from the cart');?>
									</button>
								<?php } ?>
							<?php } elseif ($item['problemItems'] && !$isAccounts) { ?>
								<ul>
									<?php foreach ($item['problemItems'] as $problemItem) { ?>
										<li><?php echo ($problemItem['label'] !== '') ? '<strong>'.hsc($problemItem['label']).'</strong> - ' : '';?><?php echo hsc($problemItem['text']);?></li>
									<?php } ?>
								</ul>
							<?php } ?>
							<?php if ($item['fixLink'] !== '' && !$isAccounts && !$isInline) { ?>
								<a class="cb-sa-open-link" href="<?php echo hsc($item['fixLink']);?>" target="_blank" rel="noopener"><?php echo hsc($item['fixLabel']);?><span class="visually-hidden"> <?php echo KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)');?></span></a>
							<?php } ?>
						</li>
					<?php } ?>
				</ul>
			</div>

			<div class="cb-sa-body">

				<?php if ($type === 'features') { ?>

					<div class="bs-callout bs-callout-info cb-sa-help-note" role="note">
						<p class="cb-sa-help-note-title"><span class="fa fa-question-circle" aria-hidden="true"></span> <strong><?php echo KText::_('SETUP_ASSISTANT_HELP_NOTE_TITLE', 'Help on every step');?></strong></p>
						<p><?php echo KText::_('SETUP_ASSISTANT_HELP_NOTE_TEXT', 'Each step says in a few lines what it is for and what happens if you skip it. Read more opens the guide at that step, beside the page: your options, examples, and what suits a small shop or a manufacturer selling to businesses. The same guide is behind the Help tab on the right edge of every screen.');?></p>
						<?php // Only where the Assistant tab is there: a fresh store without an AI key has none. ?>
						<?php if ($this->hasAssistantTab) { ?><p class="mb-0"><?php echo KText::_('SETUP_ASSISTANT_HELP_NOTE_ASSISTANT', 'The Assistant tab below it is something else: an AI that builds products with you. And the AI assistant you can tick below is a chat for the visitors of your website.');?></p><?php } ?>
					</div>

					<fieldset class="cb-sa-features">
						<legend class="visually-hidden"><?php echo hsc($step['title']);?></legend>
						<?php foreach ($this->features as $featureKey => $feature) { ?>
							<?php $missingAddon = ConfigboxSetupAssistant::getUnlicensedAddon($featureKey); ?>
							<?php if ($missingAddon !== '') { ?>
								<?php // Not in the licence: no checkbox - the tag and the links to order or try it (spec §3.2). ?>
								<div class="cb-sa-feature cb-sa-feature-unlicensed" data-addon="<?php echo hsc($missingAddon);?>">
									<span class="cb-sa-feature-title"><?php echo hsc($feature['title']);?></span>
									<span class="badge text-bg-secondary cb-sa-feature-tag"><?php echo KText::_('LICENCE_NOT_IN_LICENCE_SHORT', 'Not in your licence');?></span>
									<span class="cb-sa-feature-text"><?php echo hsc($feature['text']);?></span>
									<span class="cb-sa-feature-links">
										<?php if (ConfigboxLicense::canPreview($missingAddon) && ConfigboxLicense::getOrderUrl($missingAddon, 'preview') !== '') { ?>
											<a class="cb-licence-try-free" href="<?php echo hsc(ConfigboxLicense::getOrderUrl($missingAddon, 'preview'));?>" target="_blank" rel="noopener"><?php echo KText::_('LICENCE_BUTTON_TRY_FREE', 'Try free for 4 weeks');?></a>
										<?php } ?>
										<?php if (ConfigboxLicense::getOrderUrl($missingAddon, 'order') !== '') { ?>
											<a class="cb-licence-order" href="<?php echo hsc(ConfigboxLicense::getOrderUrl($missingAddon, 'order'));?>" target="_blank" rel="noopener"><?php echo hsc(str_replace('{addon}', ConfigboxLicense::getAddonName($missingAddon), KText::_('LICENCE_BUTTON_ORDER', 'Order {addon}')));?></a>
										<?php } ?>
									</span>
								</div>
								<?php continue; ?>
							<?php } ?>
							<div class="form-check cb-sa-feature">
								<input class="form-check-input" type="checkbox" name="features[]" value="<?php echo hsc($featureKey);?>" id="cb-sa-feature-<?php echo hsc($featureKey);?>"<?php echo $feature['chosen'] ? ' checked' : '';?>>
								<label class="form-check-label" for="cb-sa-feature-<?php echo hsc($featureKey);?>">
									<span class="cb-sa-feature-title"><?php echo hsc($feature['title']);?></span>
									<span class="cb-sa-feature-text"><?php echo hsc($feature['text']);?></span>
								</label>
							</div>
						<?php } ?>
					</fieldset>

					<?php if ($this->commerceOff) { ?>
						<p class="form-text cb-sa-note"><?php echo KText::_('SETUP_ASSISTANT_COMMERCE_NOTE', 'Quotes, sales partners, company accounts and AI agents work with Commerce, which is off. Ticking one of them switches Commerce on for evaluation - your current checkout keeps working.');?></p>
					<?php } ?>

					<?php if ($this->startingDataLinks) { ?>
						<div class="bs-callout bs-callout-info cb-sa-starting-data" role="note">
							<p class="cb-sa-starting-data-text"><span class="fa fa-info-circle" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_STARTING_DATA', 'When ConfigBox was installed, it set up currencies, tax classes and tax rates to start with. They are not part of this assistant - have a look whether they fit your store, and change them where they do not.');?></p>
							<ul class="cb-sa-starting-data-links">
								<?php foreach ($this->startingDataLinks as $label => $url) { ?>
									<li><a href="<?php echo hsc($url);?>" target="_blank" rel="noopener"><?php echo hsc($label);?><span class="visually-hidden"> <?php echo KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)');?></span></a></li>
								<?php } ?>
							</ul>
						</div>
					<?php } ?>

				<?php } elseif ($type === 'fields') { ?>

					<div class="cb-sa-fields">
						<?php foreach ($this->properties as $property) {
							$property->setData($this->record);
							if ($property->applies($this->record) == false) {
								continue;
							}
							$tooltip = (string) $property->getPropertyDefinition('tooltip', '');
							// A link of the Settings screen's help (the territories' "Open the map") would be left
							// as dead text by strip_tags() below: here it goes with its label.
							$tooltip = trim((string) preg_replace('#\s*<a\b[^>]*>.*?</a>#is', '', $tooltip));
							// The account pickers print their own hint under the list.
							if (in_array($property->getType(), array('approvalrecipients', 'quotepricers'), true)) {
								$tooltip = '';
							}
							// Shown only while another field of the step has one of some values (setupAssistant.js follows it).
							$shownFor = isset($this->shownFor[$property->propertyName]) ? $this->shownFor[$property->propertyName] : null;
							$isHidden = $shownFor && !in_array((string) $this->record->{$shownFor[0]}, $shownFor[1], true);
							$fieldHelp = isset($this->fieldHelps[$property->propertyName]) ? $this->fieldHelps[$property->propertyName] : '';
							?>
							<div class="<?php echo hsc($property->renderCssClasses());?> cb-sa-field<?php echo ($fieldHelp !== '') ? ' cb-sa-field--own-help' : '';?>" data-property="<?php echo hsc($property->propertyName);?>"<?php if ($shownFor) { ?> data-shown-for="<?php echo hsc($shownFor[0]);?>" data-shown-for-values="<?php echo hsc(json_encode($shownFor[1]));?>"<?php } ?><?php echo $isHidden ? ' hidden' : '';?>>
								<div class="property-label"><?php echo hsc($property->getPropertyDefinition('label'));?></div>
								<div class="property-body"><?php echo $property->getBodyAdmin();?></div>
								<?php if ($fieldHelp !== '') { ?><div class="form-text cb-sa-field-help"><?php echo hsc($fieldHelp);?></div><?php } ?>
								<?php if ($tooltip !== '') { ?><div class="form-text cb-sa-field-help"><?php echo strip_tags($tooltip, '<br><strong><em>');?></div><?php } ?>
								<div class="cb-sa-field-error text-danger" role="alert"></div>
							</div>
						<?php } ?>
					</div>

					<?php foreach ($this->roleViews as $roleView) { $this->roleView = $roleView; $this->renderView('role'); } ?>

				<?php } elseif ($type === 'action') { ?>

					<?php
					// The button only while the item its task fixes is open (the groups step also lists the
					// accounts left in no group, which only the user list fixes).
					$taskItem = null;
					foreach ($state['items'] as $item) {
						if ($item['fixTask'] === $step['task']) {
							$taskItem = $item;
						}
					}
					?>
					<?php if ($taskItem) { ?>
						<?php if ($step['task'] === 'createPlatformGroups' && !$this->mayCreateGroups) { ?>
							<p class="cb-sa-note"><?php echo KText::_('SETUP_CHECK_GROUPS_SUPER_USER', 'Only a Super User can create user groups.');?></p>
						<?php } elseif ($this->mayAct) { ?>
							<button type="button" class="btn btn-primary cb-sa-run-task" data-task="<?php echo hsc($step['task']);?>">
								<span class="cb-sa-idle"><?php echo hsc($taskItem['fixLabel'] !== '' ? $taskItem['fixLabel'] : $step['taskLabel']);?></span>
								<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECK_WORKING', 'Working...');?></span>
							</button>
						<?php } ?>
					<?php } elseif (!$state['items']) { ?>
						<p class="cb-sa-allclear"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_NOTHING_MISSING', 'Nothing is missing here.');?></p>
					<?php } ?>

					<?php if ($this->currentKey === 'groups' && $this->unplaced) { $this->renderView('accounts'); } ?>

					<?php if ($step['task'] === 'createMenuItems') { ?>
						<p><a href="<?php echo hsc(KenedoPlatform::p()->getUrlBase());?>" target="_blank" rel="noopener"><?php echo KText::_('SETUP_ASSISTANT_OPEN_WEBSITE', 'See the menu on your website');?><span class="visually-hidden"> <?php echo KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)');?></span></a></p>
					<?php } ?>

				<?php } elseif ($type === 'links' && $this->currentKey === 'shop') { ?>

					<?php // Payment and shipping: the methods as customers see them, and the real lists in a dialog. ?>
					<div class="cb-sa-methods">
						<?php foreach (array(
							'payment' => array('methods' => $this->paymentMethods, 'controller' => 'adminpaymentmethods', 'title' => KText::_('SETUP_ASSISTANT_PAYMENT_METHODS', 'Payment methods'), 'empty' => KText::_('SETUP_ASSISTANT_PAYMENT_NONE', 'None yet. Customers cannot pay at checkout until one is active.'), 'button' => KText::_('SETUP_ASSISTANT_PAYMENT_MANAGE', 'Add or change payment methods'), 'intro' => KText::_('SETUP_ASSISTANT_PAYMENT_DIALOG_INTRO', 'Add a payment method with Add, or click one to change it. Bank transfer and cash on delivery need no account with a payment service. Only active methods are offered at checkout.')),
							'shipping' => array('methods' => $this->shippingMethods, 'controller' => 'adminshippingmethods', 'title' => KText::_('SETUP_ASSISTANT_SHIPPING_METHODS', 'Shipping methods'), 'empty' => KText::_('SETUP_ASSISTANT_SHIPPING_NONE', 'None yet. Needed only when you send goods.'), 'button' => KText::_('SETUP_ASSISTANT_SHIPPING_MANAGE', 'Add or change shipping methods'), 'intro' => KText::_('SETUP_ASSISTANT_SHIPPING_DIALOG_INTRO', 'Add a shipping method with Add, or click one to change it. Only active methods are offered at checkout.')),
						) as $kind => $list) { ?>
							<section class="card cb-sa-method-list" data-kind="<?php echo hsc($kind);?>">
								<div class="card-body">
									<h2 class="cb-sa-method-title"><?php echo hsc($list['title']);?></h2>
									<?php if ($list['methods']) { ?>
										<ul class="cb-sa-method-items">
											<?php foreach ($list['methods'] as $method) { ?>
												<li>
													<span class="cb-sa-method-name"><?php echo hsc($method->title);?></span>
													<span class="badge <?php echo $method->published ? 'text-bg-success' : 'text-bg-secondary';?>"><?php echo $method->published ? KText::_('SETUP_ASSISTANT_METHOD_OFFERED', 'Offered at checkout') : KText::_('SETUP_ASSISTANT_METHOD_NOT_OFFERED', 'Not active');?></span>
												</li>
											<?php } ?>
										</ul>
									<?php } else { ?>
										<p class="cb-sa-method-none"><?php echo hsc($list['empty']);?></p>
									<?php } ?>
									<?php if ($this->mayAct) { ?>
										<button type="button" class="btn btn-outline-primary btn-sm cb-sa-list-dialog" data-list-controller="<?php echo hsc($list['controller']);?>" data-dialog-title="<?php echo hsc($list['title']);?>" data-dialog-intro="<?php echo hsc($list['intro']);?>">
											<span class="fa fa-pencil-alt" aria-hidden="true"></span> <?php echo hsc($list['button']);?>
										</button>
									<?php } ?>
								</div>
							</section>
						<?php } ?>
					</div>

				<?php } elseif ($type === 'links' && $this->currentKey === 'procurement') { ?>

					<?php // Purchasing systems: nothing to set before a customer asks - what they will need, and where the store stands. ?>
					<div class="cb-sa-punchout">
						<p class="cb-sa-punchout-accounts"><?php echo $this->punchout['accounts']
							? hsc(sprintf(KText::_('SETUP_ASSISTANT_PUNCHOUT_ACCOUNTS', 'Connected purchasing systems: %d.'), $this->punchout['accounts']))
							: KText::_('SETUP_ASSISTANT_PUNCHOUT_NO_ACCOUNTS', 'No purchasing system is connected yet. When a customer asks, their administrator connects it with a system access in their customer area; you then check its settings under PunchOut and purchase orders.');?></p>
						<?php if (!$this->punchout['takesOrders']) { ?>
							<div class="alert alert-warning cb-sa-punchout-orders"><?php echo KText::_('PUNCHOUT_ADMIN_NO_ORDERS', 'Purchase orders from purchasing systems are taken only while the shop\'s own checkout is on (Commerce 2). Carts still go back to the purchasing systems.');?></div>
						<?php } ?>
						<h2 class="cb-sa-method-title"><?php echo KText::_('SETUP_ASSISTANT_PUNCHOUT_ADDRESSES', 'The addresses a purchasing system needs');?></h2>
						<p class="form-text mt-0"><?php echo KText::_('SETUP_ASSISTANT_PUNCHOUT_ADDRESSES_TEXT', 'The customer\'s purchasing team asks for these when they connect your shop. cXML is what SAP Ariba and Coupa use, OCI what SAP systems use.');?></p>
						<ul class="cb-sa-jobs cb-sa-punchout-endpoints">
							<?php foreach ($this->punchout['endpoints'] as $endpointKey => $endpoint) { ?>
								<li class="cb-sa-job">
									<div class="cb-sa-job-head"><strong><?php echo hsc($endpoint['label']);?></strong></div>
									<div class="cb-sa-job-line">
										<code id="cb-sa-endpoint-<?php echo hsc($endpointKey);?>"><?php echo hsc($endpoint['url']);?></code>
										<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-copy" data-copy-target="cb-sa-endpoint-<?php echo hsc($endpointKey);?>">
											<span class="fa fa-copy" aria-hidden="true"></span> <span class="cb-sa-copy-text"><?php echo KText::_('SETUP_ASSISTANT_COPY', 'Copy');?></span>
										</button>
									</div>
								</li>
							<?php } ?>
						</ul>
					</div>

				<?php } elseif ($type === 'jobs') { ?>

					<?php if (!$state['jobs']) { ?>
						<p class="cb-sa-allclear"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_NO_JOBS', 'Nothing needs to run on a schedule for what your store uses right now.');?></p>
					<?php } else { ?>
						<?php $schedulerTexts = ConfigboxScheduledJobsHelper::getSchedulerTexts(); ?>
						<?php if ($schedulerTexts['fallback'] !== '') { ?>
							<p class="cb-sa-jobs-fallback"><?php echo hsc($schedulerTexts['fallback']);?></p>
						<?php } ?>
						<ul class="cb-sa-jobs">
							<?php foreach ($state['jobs'] as $job) { ?>
								<li class="cb-sa-job" data-job="<?php echo hsc($job['key']);?>" data-job-state="<?php echo hsc($job['state']);?>">
									<div class="cb-sa-job-head">
										<span class="fa <?php echo $job['warning'] ? 'fa-exclamation-circle cb-sa-job-icon--todo' : 'fa-check-circle cb-sa-job-icon--done';?>" aria-hidden="true"></span>
										<strong><?php echo hsc($job['name']);?></strong>
									</div>
									<p class="cb-sa-job-text"><?php echo hsc($job['text']);?></p>
									<?php if ($job['line'] !== '') { ?>
										<div class="cb-sa-job-line">
											<code id="cb-sa-job-line-<?php echo hsc($job['key']);?>"><?php echo hsc($job['line']);?></code>
											<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-copy" data-copy-target="cb-sa-job-line-<?php echo hsc($job['key']);?>">
												<span class="fa fa-copy" aria-hidden="true"></span> <span class="cb-sa-copy-text"><?php echo KText::_('SETUP_ASSISTANT_COPY', 'Copy');?></span>
											</button>
										</div>
									<?php } ?>
								</li>
							<?php } ?>
						</ul>
						<p class="form-text"><?php echo ConfigboxHelpHelper::getArticleLinkHtml(ConfigboxScheduledJobsHelper::HELP_ARTICLE, KText::_('SETUP_ASSISTANT_JOBS_HELP', 'How to add the lines to the scheduler'), $schedulerTexts['helpAnchor']);?></p>
						<button type="button" class="btn btn-outline-primary cb-sa-check-again">
							<span class="cb-sa-idle"><span class="fa fa-sync" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_CHECK_AGAIN', 'Check again');?></span>
							<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_CHECKING', 'Checking...');?></span>
						</button>
					<?php } ?>

				<?php } elseif ($type === 'summary') { ?>

					<ul class="cb-sa-summary">
						<?php foreach ($this->steps as $key => $listStep) { if (in_array($listStep['type'], array('features', 'summary'), true)) { continue; } ?>
							<li data-step-key="<?php echo hsc($key);?>" data-step-state="<?php echo hsc($listStep['state']['state']);?>">
								<span class="<?php echo $badgeClass($listStep['state']['state']);?>"><span class="fa <?php echo $stateIcon($listStep['state']['state']);?>" aria-hidden="true"></span> <?php echo hsc(ConfigboxSetupAssistant::getStateLabel($listStep['state']['state']));?></span>
								<a href="<?php echo hsc($listStep['url']);?>"><?php echo hsc($listStep['title']);?></a>
								<?php if ($listStep['state']['items']) { ?>
									<ul>
										<?php foreach ($listStep['state']['items'] as $item) { ?>
											<li><?php echo hsc($item['title']);?></li>
										<?php } ?>
									</ul>
								<?php } ?>
							</li>
						<?php } ?>
					</ul>

						<section class="card cb-sa-next-steps">
							<div class="card-body">
								<h2 class="cb-sa-method-title"><?php echo KText::_('SETUP_ASSISTANT_NEXT_TITLE', 'Next: your first product');?></h2>
								<p><?php echo KText::_('SETUP_ASSISTANT_NEXT_TEXT', 'Your store is set up. What it sells is built under Products: a product has pages, each page asks questions, and each question has answers to choose from - with a price where one applies.');?></p>
								<ul class="cb-sa-next-list">
									<li><a href="<?php echo hsc($this->nextSteps['urlProducts']);?>" target="_blank" rel="noopener" class="cb-sa-next-products"><?php echo KText::_('SETUP_ASSISTANT_NEXT_PRODUCTS', 'Open Products and add your first one');?><?php echo '<span class="visually-hidden"> '.KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)').'</span>';?></a></li>
									<li><?php echo $this->nextSteps['productsHelpHtml'];?></li>
									<li><?php echo $this->nextSteps['addProductHelpHtml'];?></li>
									<?php if ($this->hasAssistantTab) { ?><li><?php echo KText::_('SETUP_ASSISTANT_NEXT_ASSISTANT', 'Or let the Assistant tab on the right edge of the screen build a first product with you from a description.');?></li><?php } ?>
								</ul>
							</div>
						</section>

				<?php } ?>

				<?php if ($step['links']) { ?>
					<p class="cb-sa-links-title"><?php echo KText::_('SETUP_ASSISTANT_MORE_SETTINGS', 'More settings, in a new tab:');?></p>
					<ul class="cb-sa-links">
						<?php foreach ($step['links'] as $label => $url) { if ($url === '') { continue; } ?>
							<li><a class="btn btn-outline-secondary btn-sm" href="<?php echo hsc($url);?>" target="_blank" rel="noopener"><?php echo hsc($label);?><span class="visually-hidden"> <?php echo KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)');?></span></a></li>
						<?php } ?>
					</ul>
				<?php } ?>

			</div>

			<div class="cb-sa-error alert alert-danger" role="alert" hidden></div>

			<footer class="cb-sa-nav">
				<?php if ($this->urlBack !== '') { ?>
					<a class="btn btn-outline-secondary cb-sa-back" href="<?php echo hsc($this->urlBack);?>"><span class="fa fa-arrow-left" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_BACK', 'Back');?></a>
				<?php } ?>
				<span class="cb-sa-nav-spacer"></span>
				<?php if ($this->mayAct) { ?>
					<?php if (!in_array($type, array('features', 'summary'), true)) { ?>
						<button type="button" class="btn btn-link cb-sa-skip">
							<span class="cb-sa-idle"><?php echo KText::_('SETUP_ASSISTANT_SKIP', 'Skip this step');?></span>
							<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECK_WORKING', 'Working...');?></span>
						</button>
					<?php } ?>
					<button type="button" class="btn btn-primary cb-sa-next" data-action="<?php echo hsc(($type === 'features') ? 'storeFeatures' : (($type === 'fields') ? 'storeStep' : (($type === 'summary') ? 'finish' : 'confirmStep')));?>">
						<span class="cb-sa-idle"><?php echo in_array($type, array('features', 'fields'), true) ? KText::_('SETUP_ASSISTANT_SAVE_CONTINUE', 'Save and continue') : (($type === 'summary') ? KText::_('SETUP_ASSISTANT_FINISH', 'Go to the dashboard') : KText::_('SETUP_ASSISTANT_CONTINUE', 'Continue'));?> <?php if ($type !== 'summary') { ?><span class="fa fa-arrow-right" aria-hidden="true"></span><?php } ?></span>
						<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_SAVING', 'Saving...');?></span>
					</button>
				<?php } ?>
			</footer>

		</section>

	</div>

</div>
