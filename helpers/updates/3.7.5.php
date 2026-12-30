<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * The chat journal's per-turn JSON blobs become rows: #__configbox_chat_events.
 *
 * The turn tables kept `rounds`, `actions`, `wishes` and `unfulfilled` as JSON, which made the DB
 * a place the data was STORED but not a place it could be QUERIED - "every refused selection",
 * "which tool errors most", "all unfulfilled requests by category" all needed a client-side JSON
 * walk. One flat event table answers those in SQL, and it is what an analysis agent reads through
 * the MCP server.
 *
 * Everything the flat diagnostic log printed now lives here, including the dropped confirmation
 * flags that used to exist ONLY in that file.
 *
 * The existing JSON is backfilled into events before the columns go, so no history is lost.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_events') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_events` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`turn_id` INT UNSIGNED NOT NULL,
		`conversation_id` INT UNSIGNED NOT NULL,
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		`round` INT UNSIGNED NOT NULL DEFAULT 0,
		`event_type` VARCHAR(32) NOT NULL,
		`tool_name` VARCHAR(64) NULL DEFAULT NULL,
		`question_id` INT UNSIGNED NULL DEFAULT NULL,
		`selection` VARCHAR(255) NULL DEFAULT NULL,
		`previous_selection` VARCHAR(255) NULL DEFAULT NULL,
		`accepted` VARCHAR(1) NULL DEFAULT NULL,
		`outcome` VARCHAR(255) NULL DEFAULT NULL,
		`category` VARCHAR(64) NULL DEFAULT NULL,
		`detail` MEDIUMTEXT NULL,
		`payload` MEDIUMTEXT NULL,
		PRIMARY KEY (`id`),
		KEY `turn_id` (`turn_id`),
		KEY `conversation_id` (`conversation_id`),
		KEY `event_type` (`event_type`),
		KEY `tool_name` (`tool_name`),
		KEY `question_id` (`question_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_chat_events', 'turn_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_chat_events`
		ADD FOREIGN KEY (`turn_id`) REFERENCES `#__configbox_chat_turns` (`id`) ON DELETE CASCADE");
	$db->query();
}

// --- Backfill, only while the old columns are still there and nothing has been written yet -----

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_turns', 'rounds')) {

	$db->setQuery("SELECT COUNT(*) FROM `#__configbox_chat_events`");

	if ((int) $db->loadResult() === 0) {

		$db->setQuery("SELECT `id`, `conversation_id`, `rounds`, `actions`, `wishes`, `unfulfilled` FROM `#__configbox_chat_turns` ORDER BY `id`");
		$turns = $db->loadObjectList();

		foreach ((array) $turns as $turn) {

			$ordering = 0;

			$rounds = json_decode((string) $turn->rounds, true);

			foreach ((is_array($rounds) ? $rounds : array()) as $roundIndex => $round) {

				if (!empty($round['reasoning'])) {
					$row = new stdClass();
					$row->turn_id = (int) $turn->id;
					$row->conversation_id = (int) $turn->conversation_id;
					$row->ordering = $ordering++;
					$row->round = (int) $roundIndex + 1;
					$row->event_type = 'reasoning';
					$row->detail = (string) $round['reasoning'];
					$db->insertObject('#__configbox_chat_events', $row, 'id');
				}

				foreach ((isset($round['tools']) && is_array($round['tools']) ? $round['tools'] : array()) as $tool) {
					$row = new stdClass();
					$row->turn_id = (int) $turn->id;
					$row->conversation_id = (int) $turn->conversation_id;
					$row->ordering = $ordering++;
					$row->round = (int) $roundIndex + 1;
					$row->event_type = 'tool_call';
					$row->tool_name = isset($tool['name']) ? (string) $tool['name'] : '';
					$row->outcome = isset($tool['outcome']) ? substr((string) $tool['outcome'], 0, 255) : null;
					$row->payload = isset($tool['input']) ? json_encode($tool['input'], JSON_UNESCAPED_UNICODE) : null;
					$row->question_id = (isset($tool['input']['question_id'])) ? (int) $tool['input']['question_id'] : null;
					$db->insertObject('#__configbox_chat_events', $row, 'id');
				}

			}

			$actions = json_decode((string) $turn->actions, true);

			foreach ((is_array($actions) ? $actions : array()) as $action) {
				$row = new stdClass();
				$row->turn_id = (int) $turn->id;
				$row->conversation_id = (int) $turn->conversation_id;
				$row->ordering = $ordering++;
				$row->event_type = (isset($action['action']) && $action['action'] === 'add_to_cart') ? 'cart' : (string) $action['action'];
				$row->question_id = isset($action['questionId']) ? (int) $action['questionId'] : null;
				$row->selection = isset($action['selection']) ? substr((string) $action['selection'], 0, 255) : null;
				$row->previous_selection = (isset($action['previous']) && $action['previous'] !== null) ? substr((string) $action['previous'], 0, 255) : null;
				$row->accepted = !empty($action['accepted']) ? '1' : '0';
				$row->outcome = isset($action['outcome']) ? substr((string) $action['outcome'], 0, 255) : null;
				$db->insertObject('#__configbox_chat_events', $row, 'id');
			}

			$wishes = json_decode((string) $turn->wishes, true);

			foreach ((is_array($wishes) ? $wishes : array()) as $wish) {
				$row = new stdClass();
				$row->turn_id = (int) $turn->id;
				$row->conversation_id = (int) $turn->conversation_id;
				$row->ordering = $ordering++;
				$row->event_type = 'wish';
				$row->detail = (string) $wish;
				$db->insertObject('#__configbox_chat_events', $row, 'id');
			}

			$unfulfilled = json_decode((string) $turn->unfulfilled, true);

			foreach ((is_array($unfulfilled) ? $unfulfilled : array()) as $item) {
				$row = new stdClass();
				$row->turn_id = (int) $turn->id;
				$row->conversation_id = (int) $turn->conversation_id;
				$row->ordering = $ordering++;
				$row->event_type = 'unfulfilled';
				$row->category = isset($item['category']) ? substr((string) $item['category'], 0, 64) : null;
				$row->detail = isset($item['request']) ? (string) $item['request'] : '';
				$row->outcome = isset($item['reason']) ? substr((string) $item['reason'], 0, 255) : null;
				$db->insertObject('#__configbox_chat_events', $row, 'id');
			}

		}

	}

}

// --- The JSON columns go; events are the record now ---------------------------------------------

foreach (array('rounds', 'actions', 'wishes', 'unfulfilled') as $column) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_turns', $column)) {
		$db->setQuery("ALTER TABLE `#__configbox_chat_turns` DROP COLUMN `".$column."`");
		$db->query();
	}
}
