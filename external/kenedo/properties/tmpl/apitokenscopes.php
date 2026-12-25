<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyApitokenscopes
 *
 * A grid, not a list: areas down the side, read / write across. That is the shape of the vocabulary
 * (ConfigboxApiTokenHelper::getAreas()) and the shape an admin reasons in - "this token may write
 * orders and read customers" is a row and two cells, not a hunt through twelve checkboxes.
 *
 * A cell that is not a grantable scope still renders, disabled and explained: store:read is every
 * token's floor, and code has no read because reading a code calculation is reading the catalog.
 * Leaving those cells blank would read as a broken form rather than a deliberate rule.
 */

$value  = isset($this->data->{$this->propertyName}) ? $this->data->{$this->propertyName} : $this->getPropertyDefinition('default', '');
$chosen = array_filter(array_map('trim', explode(',', (string) $value)));

// A link may name a preset (&preset=improve) for a new key: its boxes are ticked instead of the default.
if (empty($this->data->id)) {
	$presets = ConfigboxApiTokenHelper::getPresets();
	$wanted = KRequest::getKeyword('preset', '');
	if (isset($presets[$wanted])) {
		$chosen = $presets[$wanted]['scopes'];
	}
}

$areas  = ConfigboxApiTokenHelper::getAreas();
$levels = array(ConfigboxApiTokenHelper::LEVEL_READ, ConfigboxApiTokenHelper::LEVEL_WRITE, ConfigboxApiTokenHelper::LEVEL_ORDER);
$floor  = ConfigboxApiTokenHelper::getFloorScopes();

?>
<?php // The marker tells "no box ticked" from "field not submitted" - see the property's getDataFromRequest(). ?>
<input type="hidden" name="<?php echo hsc($this->propertyName);?>_submitted" value="1" />

<?php // The presets, as buttons that tick the grid. Same list the CLI's --preset uses
      // (ConfigboxApiTokenHelper::getPresets()), so the two chooser surfaces cannot disagree, and
      // the preset is never stored - clicking one only sets checkboxes. ?>
<div class="d-flex flex-wrap align-items-center gap-1 mb-2" data-scope-presets-for="<?php echo hsc($this->propertyName);?>">
	<span class="small text-body-secondary me-1"><?php echo hsc(KText::_('API_TOKEN_SCOPES_PRESETS', 'Presets:'));?></span>
	<?php foreach (ConfigboxApiTokenHelper::getPresets() as $presetName => $preset) { ?>
		<button type="button"
		        class="btn btn-sm btn-outline-secondary"
		        data-scope-preset="<?php echo hsc(implode(',', $preset['scopes']));?>"
		        title="<?php echo hsc($preset['description'].' ('.implode(', ', $preset['scopes']).')');?>"><?php echo hsc($presetName);?></button>
	<?php } ?>
</div>

<?php // A NEW key may act as one customer - what `configbox:token:mint --for-customer --order-limit` and the
      // MCP tool cbx_create_api_key do. Only when creating: who a key acts as is never changed afterwards
      // (ConfigboxModelApiTokens::validateData keeps the stored value), so an edit does not offer it.
      // ConfigboxControllerAdminapitokens::store() hands both to ConfigboxApiTokenHelper::mint(). ?>
<?php if (empty($this->data->id)) { ?>
<div class="row g-2 mb-3 cb-api-key-acts-as">
	<div class="col-md-8">
		<label class="form-label small mb-1" for="api-key-acts-as"><?php echo hsc(KText::_('API_KEY_ACTS_AS', 'Acts as a customer (optional)'));?></label>
		<select class="form-select form-select-sm cb-api-key-acts-as-select" id="api-key-acts-as" name="cb_user_id" data-picker-search-url="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminpicker&task=customers&output_mode=view_only', false));?>" data-picker-min-chars="0" placeholder="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>">
			<option value=""></option>
		</select>
		<div class="form-text"><?php echo hsc(KText::_('API_KEY_ACTS_AS_HINT', 'Only for a key that shops or reads as one customer, at that customer\'s prices - then tick the storefront, account or partner rows only. Empty: a key of the store.'));?></div>
	</div>
	<div class="col-md-4">
		<label class="form-label small mb-1" for="api-key-order-limit"><?php echo hsc(KText::_('API_KEY_ORDER_LIMIT', 'Orders alone up to'));?></label>
		<input type="number" min="0" step="0.01" class="form-control form-control-sm cb-api-key-order-limit" id="api-key-order-limit" name="order_limit_net" value="" />
		<div class="form-text"><?php echo hsc(KText::_('API_KEY_ORDER_LIMIT_HINT', 'With storefront order: net per order, in the base currency. A larger order waits for a person. Empty: no limit of its own.'));?></div>
	</div>
</div>
<?php } ?>

<table class="table table-sm align-middle mb-2" data-scope-grid="<?php echo hsc($this->propertyName);?>">
	<thead>
		<tr>
			<th scope="col" class="fw-normal text-body-secondary small"><?php echo hsc(KText::_('Area'));?></th>
			<?php foreach ($levels as $level) { ?>
				<th scope="col" class="fw-normal text-body-secondary small text-center" style="width: 5.5rem;"><code><?php echo hsc($level);?></code></th>
			<?php } ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ($areas as $area => $info) { ?>
			<tr>
				<?php // The field column is narrow (a Kenedo form's), so the row shows the area name and keeps
				      // what it holds as a tooltip - a description that wrapped to eight lines per row made
				      // the grid unreadable, and the name is what an admin scans for. ?>
				<th scope="row" class="fw-normal" title="<?php echo hsc($info['holds']);?>">
					<code><?php echo hsc($area);?></code>
				</th>
				<?php foreach ($levels as $level) {
					$scope = ConfigboxApiTokenHelper::scope($area, $level);
					$grantable = in_array($level, $info['levels'], true);
					$isFloor = in_array($scope, $floor, true);
					?>
					<td class="text-center">
						<?php if ($grantable) { ?>
							<div class="form-check d-inline-block m-0">
								<input class="form-check-input"
								       type="checkbox"
								       name="<?php echo hsc($this->propertyName);?>[]"
								       id="<?php echo hsc($this->propertyName.'-'.$area.'-'.$level);?>"
								       value="<?php echo hsc($scope);?>"
								       title="<?php echo hsc($scope);?>"
								       <?php echo in_array($scope, $chosen, true) ? 'checked="checked"' : '';?> />
								<label class="form-check-label visually-hidden" for="<?php echo hsc($this->propertyName.'-'.$area.'-'.$level);?>"><?php echo hsc($scope);?></label>
							</div>
						<?php } elseif ($isFloor) { ?>
							<span class="small text-body-secondary" title="<?php echo hsc(KText::_('Every API key has this. It cannot be granted or withheld.'));?>"><?php echo hsc(KText::_('always'));?></span>
						<?php } elseif ($level === ConfigboxApiTokenHelper::LEVEL_ORDER) { ?>
							<span class="small text-body-secondary" title="<?php echo hsc(KText::_('Placing orders in a customer\'s name exists for the storefront only.'));?>">&mdash;</span>
						<?php } else { ?>
							<span class="small text-body-secondary" title="<?php echo hsc(KText::_('Not a scope: reading a code calculation is catalog:read.'));?>">&mdash;</span>
						<?php } ?>
					</td>
				<?php } ?>
			</tr>
		<?php } ?>
	</tbody>
</table>
<div class="form-text">
	<?php echo hsc(KText::_('Write covers read within its area. Nothing carries across areas. code:write is permission to run PHP on this server - grant it only by hand, never as a matter of course.'));?>
</div>
<script>
// A preset button sets the grid to exactly its scopes: everything off, then those on. Plain DOM -
// this is a form control, not a widget, and it must not depend on the admin's AMD modules having
// loaded. Scoped to this property's own grid by the data attribute, so two of these on one page
// would not cross-talk.
(function () {
	const presets = document.querySelector('[data-scope-presets-for="<?php echo hsc($this->propertyName);?>"]');
	const grid    = document.querySelector('[data-scope-grid="<?php echo hsc($this->propertyName);?>"]');

	if (!presets || !grid) {
		return;
	}

	presets.addEventListener('click', (event) => {
		const button = event.target.closest('[data-scope-preset]');

		if (!button) {
			return;
		}

		const wanted = button.getAttribute('data-scope-preset').split(',');

		grid.querySelectorAll('input[type="checkbox"]').forEach((box) => {
			box.checked = wanted.includes(box.value);
		});
	});
})();
</script>
