<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The store's own checks on what AI agents are answered: assertions that run on every storefront
 * tool call of an agent, without a model, and note a FINDING when one fails.
 *
 * A review by a model reads a session afterwards and costs a call; an agent's feedback says how it
 * felt. Neither notices that a line was written into a cart that had already become a quote when
 * every call answered "done" and the agent was content. These checks do: they look at one call with
 * what the session did before it, and at the store's own data.
 *
 * A REGISTRY, ONE CLASS PER CHECK. Every file in helpers/agentchecks/ holds one class
 * ConfigboxAgentCheck<FileName> extending ConfigboxAgentCheck. A new check is a new file there -
 * nothing else to register. Each has a spec in tests/specs/api/agent-journal-checks.spec.ts, fed
 * through the test automation seam (ConfigboxAgentCheckHelper::runIsolated()).
 *
 * A FINDING has a kind (state: what the store answered does not add up; contract: an answer lacks
 * what the tool promises; flow: how the agent moved suggests it was lost), a severity (high, medium,
 * low), the two steps involved (the earlier one may be missing) and one plain sentence. It is stored
 * as an `agent_finding` event of the session by ConfigboxAgentJournalHelper::noteCall(), shown on the
 * session's page, given to the review as a fact, and counted in the session's `finding_count` - a
 * session with findings is reviewed first, whatever the agent said about it.
 *
 * Checks never throw to the caller and never change an answer: run() swallows a check's failure and
 * logs it.
 *
 * @see ConfigboxAgentJournalHelper::noteCall()
 * @see docs/technical/com_configbox_agent_journal_and_feedback.md
 */
class ConfigboxAgentCheckHelper {

	const KIND_STATE = 'state';
	const KIND_CONTRACT = 'contract';
	const KIND_FLOW = 'flow';

	const SEVERITY_HIGH = 'high';
	const SEVERITY_MEDIUM = 'medium';
	const SEVERITY_LOW = 'low';

	/** @var ConfigboxAgentCheck[]|null */
	protected static $checks = null;

	/**
	 * @return ConfigboxAgentCheck[] keyed by the check's id
	 */
	public static function getChecks() {

		if (self::$checks !== null) {
			return self::$checks;
		}

		self::$checks = array();

		$files = glob(__DIR__.'/agentchecks/*.php');
		sort($files);

		foreach ((array) $files as $file) {

			$class = 'ConfigboxAgentCheck'.basename($file, '.php');

			if (!class_exists($class, false)) {
				require_once $file;
			}

			if (class_exists($class, false) && is_subclass_of($class, 'ConfigboxAgentCheck')) {
				$check = new $class();
				self::$checks[$check->getId()] = $check;
			}
		}

		return self::$checks;
	}

	/**
	 * What the checks are, for the docs and the session page.
	 *
	 * @return array[] id => array(kind, severity, title)
	 */
	public static function describeChecks() {

		$out = array();

		foreach (self::getChecks() as $id => $check) {
			$out[$id] = array('kind' => $check->getKind(), 'severity' => $check->getSeverity(), 'title' => $check->getTitle());
		}

		return $out;
	}

	/**
	 * Runs every check on one call.
	 *
	 * @param ConfigboxAgentCheckContext $context
	 * @param string[]|null              $only Check ids to run; all when null.
	 * @return array[] Findings: check, kind, severity, description, step (the earlier step involved,
	 *                 0 when there is none), key (what makes it the same finding again)
	 */
	public static function run(ConfigboxAgentCheckContext $context, $only = null) {

		$findings = array();

		foreach (self::getChecks() as $id => $check) {

			if ($only !== null && !in_array($id, $only, true)) {
				continue;
			}

			try {

				foreach ((array) $check->check($context) as $finding) {

					if (!is_array($finding) || empty($finding['description'])) {
						continue;
					}

					$findings[] = array(
						'check'       => $id,
						'kind'        => $check->getKind(),
						'severity'    => isset($finding['severity']) ? (string) $finding['severity'] : $check->getSeverity(),
						'description' => (string) $finding['description'],
						'step'        => isset($finding['step']) ? (int) $finding['step'] : 0,
						'key'         => $id.'|'.(isset($finding['key']) ? (string) $finding['key'] : (string) $finding['description']),
						'once'        => !empty($finding['once']),
					);
				}

			}
			catch (Throwable $e) {
				try {
					KLog::log('Agent check "'.$id.'" failed on '.$context->tool.': '.$e->getMessage(), 'warning');
				}
				catch (Throwable $ignored) {
					// Nothing left to tell anybody with.
				}
			}
		}

		return $findings;
	}

	/**
	 * Runs the checks on a made-up call with a made-up history - the seam the specs use, so that every
	 * check is pinned on its own and stays testable when the store no longer produces the fault.
	 *
	 * @param array $input call (tool, args, result, outcome, reason), history (the same, oldest
	 *                     first), facts (carts, positions, currentCartId, closedNow, callCount,
	 *                     addedToCart, unknownArguments), only (check ids)
	 * @return array[] the findings
	 */
	public static function runIsolated(array $input) {

		$call = (isset($input['call']) && is_array($input['call'])) ? $input['call'] : array();
		$facts = (isset($input['facts']) && is_array($input['facts'])) ? $input['facts'] : array();

		$history = array();
		$step = 0;

		foreach ((isset($input['history']) && is_array($input['history'])) ? $input['history'] : array() as $entry) {

			$step++;
			$outcome = isset($entry['outcome']) ? (string) $entry['outcome'] : 'ok';

			$history[] = array(
				'step'    => $step,
				'tool'    => isset($entry['tool']) ? (string) $entry['tool'] : '',
				'args'    => (isset($entry['args']) && is_array($entry['args'])) ? $entry['args'] : array(),
				'answer'  => (isset($entry['result']) && is_array($entry['result'])) ? ConfigboxAgentJournalHelper::summariseAnswer($entry['result']) : array(),
				'outcome' => $outcome,
				'reason'  => isset($entry['reason']) ? (string) $entry['reason'] : '',
			);
		}

		$context = new ConfigboxAgentCheckContext(
			isset($call['tool']) ? (string) $call['tool'] : '',
			(isset($call['args']) && is_array($call['args'])) ? $call['args'] : array(),
			(isset($call['result']) && is_array($call['result'])) ? $call['result'] : null,
			isset($call['outcome']) ? (string) $call['outcome'] : 'ok',
			isset($call['reason']) ? (string) $call['reason'] : '',
			$step + 1,
			0
		);

		$context->setHistory($history);
		$context->setFacts($facts + array('carts' => array(), 'positions' => array(), 'currentCartId' => 0, 'closedNow' => array(), 'callCount' => $step + 1, 'addedToCart' => false, 'unknownArguments' => array()));

		$findings = self::run($context, (isset($input['only']) && is_array($input['only'])) ? array_map('strval', $input['only']) : null);

		foreach ($findings as &$finding) {
			unset($finding['once']);
		}

		return $findings;
	}

}

/**
 * One call, as a check sees it: the call, what the session did before, and the store's data.
 */
class ConfigboxAgentCheckContext {

	/** @var string */
	public $tool;
	/** @var array */
	public $args;
	/** @var array|null The whole answer; null when the call was refused or failed. */
	public $result;
	/** @var string ok | refused | error */
	public $outcome;
	/** @var string The refusal's or failure's text. */
	public $reason;
	/** @var int The number of this call in its session. */
	public $step;
	/** @var int The customer the agent acts for. */
	public $userId;

	/** @var array[]|null */
	protected $history = null;
	/** @var array|null Made-up facts, in a spec. */
	protected $facts = null;
	/** @var int */
	protected $sessionId = 0;
	/** @var object|null */
	protected $session = null;

	public function __construct($tool, array $args, $result, $outcome, $reason, $step, $userId, $session = null) {
		$this->tool = (string) $tool;
		$this->args = $args;
		$this->result = is_array($result) ? $result : null;
		$this->outcome = (string) $outcome;
		$this->reason = (string) $reason;
		$this->step = (int) $step;
		$this->userId = (int) $userId;
		$this->session = $session;
		$this->sessionId = $session ? (int) $session->id : 0;
	}

	public function setHistory(array $history) {
		$this->history = $history;
	}

	public function setFacts(array $facts) {
		$this->facts = $facts;
	}

	/** @return bool */
	public function isOk() {
		return $this->outcome === 'ok';
	}

	/**
	 * The calls of the session before this one, oldest first.
	 *
	 * @return array[] Each: step, tool, args, answer (the compact summary), outcome, reason
	 */
	public function getHistory() {

		if ($this->history !== null) {
			return $this->history;
		}

		$this->history = array();

		if (!$this->sessionId) {
			return $this->history;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT e.`tool_name`, e.`outcome`, e.`detail`, e.`payload`, t.`ordering`
			FROM `#__configbox_chat_events` AS e
			INNER JOIN `#__configbox_chat_turns` AS t ON t.`id` = e.`turn_id`
			WHERE e.`conversation_id` = ? AND e.`event_type` = 'agent_call'
			ORDER BY e.`id` DESC
			LIMIT 200", array($this->sessionId));

		foreach (array_reverse((array) $db->loadObjectList()) as $row) {

			$payload = json_decode((string) $row->payload, true);

			// This call is a turn already when the checks run; it is not its own past.
			if ((isset($payload['step']) ? (int) $payload['step'] : (int) $row->ordering) >= $this->step) {
				continue;
			}

			$this->history[] = array(
				'step'    => isset($payload['step']) ? (int) $payload['step'] : (int) $row->ordering,
				'tool'    => (string) $row->tool_name,
				'args'    => (isset($payload['args']) && is_array($payload['args'])) ? $payload['args'] : array(),
				'answer'  => (isset($payload['answer']) && is_array($payload['answer'])) ? $payload['answer'] : array(),
				'outcome' => (string) $row->outcome,
				'reason'  => ($row->detail !== null) ? (string) $row->detail : '',
			);
		}

		return $this->history;
	}

	/**
	 * The latest earlier call that passes $test, or null.
	 *
	 * @param callable $test function(array $entry): bool
	 * @return array|null
	 */
	public function findLast($test) {

		$history = $this->getHistory();

		for ($i = count($history) - 1; $i >= 0; $i--) {
			if (call_user_func($test, $history[$i])) {
				return $history[$i];
			}
		}

		return null;
	}

	/**
	 * @param int $positionId
	 * @return int The cart a cart position is in; 0 when there is no such position.
	 */
	public function getCartIdOfPosition($positionId) {

		if ($this->facts !== null) {
			return isset($this->facts['positions'][(int) $positionId]) ? (int) $this->facts['positions'][(int) $positionId] : 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `cart_id` FROM `#__configbox_cart_positions` WHERE `id` = ?", array((int) $positionId));

		return (int) $db->loadResult();
	}

	/**
	 * @param int $cartId
	 * @return array|null What the cart became: type (quote | order), id, number - null for an open cart
	 */
	public function getCartClosure($cartId) {

		if ($this->facts !== null) {
			return (isset($this->facts['carts'][(int) $cartId]) && is_array($this->facts['carts'][(int) $cartId])) ? $this->facts['carts'][(int) $cartId] : null;
		}

		return Commerce2FreezeService::getCartClosure((int) $cartId);
	}

	/**
	 * @param int $cartId
	 * @return bool Whether this very call turned the cart into a document.
	 */
	public function wasClosedByThisCall($cartId) {

		$closedNow = ($this->facts !== null) ? (array) $this->facts['closedNow'] : Commerce2FreezeService::getCartsClosedNow();

		return in_array((int) $cartId, array_map('intval', $closedNow), true);
	}

	/**
	 * @return int The customer's current cart - the one cbx_shop_get_cart shows.
	 */
	public function getCurrentCartId() {

		if ($this->facts !== null) {
			return (int) $this->facts['currentCartId'];
		}

		if (!$this->userId) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_carts` WHERE `user_id` = ? AND COALESCE(`cbx_closed_doc_type`, '') <> 'saved' ORDER BY `id` DESC LIMIT 1", array($this->userId));

		return (int) $db->loadResult();
	}

	/** @return int How many calls the session has made, this one included. */
	public function getCallCount() {

		if ($this->facts !== null) {
			return (int) $this->facts['callCount'];
		}

		return $this->session ? (int) $this->session->turn_count + 1 : $this->step;
	}

	/** @return bool Whether the session has put something into the cart. */
	public function hasReachedCart() {

		if ($this->facts !== null) {
			return !empty($this->facts['addedToCart']);
		}

		return ($this->session && $this->session->added_to_cart == '1');
	}

	/** @return string[] The arguments of this call the tool does not know. */
	public function getUnknownArguments() {

		if ($this->facts !== null) {
			return array_map('strval', (array) $this->facts['unknownArguments']);
		}

		$unknown = ConfigboxStorefrontMcpHelper::getUnknownArguments($this->tool, $this->args);

		return $unknown ? $unknown['ignored'] : array();
	}

}

/**
 * One check. A subclass lives in helpers/agentchecks/<Name>.php as ConfigboxAgentCheck<Name>.
 */
abstract class ConfigboxAgentCheck {

	/** The tools that change a cart or one of its lines. */
	const WRITE_TOOLS = array(
		'cbx_shop_set_selection', 'cbx_shop_apply_selections', 'cbx_shop_add_to_cart', 'cbx_shop_edit_cart_line',
		'cbx_shop_copy_cart_line', 'cbx_shop_remove_cart_line', 'cbx_shop_set_cart_quantity', 'cbx_shop_request_quote',
		'cbx_shop_place_order',
	);

	/** @return string state | contract | flow */
	abstract public function getKind();

	/** @return string high | medium | low */
	abstract public function getSeverity();

	/** @return string What it looks for, in a few words - for the docs. */
	abstract public function getTitle();

	/**
	 * @param ConfigboxAgentCheckContext $call
	 * @return array[] Findings, each: description (one plain sentence or two), and optionally step
	 *                 (the earlier step involved), key (what makes it the same finding), once (note it
	 *                 once per session), severity (when it differs from the check's)
	 */
	abstract public function check(ConfigboxAgentCheckContext $call);

	/** @return string The class name without its prefix, lower-cased with dashes: ClosedCartWrite -> closed-cart-write */
	public function getId() {
		return strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', substr(get_class($this), strlen('ConfigboxAgentCheck'))));
	}

	/**
	 * @param string $tool
	 * @return string cbx_shop_add_to_cart -> add_to_cart
	 */
	protected static function shortName($tool) {
		return (strpos((string) $tool, 'cbx_shop_') === 0) ? substr((string) $tool, 9) : (string) $tool;
	}

	/**
	 * Every money object (net and gross) in an answer, with where it is.
	 *
	 * @param mixed  $value
	 * @param string $path
	 * @param int    $depth
	 * @return array[] path => array(net, gross, tax)
	 */
	protected static function findMoney($value, $path = '', $depth = 0) {

		$found = array();

		if (!is_array($value) || $depth > 6) {
			return $found;
		}

		if (isset($value['net'], $value['gross']) && is_numeric($value['net']) && is_numeric($value['gross'])) {
			$found[$path] = array('net' => (float) $value['net'], 'gross' => (float) $value['gross'], 'tax' => (isset($value['tax']) && is_numeric($value['tax'])) ? (float) $value['tax'] : null);
			return $found;
		}

		foreach ($value as $key => $item) {
			if (is_array($item)) {
				$found += self::findMoney($item, ($path === '') ? (string) $key : $path.'.'.$key, $depth + 1);
			}
		}

		return $found;
	}

}
