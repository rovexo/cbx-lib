<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The period picker of the back office: a row of shortcut buttons (1d, 1w, 1m ...) and "Custom",
 * which opens a small box for a first and a last day.
 *
 * One control for every screen that looks at a time span - the sales territories map (figures per
 * period, fetched) and the conversation journal (a list filter, submitted). The markup comes from
 * render(), the behaviour from the AMD module `configbox/periodPicker`, the look from
 * `assets/css/period-picker.css` (getStyleSheetUrl()). What a chosen period DOES is the screen's
 * business: the module only reports the choice.
 *
 * A period is a key: one of the screen's shortcut keys, or a range of days written
 * `2026-01-01..2026-03-31` (both days included).
 */
class ConfigboxPeriodPickerHelper {

	/**
	 * @return string URL of the picker's stylesheet, for a view's getStyleSheetUrls()
	 */
	public static function getStyleSheetUrl() {
		return KenedoPlatform::p()->getUrlAssets().'/css/period-picker.css';
	}

	/**
	 * A range key as its two days.
	 *
	 * @param string $key
	 * @return string[]|null [first day, last day] as Y-m-d, in that order; null when the key is no valid range
	 */
	public static function parseRange($key) {

		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})\.\.(\d{4})-(\d{2})-(\d{2})$/', (string) $key, $m)) {
			return null;
		}

		if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || !checkdate((int) $m[5], (int) $m[6], (int) $m[4])) {
			return null;
		}

		$from = $m[1].'-'.$m[2].'-'.$m[3];
		$to = $m[4].'-'.$m[5].'-'.$m[6];

		return ($to < $from) ? array($to, $from) : array($from, $to);

	}

	/**
	 * How a range of days reads on the Custom button once it is chosen.
	 *
	 * @param string $from Y-m-d
	 * @param string $to Y-m-d
	 * @return string
	 */
	public static function getRangeLabel($from, $to) {

		$first = gmdate('j M Y', strtotime($from.' 00:00:00 UTC'));

		if ($from === $to) {
			return $first;
		}

		return $first.' – '.gmdate('j M Y', strtotime($to.' 00:00:00 UTC'));

	}

	/**
	 * The picker's markup.
	 *
	 * @param array $options
	 *   shortcuts   string[]  key => what the button says (short)
	 *   titles      string[]  key => the full wording, the button's tooltip (optional)
	 *   active      string    the period shown as chosen: a shortcut key or a range of days
	 *   label       string    the control's caption (default: Period)
	 *   note        string    a line under the two day fields (default: Both days are included.)
	 *   busyLabel   string    what a screen reader hears while the choice loads (optional)
	 *   help        string    HTML next to the caption - an info icon from KenedoHtml::getTooltip() (optional)
	 *   id          string    prefix for the ids the control needs (default: cb-period)
	 *   class       string    extra classes on the control
	 * @return string
	 */
	public static function render(array $options) {

		$shortcuts = isset($options['shortcuts']) ? (array) $options['shortcuts'] : array();
		$titles = isset($options['titles']) ? (array) $options['titles'] : array();
		$active = isset($options['active']) ? (string) $options['active'] : '';
		$label = isset($options['label']) ? (string) $options['label'] : KText::_('COMMERCE2_MAP_PERIOD_LABEL', 'Period');
		$note = isset($options['note']) ? (string) $options['note'] : KText::_('PERIOD_PICKER_NOTE', 'Both days are included.');
		$busyLabel = isset($options['busyLabel']) ? (string) $options['busyLabel'] : KText::_('PERIOD_PICKER_LOADING', 'Loading');
		$id = isset($options['id']) ? (string) $options['id'] : 'cb-period';
		$class = isset($options['class']) ? ' '.trim((string) $options['class']) : '';
		$help = isset($options['help']) ? (string) $options['help'] : '';

		$range = self::parseRange($active);
		$customText = KText::_('COMMERCE2_MAP_PERIOD_CUSTOM', 'Custom');
		$customTitle = KText::_('COMMERCE2_MAP_PERIOD_CUSTOM_TITLE', 'Choose the first and the last day');

		ob_start();
		?>
		<div class="cb-period<?php echo hsc($class);?>"
			data-period="<?php echo hsc($range ? $range[0].'..'.$range[1] : $active);?>"
			data-text-custom="<?php echo hsc($customText);?>"
			data-text-incomplete="<?php echo hsc(KText::_('COMMERCE2_MAP_RANGE_INCOMPLETE', 'Choose both days.'));?>"
			data-text-backwards="<?php echo hsc(KText::_('COMMERCE2_MAP_RANGE_BACKWARDS', 'The first day is after the last one.'));?>">
			<?php if ($help !== '') { ?>
				<div class="cb-period-head">
					<span class="cb-period-label" id="<?php echo hsc($id);?>-label"><?php echo hsc($label);?></span>
					<?php echo $help;?>
				</div>
			<?php } else { ?>
				<span class="cb-period-label" id="<?php echo hsc($id);?>-label"><?php echo hsc($label);?></span>
			<?php } ?>
			<div class="cb-period-row">
				<div class="btn-group btn-group-sm" role="group" aria-labelledby="<?php echo hsc($id);?>-label">
					<?php foreach ($shortcuts as $key => $short) { ?>
						<?php $isActive = (!$range && (string) $key === $active); ?>
						<?php $title = isset($titles[$key]) ? $titles[$key] : $short; ?>
						<button type="button" class="btn btn-outline-secondary cb-period-option<?php echo $isActive ? ' active' : '';?>" data-period="<?php echo hsc($key);?>" title="<?php echo hsc($title);?>" aria-label="<?php echo hsc($title);?>" aria-pressed="<?php echo $isActive ? 'true' : 'false';?>"><?php echo hsc($short);?></button>
					<?php } ?>
					<button type="button" class="btn btn-outline-secondary cb-period-custom<?php echo $range ? ' active' : '';?>" aria-pressed="<?php echo $range ? 'true' : 'false';?>" aria-expanded="false" aria-controls="<?php echo hsc($id);?>-popover" title="<?php echo hsc($customTitle);?>"><?php echo hsc($range ? self::getRangeLabel($range[0], $range[1]) : $customText);?></button>
				</div>
				<span class="spinner-border spinner-border-sm cb-period-busy" hidden="hidden" role="status" aria-label="<?php echo hsc($busyLabel);?>"></span>
			</div>

			<div class="cb-period-popover" id="<?php echo hsc($id);?>-popover" hidden="hidden" role="dialog" aria-label="<?php echo hsc($customTitle);?>">
				<div class="cb-period-fields">
					<label class="cb-period-field">
						<span><?php echo KText::_('COMMERCE2_MAP_PERIOD_FROM', 'First day');?></span>
						<input type="date" class="form-control form-control-sm cb-period-from" />
					</label>
					<label class="cb-period-field">
						<span><?php echo KText::_('COMMERCE2_MAP_PERIOD_TO', 'Last day');?></span>
						<input type="date" class="form-control form-control-sm cb-period-to" />
					</label>
				</div>
				<div class="cb-period-problem" hidden="hidden" role="alert"></div>
				<div class="cb-period-actions">
					<button type="button" class="btn btn-sm btn-primary cb-period-apply"><?php echo KText::_('COMMERCE2_MAP_PERIOD_APPLY', 'Apply');?></button>
					<button type="button" class="btn btn-sm btn-outline-secondary cb-period-cancel"><?php echo KText::_('COMMERCE2_MAP_PERIOD_CANCEL', 'Cancel');?></button>
				</div>
				<?php if ($note !== '') { ?>
					<p class="cb-period-note"><?php echo hsc($note);?></p>
				<?php } ?>
			</div>
		</div>
		<?php
		return ob_get_clean();

	}

}
