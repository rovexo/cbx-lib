<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The open browser tabs of an administrator whose Claude app is connected (ConfigboxAssistantApp).
 *
 * The app and the browser do not know each other; both know this server. Each tab with the assistant's panel in it - in
 * the back office or in the builder on the storefront - reports every few seconds what it shows and which step it has
 * carried out last (controllers/adminassistantapp.php, task report), and gets the steps it has not seen. A tool that
 * moves the screen writes its step and waits here until the tab says it is done, so the app is told what the
 * administrator really sees.
 *
 * ONE TAB FOLLOWS: the one the administrator used last. The others show the steps and stay where they are.
 */
class ConfigboxAssistantTabs {

	const SURFACE_BACKOFFICE = 'backoffice';
	const SURFACE_BUILDER = 'builder';

	/** A tab counts as open this long after its last report. Browsers slow the timers of hidden tabs to one a minute. */
	const OPEN_SECONDS = 90;

	/** ... and this long after it said that it closes or loads another page */
	const LEAVE_SECONDS = 10;

	/** How long a tool waits for the tab, for one that goes from the back office to the shop or back, and how often it looks */
	const WAIT_SECONDS = 6;
	const WAIT_SECONDS_PAGE = 15;
	const LOOK_EVERY_MS = 150;

	/** A step older than this is shown in the list but not carried out any more: the tab was asleep */
	const LIVE_SECONDS = 120;

	/**
	 * Keeps what a tab reports.
	 *
	 * @param int    $userId
	 * @param string $tabKey   32 hex characters the tab made for itself
	 * @param string $surface  SURFACE_*
	 * @param array  $report   isUsed (bool: the administrator is or was just in this tab), lastEventId,
	 *                         screen (array|null: null when it has not changed), place (array)
	 * @return bool Whether this is the tab that follows
	 */
	public static function keepReport($userId, $tabKey, $surface, array $report) {

		if ((int) $userId <= 0 || !preg_match('/^[a-f0-9]{32}$/', (string) $tabKey)) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$now = self::now();
		$screen = is_array($report['screen']) ? json_encode($report['screen'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

		$db->setPreparedQuery("DELETE FROM `#__cbx_assistant_tab` WHERE `seen_at` < ?", array(self::now(-86400)));
		$db->query();

		$db->setPreparedQuery("
			INSERT INTO `#__cbx_assistant_tab` (`user_id`, `tab_key`, `surface`, `screen`, `place`, `last_event_id`, `focused_at`, `seen_at`)
			VALUES (:user, :tab, :surface, :screen, :place, :event, :now, :seen)
			ON DUPLICATE KEY UPDATE
				`surface` = VALUES(`surface`),
				`screen` = COALESCE(VALUES(`screen`), `screen`),
				`place` = VALUES(`place`),
				`last_event_id` = VALUES(`last_event_id`),
				`seen_at` = VALUES(`seen_at`)".($report['isUsed'] ? ", `focused_at` = VALUES(`focused_at`)" : ''), array(
			'user'    => (int) $userId,
			'tab'     => (string) $tabKey,
			'surface' => ($surface === self::SURFACE_BUILDER) ? self::SURFACE_BUILDER : self::SURFACE_BACKOFFICE,
			'screen'  => $screen,
			'place'   => json_encode((array) $report['place']),
			'event'   => (int) $report['lastEventId'],
			// A tab opened in the background does not take over
			'now'     => $report['isUsed'] ? $now : self::now(-86400),
			'seen'    => $now,
		));
		$db->query();

		$following = self::getFollowing($userId);

		return $following !== null && $following->tab_key === (string) $tabKey;
	}

	/**
	 * A tab closes or loads another page. It counts as open a moment longer, because the next page reports again.
	 *
	 * @param int    $userId
	 * @param string $tabKey
	 */
	public static function leave($userId, $tabKey) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_assistant_tab` SET `seen_at` = ? WHERE `user_id` = ? AND `tab_key` = ?",
			array(self::now(self::LEAVE_SECONDS - self::OPEN_SECONDS), (int) $userId, (string) $tabKey));
		$db->query();
	}

	/**
	 * @param int $userId
	 * @return object|null The open tab the administrator used last: tab_key, surface, screen (array), place (array),
	 *                     last_event_id, seen_at
	 */
	public static function getFollowing($userId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT * FROM `#__cbx_assistant_tab`
			WHERE `user_id` = ? AND `seen_at` >= ?
			ORDER BY `focused_at` DESC, `id` DESC
			LIMIT 1", array((int) $userId, self::now(-self::OPEN_SECONDS)));
		$tab = $db->loadObject();

		if (!$tab) {
			return null;
		}

		$tab->screen = (array) json_decode((string) $tab->screen, true);
		$tab->place = (array) json_decode((string) $tab->place, true);

		return $tab;
	}

	/**
	 * Waits until the following tab has carried out a step.
	 *
	 * @param int $userId
	 * @param int $eventId
	 * @param int $seconds
	 * @return object|null The tab as it is now; null when it has not answered in time
	 */
	public static function waitFor($userId, $eventId, $seconds = self::WAIT_SECONDS) {

		$until = microtime(true) + $seconds;

		do {
			$tab = self::getFollowing($userId);

			if ($tab === null) {
				return null;
			}

			if ((int) $tab->last_event_id >= (int) $eventId) {
				return $tab;
			}

			usleep(self::LOOK_EVERY_MS * 1000);
		}
		while (microtime(true) < $until);

		return null;
	}

	/**
	 * @param int $offset Seconds
	 * @return string UTC with milliseconds
	 */
	protected static function now($offset = 0) {
		$time = microtime(true) + $offset;
		return gmdate('Y-m-d H:i:s', (int) $time).sprintf('.%03d', (int) (($time - floor($time)) * 1000));
	}

}
