<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The texts of a language in a list, to be approved, written anew or translated again. Part: reviewtext, billed.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
$plan = $this->plan;
$end = min($this->total, $this->choice['start'] + $this->getPageSize());
?>
<div class="cb-toolbar">
	<h1 class="cb-title"><?php echo hsc($this->language['name']);?></h1>
	<div class="cb-task-buttons">
		<?php if ($this->hasPreview) { ?>
			<button type="button" class="btn btn-outline-secondary" data-languages-shop><?php echo hsc(KText::_('CBX_TRANSLATE_IN_SHOP', 'Check it in your shop'));?></button>
		<?php } ?>
		<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl('add', $plan->to));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_SETTINGS', 'Settings'));?></a>
		<?php if ($this->language['isLive']) { ?>
			<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl('switchon', $plan->to));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_LIVE', 'Live'));?></a>
		<?php } else { ?>
			<a class="btn btn-primary" href="<?php echo hsc($this->getUrl('switchon', $plan->to));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_SWITCH_ON', 'Switch the language on'));?></a>
		<?php } ?>
	</div>
</div>
<p><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_CHECK_APPROVED', '%1$s of %2$s texts are approved'), $this->formatNumber($this->counts['approved']), $this->formatNumber($this->counts['total'])));?>.
	<?php if ($this->hasPreview) { echo hsc(KText::_('CBX_TRANSLATE_LIST_OR_SHOP', 'The list is best for e-mails and single texts, your shop for whole products.')); } ?></p>

<?php if ($plan->translator === 'agent' && $this->counts['again'] > 0) { ?>
	<div class="alert alert-info">
		<p><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_COLLECTED', 'Texts waiting for your agent: %s. Send it this message when you are through:'), $this->formatNumber($this->counts['again'])));?></p>
		<p class="cb-languages-message" id="cb-languages-again"><?php echo hsc($this->getAgentMessage($plan));?></p>
		<button type="button" class="btn btn-outline-secondary btn-sm" data-languages-copy="#cb-languages-again"><?php echo hsc(KText::_('CBX_TRANSLATE_COPY_MESSAGE', 'Copy the message'));?></button>
	</div>
<?php } elseif ($this->counts['open'] > 0 && $plan->translator === 'cbx') { ?>
	<p class="alert alert-info"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_OPEN_TEXTS', '%s texts wait to be translated.'), $this->formatNumber($this->counts['open'])));?>
	<a href="#" data-languages-task="setTranslator" data-translator="cbx"><?php echo hsc(KText::_('CBX_TRANSLATE_THEM_NOW', 'Translate them now'));?></a></p>
<?php } ?>

<form method="get" action="<?php echo hsc($this->getUrl('review', $plan->to));?>" class="cb-languages-filters" role="search">
	<input type="hidden" name="option" value="com_configbox">
	<input type="hidden" name="controller" value="adminlanguages">
	<input type="hidden" name="screen" value="review">
	<input type="hidden" name="language" value="<?php echo hsc($plan->to);?>">
	<?php
	$select = function($name, $label, array $options, $value) { ?>
		<div>
			<label class="form-label" for="cb-languages-<?php echo hsc($name);?>"><?php echo hsc($label);?></label>
			<select class="form-select" id="cb-languages-<?php echo hsc($name);?>" name="<?php echo hsc($name);?>" data-languages-select data-languages-filter>
				<?php foreach ($options as $key => $title) { ?><option value="<?php echo hsc((string) $key);?>"<?php echo ((string) $key === (string) $value) ? ' selected' : '';?>><?php echo hsc($title);?></option><?php } ?>
			</select>
		</div>
	<?php };
	$select('show', KText::_('CBX_TRANSLATE_SHOW', 'Show'), $this->shows, $this->choice['show']);
	$select('group', KText::_('CBX_TRANSLATE_WHAT', 'What'), array('' => KText::_('CBX_TRANSLATE_EVERYTHING', 'Everything')) + $this->groups, $this->choice['group']);
	$select('productId', KText::_('CBX_TRANSLATE_PRODUCT', 'Product'), array(0 => KText::_('CBX_TRANSLATE_ALL_PRODUCTS', 'All products')) + $this->products, $this->choice['productId']);
	?>
	<div>
		<label class="form-label" for="cb-languages-search"><?php echo hsc(KText::_('CBX_TRANSLATE_SEARCH', 'Search'));?></label>
		<div class="input-group">
			<input type="search" class="form-control" id="cb-languages-search" name="search" value="<?php echo hsc($this->choice['search']);?>">
			<button type="submit" class="btn btn-outline-secondary"><?php echo hsc(KText::_('CBX_TRANSLATE_FIND', 'Find'));?></button>
		</div>
	</div>
</form>

<?php if ($this->total === 0) { ?>
	<p class="cb-languages-empty"><?php echo hsc(($this->choice['show'] === 'look' && $this->choice['search'] === '') ? KText::_('CBX_TRANSLATE_NOTHING_TO_LOOK_AT', 'Nothing here needs a look.') : KText::_('CBX_TRANSLATE_NOTHING_FOUND', 'No texts match.'));?></p>
<?php } else { ?>
	<div class="table-responsive">
		<table class="table cb-languages-review" data-agent-translates="<?php echo ($plan->translator === 'agent') ? '1' : '0';?>">
			<thead><tr>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_WHERE', 'Where'));?></th>
				<th scope="col"><?php echo hsc(KenedoLanguageHelper::getLabel($plan->from));?></th>
				<th scope="col"><?php echo hsc($this->language['name']);?></th>
				<th scope="col"><span class="visually-hidden"><?php echo hsc(KText::_('CBX_TRANSLATE_WHAT_TO_DO', 'What to do'));?></span></th>
			</tr></thead>
			<tbody>
				<?php foreach ($this->texts as $text) {
					$this->text = $text;
					$this->renderView('reviewtext');
				} ?>
			</tbody>
		</table>
	</div>
	<div class="cb-languages-pages">
		<span class="text-muted"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_RANGE', '%1$s to %2$s of %3$s'), $this->formatNumber($this->choice['start'] + 1), $this->formatNumber($end), $this->formatNumber($this->total)));?></span>
		<?php if ($this->choice['start'] > 0) { ?><a class="btn btn-outline-secondary btn-sm" href="<?php echo hsc($this->getPageUrl(max(0, $this->choice['start'] - $this->getPageSize())));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_PREVIOUS', 'Previous'));?></a><?php } ?>
		<?php if ($end < $this->total) { ?><a class="btn btn-outline-secondary btn-sm" href="<?php echo hsc($this->getPageUrl($end));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_NEXT', 'Next'));?></a><?php } ?>
		<?php if (!in_array($this->choice['show'], array('missing', 'again'), true)) { ?>
			<button type="button" class="btn btn-outline-secondary ms-auto" data-languages-approve-all><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_APPROVE_ALL', 'Approve all %s'), $this->formatNumber($this->total)));?></button>
		<?php } ?>
	</div>
<?php } ?>
<?php $this->renderPartOf('admintranslationtexts', 'editor');?>
