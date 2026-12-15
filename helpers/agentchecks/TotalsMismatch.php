<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Figures in one answer that do not add up: net plus tax is not gross, or the lines of a cart, a
 * quote or an order do not sum to its total.
 */
class ConfigboxAgentCheckTotalsMismatch extends ConfigboxAgentCheck {

	/** Rounding to cents, per figure. */
	const TOLERANCE = 0.011;

	public function getKind() {
		return ConfigboxAgentCheckHelper::KIND_STATE;
	}

	public function getSeverity() {
		return ConfigboxAgentCheckHelper::SEVERITY_MEDIUM;
	}

	public function getTitle() {
		return 'Prices in one answer do not add up';
	}

	public function check(ConfigboxAgentCheckContext $call) {

		if (!$call->isOk() || !$call->result) {
			return array();
		}

		$findings = array();

		foreach (self::findMoney($call->result) as $path => $money) {

			if ($money['tax'] === null) {
				continue;
			}

			if (abs($money['net'] + $money['tax'] - $money['gross']) > self::TOLERANCE) {
				$findings[] = array(
					'description' => self::shortName($call->tool).' answered a price that does not add up: `'.$path.'` has net '.self::fmt($money['net']).' plus tax '.self::fmt($money['tax'])
						.' = '.self::fmt($money['net'] + $money['tax']).', but gross '.self::fmt($money['gross']).'.',
					'key'  => $call->tool.'|'.preg_replace('/\.\d+\./', '.N.', $path),
					'once' => true,
				);
				// One is enough to say the answer is off; a broken tax rate would fill the page.
				break;
			}
		}

		// The lines against the total they are the lines of.
		foreach (array('positions', 'lines') as $listKey) {

			if (empty($call->result[$listKey]) || !is_array($call->result[$listKey]) || !isset($call->result['totals']) || !is_array($call->result['totals'])) {
				continue;
			}

			$total = isset($call->result['totals']['items']['net']) ? $call->result['totals']['items']['net'] : (isset($call->result['totals']['net']) ? $call->result['totals']['net'] : null);

			if (!is_numeric($total)) {
				continue;
			}

			$sum = 0.0;
			$complete = true;

			foreach ($call->result[$listKey] as $line) {

				$net = null;

				foreach (array('lineTotal', 'total', 'totals') as $moneyKey) {
					if (is_array($line) && isset($line[$moneyKey]['net']) && is_numeric($line[$moneyKey]['net'])) {
						$net = (float) $line[$moneyKey]['net'];
						break;
					}
				}

				if ($net === null && is_array($line) && isset($line['lineNet']) && is_numeric($line['lineNet'])) {
					$net = (float) $line['lineNet'];
				}

				if ($net === null) {
					$complete = false;
					break;
				}

				$sum += $net;
			}

			$discount = (isset($call->result['totals']['discount']) && is_numeric($call->result['totals']['discount'])) ? (float) $call->result['totals']['discount'] : 0.0;

			if ($complete && abs($sum - (float) $total) > self::TOLERANCE * count($call->result[$listKey]) && abs($sum - $discount - (float) $total) > self::TOLERANCE * count($call->result[$listKey])) {
				$findings[] = array(
					'description' => self::shortName($call->tool).' answered '.count($call->result[$listKey]).' line(s) that sum to '.self::fmt($sum).' net, but a total of '.self::fmt((float) $total).' net.',
					'key'  => $call->tool.'|sum',
					'once' => true,
				);
			}
		}

		return $findings;
	}

	protected static function fmt($number) {
		return number_format((float) $number, 2, '.', '');
	}

}
