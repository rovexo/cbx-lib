<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The screen Account requests: the kinds as tabs, then one row per request that opens to what the person told
 * the store and the decision (configbox/requestRows). Each kind brings the template of what opens - `card` in
 * ConfigboxCommerce2CustomerArea::getRequestTypeRegistry().
 *
 * @var $this ConfigboxViewCompanies
 */
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="cb-requests">

	<header class="cb-requests-head">
		<div class="cb-requests-heading">
			<h1 class="cb-title cb-requests-title"><?php echo KText::_('COMMERCE2_TITLE_ACCOUNT_REQUESTS', 'Account requests');?></h1>
			<p class="cb-requests-intro"><?php echo KText::_('ACCOUNT_REQUESTS_INTRO', 'People who asked for an account in your shop, the oldest first.');?></p>
		</div>
		<?php if ($this->urlCompanies !== '') { ?><a class="btn btn-outline-secondary ajax-target-link cb-requests-to-companies" href="<?php echo $this->urlCompanies;?>"><?php echo KText::_('COMMERCE2_REQUESTS_TO_COMPANIES', 'All companies');?></a><?php } ?>
		<?php if (ConfigboxBackOfficePermissions::canEditSettings()) { ?>
			<a class="btn btn-outline-secondary ajax-target-link cb-sales-partner-settings-link" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_LINK', 'Settings');?></a>
		<?php } ?>
	</header>

	<nav class="cb-requests-tabs" aria-label="<?php echo hsc(KText::_('COMMERCE2_REQUEST_TYPE_FILTER', 'Kind of request'));?>">
		<?php foreach ($this->typeFilters as $filter) { ?>
			<a class="ajax-target-link cb-requests-type<?php echo $filter['active'] ? ' is-active' : '';?>" data-request-type="<?php echo hsc($filter['type']);?>" href="<?php echo $filter['url'];?>"<?php echo $filter['active'] ? ' aria-current="true"' : '';?>><?php echo hsc($filter['label']);?> <span class="cb-requests-type-count" data-count-of="<?php echo hsc($filter['type']);?>"><?php echo (int) $filter['count'];?></span></a>
		<?php } ?>
	</nav>

	<?php if (!$this->hasNotifyAddresses && ConfigboxBackOfficePermissions::canEditSettings()) { ?>
		<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 py-2 m-0 cb-requests-nobody-notified">
			<span class="flex-grow-1"><?php echo KText::_('ACCOUNT_REQUESTS_NOBODY_NOTIFIED', 'Nobody gets an e-mail when a request comes in. Say in Settings who should.');?></span>
			<a class="alert-link text-nowrap ajax-target-link cb-requests-notify-settings" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_REQUESTS_OPEN_SETTINGS', 'Open the settings');?></a>
		</div>
	<?php } ?>

	<?php if (!$this->pending) { ?>
		<div class="cb-requests-empty">
			<p class="cb-requests-empty-title"><?php echo hsc($this->getEmptyTitle());?></p>
			<?php if ($this->hasNotifyAddresses) { ?><p class="cb-requests-empty-hint"><?php echo KText::_('ACCOUNT_REQUESTS_EMPTY_HINT', 'New requests show up here, and the people who decide them get an e-mail.');?></p><?php } ?>
		</div>
	<?php } else { ?>
		<div class="cb-requests-list">
			<?php foreach ($this->pending as $request) {
				$definition = ConfigboxCommerce2CustomerArea::getRequestTypeDefinition($request);
				$this->request = $request;
				$this->requestSuggestedCompanyId = $request->similar ? (int) $request->similar[0]->id : 0;
				$this->card = $this->describeRequest($request);
				$this->cardTemplate = ($definition['card'] !== '') ? $definition['card'] : 'partnerrequest';
				$this->renderView('requestrow');
			} ?>
		</div>
	<?php } ?>

	<?php if (!empty($this->counts['rejected'])) { ?>
		<p class="cb-requests-declined-count"><?php echo hsc($this->getCountText('rejected'));?></p>
	<?php } ?>

	<?php // The line a decided request turns into (configbox/requestRows fills it in). ?>
	<template data-request-done>
		<div class="cb-request-done" role="status" tabindex="-1">
			<svg class="cb-request-done-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9"/></svg>
			<span data-text></span>
			<a class="ajax-target-link cb-request-done-link" href="#"></a>
		</div>
	</template>

</div>
</div>
