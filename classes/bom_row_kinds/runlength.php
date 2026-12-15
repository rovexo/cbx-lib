<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A run filled with standard segments: the shipped example of a custom row kind, and a real one -
 * a cable tray, a rail, a shelf run, a fence. Given a length from the configuration, the kind
 * yields as many standard segments as the run needs, a joiner between every two of them, and an
 * end cap at each end. The length may come from a question (its internal name), from a
 * calculation (calc:<id>), or be fixed; an optional short segment fills the remainder when one is
 * configured, otherwise the last standard segment is rounded up.
 *
 * Settings are plain text so the kind works over the API as well as in the form.
 */
class ConfigboxBomRowKindRunlength extends ConfigboxBomRowKind {

	public function getKey() {
		return 'runlength';
	}

	public function getLabel() {
		return KText::_('A run of segments');
	}

	public function getConfigFields() {
		return array(
			$this->infoField(KText::_('Fills a run length with standard segments, a joiner between every two, and an end cap at each end. The length comes from a question, a calculation or a fixed number.')),
			array('name' => 'length_source', 'type' => 'text', 'label' => KText::_('Where the run length comes from'), 'required' => true,
				'helpText' => KText::_('The internal name of a question the customer types the length into, or calc followed by a colon and a calculation id, or a fixed number.')),
			array('name' => 'length_unit', 'type' => 'select', 'label' => KText::_('Unit of that length'), 'default' => 'mm', 'choices' => array('mm' => 'mm', 'cm' => 'cm', 'm' => 'm')),
			array('name' => 'segment_part', 'type' => 'text', 'label' => KText::_('Part number of the standard segment'), 'required' => true),
			array('name' => 'segment_length', 'type' => 'text', 'label' => KText::_('Length of one standard segment'), 'required' => true, 'helpText' => KText::_('In the same unit as the run length.')),
			array('name' => 'short_part', 'type' => 'text', 'label' => KText::_('Part number of a short segment for the remainder'), 'helpText' => KText::_('Optional. Empty means the last standard segment is rounded up.')),
			array('name' => 'short_length', 'type' => 'text', 'label' => KText::_('Length of the short segment'), 'helpText' => KText::_('Optional. Given, the remainder takes as many short segments as it needs - and a standard segment instead when they would add up to one. Empty means one short segment cut to the remainder.')),
			array('name' => 'joiner_part', 'type' => 'text', 'label' => KText::_('Part number of the joiner'), 'helpText' => KText::_('Optional. One between every two segments.')),
			array('name' => 'end_cap_part', 'type' => 'text', 'label' => KText::_('Part number of the end cap'), 'helpText' => KText::_('Optional. Two per run.')),
		);
	}

	public function getConfigurationProblem($settings) {

		if (trim((string) $settings->get('length_source', '')) === '') {
			return KText::_('Say where the run length comes from.');
		}

		if (trim((string) $settings->get('segment_part', '')) === '' || (float) str_replace(',', '.', (string) $settings->get('segment_length', '')) <= 0) {
			return KText::_('The standard segment needs a part number and a positive length.');
		}

		return '';

	}

	public function resolve(array $row, $settings, array $selections, ConfigboxBomRowKindContext $context) {

		$yield = new ConfigboxBomRowKindYield();

		$length = $context->getNumber((string) $settings->get('length_source', ''));
		$segmentLength = (float) str_replace(',', '.', (string) $settings->get('segment_length', '0'));

		if ($length === null || $length <= 0) {
			return $yield->fail(KText::sprintf('No run length - nothing is chosen for %s', $settings->get('length_source', '')));
		}

		if ($segmentLength <= 0) {
			return $yield->fail(KText::_('The standard segment has no length'));
		}

		$unit = (string) $settings->get('length_unit', 'mm');
		$fullSegments = (int) floor($length / $segmentLength + 0.000001);
		$remainder = $length - $fullSegments * $segmentLength;
		$shortPart = trim((string) $settings->get('short_part', ''));
		$shortLength = (float) str_replace(',', '.', (string) $settings->get('short_length', '0'));

		if ($remainder > 0.000001 && $shortPart === '') {
			$fullSegments++;
			$remainder = 0;
		}

		// A short segment with a length of its own is a stock piece, so the remainder takes as many
		// as it needs - unless they would add up to a standard segment, which is then the better fill.
		// Without a length it is one piece cut to the remainder.
		$shortSegments = 0;
		if ($remainder > 0.000001) {
			$shortSegments = ($shortLength > 0) ? (int) ceil($remainder / $shortLength - 0.000001) : 1;
			if ($shortLength > 0 && $shortSegments * $shortLength >= $segmentLength - 0.000001) {
				$fullSegments++;
				$remainder = 0;
				$shortSegments = 0;
			}
		}

		$pieces = $fullSegments + $shortSegments;
		$reason = KText::sprintf('a run of %s %s in segments of %s', ConfigboxBomHelper::formatNumber($length), $unit, ConfigboxBomHelper::formatNumber($segmentLength));

		if ($fullSegments > 0) {
			$yield->part((string) $settings->get('segment_part', ''), $fullSegments, $reason);
		}

		if ($shortSegments > 0) {
			$shortReason = ($shortLength > 0)
				? KText::sprintf('the remainder of %s %s in short segments of %s', ConfigboxBomHelper::formatNumber($remainder), $unit, ConfigboxBomHelper::formatNumber($shortLength))
				: KText::sprintf('the remainder of %s %s', ConfigboxBomHelper::formatNumber($remainder), $unit);
			$yield->part($shortPart, $shortSegments, $shortReason);
		}

		$joiner = trim((string) $settings->get('joiner_part', ''));
		if ($joiner !== '' && $pieces > 1) {
			$yield->part($joiner, $pieces - 1, KText::sprintf('one joiner between every two of %s segments', $pieces));
		}

		$endCap = trim((string) $settings->get('end_cap_part', ''));
		if ($endCap !== '') {
			$yield->part($endCap, 2, KText::_('an end cap at each end'));
		}

		return $yield;

	}

	public function getPossiblePartNumbers(array $row, $settings) {
		$numbers = array();
		foreach (array('segment_part', 'short_part', 'joiner_part', 'end_cap_part') as $name) {
			$number = trim((string) $settings->get($name, ''));
			if ($number !== '') {
				$numbers[] = $number;
			}
		}
		return $numbers;
	}

	public function describe($row, $settings) {
		return KText::sprintf('a run of %s in segments of %s', $settings->get('length_source', ''), $settings->get('segment_part', ''));
	}

}
