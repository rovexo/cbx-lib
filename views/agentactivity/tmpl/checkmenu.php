<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A filter of the agent activity lists that is a menu of checkboxes - "Show" (the categories) and
 * "Agents" (the connections). A Bootstrap 5 dropdown that stays open while ticking; the ticked values
 * travel in one hidden field (`none` for nothing ticked), which assets/javascript/agentActivity.js keeps
 * in step and the list reloads on. Included by ConfigboxAgentLogHelper::renderCheckMenu().
 *
 * @var array $menu name, id, label, buttonText, groups[] (label, nested, items: value => [label, note]),
 *                  chosen (string[]), defaults (string[]), shortcuts (key => [label, values[]]), texts,
 *                  [emptyWhenAll] - everything ticked sends an empty value (no narrowing at all),
 *                  [note] - a line under the shortcuts, [searchPlaceholder] - a field to find an item in a long menu
 */

$chosen = array_flip($menu['chosen']);
$all = array();

foreach ($menu['groups'] as $group) {
	$all = array_merge($all, array_keys($group['items']));
}
?>
<div class="cb-agentlog-filter cb-agentlog-filter-<?php echo hsc($menu['name']);?>">
	<span class="cb-agentlog-filter-label" id="<?php echo hsc($menu['id']);?>-label"><?php echo hsc($menu['label']);?></span>
	<div class="dropdown cb-agentlog-menu" data-name="<?php echo hsc($menu['name']);?>"
		data-all="<?php echo hsc(implode(',', $all));?>"
		data-default="<?php echo hsc(implode(',', $menu['defaults']));?>"
		data-empty-when-all="<?php echo !empty($menu['emptyWhenAll']) ? '1' : '0';?>"
		<?php foreach ($menu['texts'] as $key => $text) { ?>
			data-text-<?php echo hsc($key);?>="<?php echo hsc($text);?>"
		<?php } ?>>
		<input type="hidden" name="<?php echo hsc($menu['name']);?>" value="<?php echo hsc((!empty($menu['emptyWhenAll']) && !array_diff($all, $menu['chosen'])) ? '' : ($menu['chosen'] ? implode(',', $menu['chosen']) : 'none'));?>" />
		<button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle cb-agentlog-menu-toggle" id="<?php echo hsc($menu['id']);?>-toggle" aria-expanded="false" aria-haspopup="true" aria-labelledby="<?php echo hsc($menu['id']);?>-label <?php echo hsc($menu['id']);?>-toggle"><span class="cb-agentlog-menu-toggle-text"><?php echo hsc($menu['buttonText']);?></span></button>
		<div class="dropdown-menu cb-agentlog-menu-panel" aria-labelledby="<?php echo hsc($menu['id']);?>-label">

			<?php if ($menu['shortcuts']) { ?>
				<div class="cb-agentlog-menu-shortcuts">
					<?php foreach ($menu['shortcuts'] as $key => $shortcut) { ?>
						<button type="button" class="btn btn-sm btn-link cb-agentlog-menu-pick" data-values="<?php echo hsc(implode(',', $shortcut[1]));?>"><?php echo hsc($shortcut[0]);?></button>
					<?php } ?>
				</div>
				<div class="dropdown-divider"></div>
			<?php } ?>

			<?php if (!empty($menu['searchPlaceholder']) && count($all) > 8) { ?>
				<div class="cb-agentlog-menu-find">
					<input type="search" class="form-control form-control-sm cb-agentlog-menu-search" placeholder="<?php echo hsc($menu['searchPlaceholder']);?>" aria-label="<?php echo hsc($menu['searchPlaceholder']);?>" autocomplete="off" />
				</div>
			<?php } ?>

			<?php if (!empty($menu['note'])) { ?>
				<p class="cb-agentlog-menu-hint"><?php echo hsc($menu['note']);?></p>
			<?php } ?>

			<?php foreach ($menu['groups'] as $groupKey => $group) { ?>
				<?php $values = array_keys($group['items']); ?>
				<?php if (!empty($group['nested'])) { ?>
					<?php $ticked = count(array_intersect_key(array_flip($values), $chosen)); ?>
					<label class="dropdown-item cb-agentlog-menu-item cb-agentlog-menu-parent">
						<input type="checkbox" class="form-check-input cb-agentlog-menu-group" data-group="<?php echo hsc($groupKey);?>"<?php echo ($ticked === count($values)) ? ' checked="checked"' : '';?><?php echo ($ticked > 0 && $ticked < count($values)) ? ' data-indeterminate="1"' : '';?> />
						<span><?php echo hsc($group['label']);?></span>
					</label>
				<?php } elseif ((string) $group['label'] !== '') { ?>
					<h6 class="dropdown-header"><?php echo hsc($group['label']);?></h6>
				<?php } ?>
				<?php foreach ($group['items'] as $value => $item) { ?>
					<label class="dropdown-item cb-agentlog-menu-item<?php echo !empty($group['nested']) ? ' cb-agentlog-menu-child' : '';?>"<?php echo isset($item[2]) ? ' data-actors="'.hsc($item[2]).'"' : '';?>>
						<input type="checkbox" class="form-check-input cb-agentlog-menu-check" value="<?php echo hsc($value);?>" data-in-group="<?php echo hsc($groupKey);?>"<?php echo isset($chosen[$value]) ? ' checked="checked"' : '';?> />
						<span><?php echo hsc($item[0]);?></span>
						<?php if ((string) $item[1] !== '') { ?>
							<small class="cb-agentlog-menu-note"><?php echo hsc($item[1]);?></small>
						<?php } ?>
					</label>
				<?php } ?>
			<?php } ?>

		</div>
	</div>
</div>
