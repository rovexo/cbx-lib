<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Assistant\Recommendations\NewRecommendations;
use Rovexo\CbxCore\Assistant\Recommendations\RecipientConversion;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationActor;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationApiWrites;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationAssignments;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationDeadlines;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationDismissals;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationHistory;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationLabels;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationLinks;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationList;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationMails;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationNotes;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPanel;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPeople;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPermissions;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationReminders;
use Rovexo\CbxCore\Assistant\Recommendations\Recommendations;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationSettingFields;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationStatusChanges;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationTimes;
use Rovexo\CbxCore\Assistant\Recommendations\SeeAllPermission;
use Rovexo\CbxCore\Assistant\Recommendations\VendorReview;
use Rovexo\CbxCore\Assistant\Recommendations\VendorSubmissions;
use Rovexo\CbxCore\Cbx;

/**
 * ConfigboxRecommendationWorkflow - the name from before the namespaces: who works on the recommendations from
 * the conversations with the AI assistant, and how (3.8.290). Every method forwards to a service; new code asks
 * for that.
 *
 *   Martin: "Make them similar to picking approvers [...] a setting where you can pick that all goes to
 *   a supervisor [...] he can dismiss any or assign them to the right person [...] and set a deadline.
 *   Each recommendation shall have a status (open, in progress, ready for review and completed) and
 *   notes from the person working on it."
 *
 * THE PEOPLE - user accounts, picked like the approvers (Settings › AI assistant, kept in the Commerce
 * settings store):
 *   recipients       per audience (catalog, product-owner, developers, team) a list of accounts. The
 *                    software vendor is no audience of people: it is the Insights Hub relay.
 *   supervisor       one account; with "Route all recommendations through a supervisor" switched on,
 *                    new recommendations go to them only, and they hand them out. One, not several:
 *                    the supervisor is the single person who triages, so two of them would assign the
 *                    same item twice and each wait for the other. Whoever holds the permission "See all
 *                    recommendations" (and a Super User) can step in for them - that is the stand-in.
 *   vendor reviewer  who reads what goes to the software vendor before it is sent, while the automatic
 *                    relay is off. Defaults to the supervisor.
 *
 * TWO MODES:
 *   supervised  New items go to the supervisor only (the dashboard panel and a daily e-mail of new
 *               ones). They dismiss or assign, with a deadline. The assignee works it (in progress,
 *               ready for review, notes); the supervisor completes it or sends it back.
 *   direct      Each item goes to its audience's recipients. They take it (assign to themselves or to
 *               anybody), dismiss it, set the status, add notes and complete it.
 *
 * THE STATUSES: open, in_progress, ready_for_review, completed, dismissed (with a reason). Every change
 * is in the history (#__cbx_chat_recommendation_history). The analysis (ConfigboxChatReconcilerHelper)
 * reopens a completed one when visitors hit it again (`reopened_at`).
 *
 * EVERY WRITER GOES THROUGH HERE - the back office, the entity API (ConfigboxModelChatRecommendations::
 * store() hands its changes to afterApiStore()), the reconciler. So the history, the e-mails and the
 * webhook (recommendation.status_changed) are the same whichever way a change came.
 *
 * Rovexo\CbxCore\Assistant\Recommendations:
 *   Recommendations               the records, and one with all it carries
 *   RecommendationPeople          recipients, supervisor, vendor reviewer (the settings)
 *   RecommendationSettingFields   the supervisor fields of the settings form
 *   RecommendationActor           who acts in this request, and the name of an account
 *   StaffAccounts                 the accounts of the people who work in the back office
 *   SeeAllPermission              the host's permission "See all recommendations": decided or not
 *   RecommendationPermissions     who may see and do what
 *   RecommendationList            the list as an account sees it, filtered
 *   RecommendationPanel           the counts and the items of the dashboard's panel
 *   RecommendationTimes           now, and which day it is for a deadline
 *   RecommendationDeadlines       whether a deadline has passed, what is wrong with one
 *   RecommendationLabels          the words for a status and for an audience
 *   RecommendationChangeChecks    what every change is checked with (the event onConfigboxCheckRecommendationChange)
 *   RecommendationStatusChanges   setting the status, and who is told
 *   RecommendationAssignments     handing one to an account, the deadline
 *   RecommendationNotes           the notes of the people who work on one
 *   NewRecommendations            one a person writes
 *   RecommendationHistory         the history rows
 *   RecommendationApiWrites       what a write through the entity API is followed up with
 *   RecommendationWebhooks        recommendation.created, .assigned and .status_changed
 *   RecommendationLinks           the back office's addresses, for a mail
 *   RecommendationMails           the e-mails, and what went to the mailer
 *   RecommendationReminders       the daily reminders
 *   VendorReview                  where one for the software vendor stands
 *   VendorRelay                   the way to the software vendor (the automatic relay, sending by hand)
 *   VendorSubmissions             editing, sending and keeping back what goes to the software vendor
 *   RecommendationDismissals      dismissing or keeping back several at once
 *   RecipientConversion           the move from e-mail contacts to accounts (3.8.290)
 *
 * $dispatched: the services keep what went to the mailer in RecommendationMails. Every method here that can
 * send adds what its call sent to $dispatched, so the test automation of every platform reads and empties it as
 * before; keepDispatched() does the same for a caller that used the services directly.
 *
 * @see docs/technical/com_configbox_recommendation_workflow.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxRecommendationWorkflow {

	/** Says that this class forwards to services (compat/map.php) */
	const CBX_FACADE = true;

	const STATUS_OPEN = Recommendations::STATUS_OPEN;
	const STATUS_IN_PROGRESS = Recommendations::STATUS_IN_PROGRESS;
	const STATUS_REVIEW = Recommendations::STATUS_REVIEW;
	const STATUS_COMPLETED = Recommendations::STATUS_COMPLETED;
	const STATUS_DISMISSED = Recommendations::STATUS_DISMISSED;

	/** The statuses that still want somebody to act */
	const ACTIVE_STATUSES = Recommendations::ACTIVE_STATUSES;

	const STATUSES = Recommendations::STATUSES;

	/** The audiences people work on. The software vendor's are sent, not worked. */
	const AUDIENCES = RecommendationPeople::AUDIENCES;

	const AUDIENCE_VENDOR = RecommendationPeople::AUDIENCE_VENDOR;

	/** The component permission (configbox.recommendations): see and work on every recommendation */
	const CAPABILITY = SeeAllPermission::CAPABILITY;

	const SETTING_RECIPIENTS = RecommendationPeople::SETTING_RECIPIENTS;
	const SETTING_SUPERVISED = RecommendationPeople::SETTING_SUPERVISED;
	const SETTING_SUPERVISOR = RecommendationPeople::SETTING_SUPERVISOR;
	const SETTING_VENDOR_REVIEWER = RecommendationPeople::SETTING_VENDOR_REVIEWER;

	/** System variable: what the move to accounts converted and dropped, until shown */
	const NOTICE_VAR = RecipientConversion::NOTICE_VAR;

	/** System variable: when the daily e-mail of new recommendations last went out (UTC) */
	const DIGEST_VAR = RecommendationReminders::DIGEST_VAR;

	/** The vendor review */
	const VENDOR_PENDING = VendorReview::PENDING;
	const VENDOR_SENT = VendorReview::SENT;
	const VENDOR_DISMISSED = VendorReview::DISMISSED;

	/** @var array[] The e-mails this request sent: to, subject, body, kind, sent */
	public static $dispatched = array();

	/**
	 * Adds what the services sent to the mailer since the last call to $dispatched. Every method here that can
	 * send does it; call it after using the services directly, before reading $dispatched.
	 *
	 * @see RecommendationMails::takeNew()
	 */
	public static function keepDispatched() {
		foreach (Cbx::get(RecommendationMails::class)->takeNew() as $entry) {
			self::$dispatched[] = $entry;
		}
	}

	// ================================================================================================
	// Settings
	// ================================================================================================

	/**
	 * @return array[] audience => {users: int[]}
	 * @see RecommendationPeople::getRecipients()
	 */
	public static function getRecipientConfig() {
		return Cbx::get(RecommendationPeople::class)->getRecipients();
	}

	/**
	 * @param mixed $entry {users: [...]} or a plain list of ids
	 * @return array{users: int[]}
	 * @see RecommendationPeople::cleanEntry()
	 */
	public static function cleanEntry($entry) {
		return Cbx::get(RecommendationPeople::class)->cleanEntry($entry);
	}

	/**
	 * @param array $config audience => {users}
	 * @see RecommendationPeople::setRecipients()
	 */
	public static function setRecipientConfig(array $config) {
		Cbx::get(RecommendationPeople::class)->setRecipients($config);
	}

	/**
	 * @param string $audience
	 * @return int[]
	 * @see RecommendationPeople::getRecipientIds()
	 */
	public static function getRecipientIds($audience) {
		return Cbx::get(RecommendationPeople::class)->getRecipientIds(is_scalar($audience) ? (string) $audience : '');
	}

	/**
	 * @param int $userId
	 * @return string[] The audiences the account is a recipient of
	 * @see RecommendationPeople::getAudiencesOf()
	 */
	public static function getAudiencesOf($userId) {
		return Cbx::get(RecommendationPeople::class)->getAudiencesOf((int) $userId);
	}

	/**
	 * @return int The supervisor's account, 0 for none
	 * @see RecommendationPeople::getSupervisorId()
	 */
	public static function getSupervisorId() {
		return Cbx::get(RecommendationPeople::class)->getSupervisorId();
	}

	/**
	 * @return bool Whether everything goes through the supervisor (the switch is on and somebody is named)
	 * @see RecommendationPeople::isSupervised()
	 */
	public static function isSupervised() {
		return Cbx::get(RecommendationPeople::class)->isSupervised();
	}

	/**
	 * @return int Who reviews what goes to the software vendor: the one named, else the supervisor
	 * @see RecommendationPeople::getVendorReviewerId()
	 */
	public static function getVendorReviewerId() {
		return Cbx::get(RecommendationPeople::class)->getVendorReviewerId();
	}

	/**
	 * The settings form's loadValue for the supervisor fields (Settings › AI assistant).
	 *
	 * @param KenedoProperty $property
	 * @param object|null $record
	 * @return string
	 * @see RecommendationSettingFields::load()
	 */
	public static function loadSetting($property, $record = null) {
		return Cbx::get(RecommendationSettingFields::class)->load((string) $property->propertyName);
	}

	/**
	 * The settings form's storeValue for the supervisor fields.
	 *
	 * @param mixed $value
	 * @param KenedoProperty $property
	 * @param object|null $data
	 * @return bool
	 * @see RecommendationSettingFields::store()
	 */
	public static function storeSetting($value, $property, $data = null) {
		return Cbx::get(RecommendationSettingFields::class)->store((is_scalar($value) || $value === null) ? $value : '', (string) $property->propertyName);
	}

	/**
	 * @see RecommendationPeople::forget()
	 */
	public static function flushCache() {
		Cbx::get(RecommendationPeople::class)->forget();
	}

	/**
	 * Acts as another account than the signed-in one (tests, the CLI). null goes back.
	 *
	 * @param int|null $userId
	 * @see RecommendationActor::actAs()
	 */
	public static function actAs($userId) {
		Cbx::get(RecommendationActor::class)->actAs(($userId === null) ? null : (int) $userId);
	}

	/**
	 * The entity API's store() says a token without a person is writing.
	 *
	 * @param bool $on
	 * @see RecommendationActor::setViaApiToken()
	 */
	public static function setViaApiToken($on) {
		Cbx::get(RecommendationActor::class)->setViaApiToken((bool) $on);
	}

	/**
	 * @return int
	 * @see RecommendationActor::getUserId()
	 */
	public static function getCurrentUserId() {
		return Cbx::get(RecommendationActor::class)->getUserId();
	}

	/**
	 * @param int $userId
	 * @return string
	 * @see RecommendationActor::getNameOf()
	 */
	public static function getUserName($userId) {

		// Nobody is what PHP takes as nothing; what is something and no number is asked about as the account 0
		if (!$userId) {
			return Cbx::get(RecommendationActor::class)->getNameOf(0);
		}

		return Cbx::get(RecommendationActor::class)->getAccountName((int) $userId);
	}

	// ================================================================================================
	// Who may do what
	// ================================================================================================

	/**
	 * Sees and works on every recommendation: the command line, a Super User, and whoever holds the
	 * permission "See all recommendations". A regional sales manager never by the permission - only
	 * by being named (supervisor, recipient, assignee).
	 *
	 * @param int|null $userId
	 * @return bool
	 * @see RecommendationPermissions::isAdmin()
	 */
	public static function isAdmin($userId = null) {
		return Cbx::get(RecommendationPermissions::class)->isAdmin(($userId === null) ? null : (int) $userId);
	}

	/**
	 * Whether anybody ever granted or denied "See all recommendations".
	 *
	 * @return bool
	 * @see SeeAllPermission::isDecided()
	 */
	public static function isPermissionDecided() {
		return Cbx::get(SeeAllPermission::class)->isDecided();
	}

	/**
	 * @param int|null $userId
	 * @return bool Whether the account is the supervisor while supervision is on
	 * @see RecommendationPermissions::isSupervisor()
	 */
	public static function isSupervisor($userId = null) {
		return Cbx::get(RecommendationPermissions::class)->isSupervisor(($userId === null) ? null : (int) $userId);
	}

	/**
	 * @param int|null $userId
	 * @return bool Whether the account reviews what goes to the software vendor
	 * @see RecommendationPermissions::isVendorReviewer()
	 */
	public static function isVendorReviewer($userId = null) {
		return Cbx::get(RecommendationPermissions::class)->isVendorReviewer(($userId === null) ? null : (int) $userId);
	}

	/**
	 * The list opens for whoever has something on it.
	 *
	 * @param int|null $userId
	 * @return bool
	 * @see RecommendationPermissions::maySeeList()
	 */
	public static function maySeeList($userId = null) {
		return Cbx::get(RecommendationPermissions::class)->maySeeList(($userId === null) ? null : (int) $userId);
	}

	/**
	 * The SQL condition (on table alias r) for the recommendations an account sees.
	 *
	 * @param int|null $userId
	 * @return array{0: string, 1: array} condition, parameters
	 * @see RecommendationPermissions::getVisibilityCondition()
	 */
	public static function getVisibilityCondition($userId = null) {
		return Cbx::get(RecommendationPermissions::class)->getVisibilityCondition(($userId === null) ? null : (int) $userId);
	}

	/**
	 * @param object $rec
	 * @param int|null $userId
	 * @return bool
	 * @see RecommendationPermissions::maySee()
	 */
	public static function maySee($rec, $userId = null) {
		return Cbx::get(RecommendationPermissions::class)->maySee($rec, ($userId === null) ? null : (int) $userId);
	}

	/**
	 * Assigns, sets the deadline, dismisses, completes, reopens: the supervisor (or in direct mode the
	 * audience's recipients and the assignee), and admins.
	 *
	 * @param object $rec
	 * @param int|null $userId
	 * @return bool
	 * @see RecommendationPermissions::mayManage()
	 */
	public static function mayManage($rec, $userId = null) {
		return Cbx::get(RecommendationPermissions::class)->mayManage($rec, ($userId === null) ? null : (int) $userId);
	}

	/**
	 * Works on it: in progress, ready for review, notes. Who manages it, and the assignee.
	 *
	 * @param object $rec
	 * @param int|null $userId
	 * @return bool
	 * @see RecommendationPermissions::mayWork()
	 */
	public static function mayWork($rec, $userId = null) {
		return Cbx::get(RecommendationPermissions::class)->mayWork($rec, ($userId === null) ? null : (int) $userId);
	}

	/**
	 * Creates recommendations of their own: admins, the supervisor, and in direct mode the recipients.
	 *
	 * @param int|null $userId
	 * @return bool
	 * @see RecommendationPermissions::mayCreate()
	 */
	public static function mayCreate($userId = null) {
		return Cbx::get(RecommendationPermissions::class)->mayCreate(($userId === null) ? null : (int) $userId);
	}

	/**
	 * The statuses an account may set on a recommendation now, in the order of the workflow.
	 *
	 * @param object $rec
	 * @param int|null $userId
	 * @return string[]
	 * @see RecommendationPermissions::getAllowedStatuses()
	 */
	public static function getAllowedStatuses($rec, $userId = null) {
		return Cbx::get(RecommendationPermissions::class)->getAllowedStatuses($rec, ($userId === null) ? null : (int) $userId);
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/**
	 * @param int $id
	 * @return stdClass|null
	 * @see Recommendations::get()
	 */
	public static function getRecommendation($id) {
		return Cbx::get(Recommendations::class)->get((int) $id);
	}

	/**
	 * A recommendation with all it carries: evidence, notes, history, the relay's record.
	 *
	 * @param int $id
	 * @return object|null
	 * @see Recommendations::getDetail()
	 */
	public static function getDetail($id) {
		return Cbx::get(Recommendations::class)->getDetail((int) $id);
	}

	/**
	 * The list as an account sees it, filtered.
	 *
	 * @param array $filters status (a status, 'active' or 'all'), audience, assignee (user id, 'me',
	 *                       'none'), overdue (bool), source ('ai', 'person'), review (bool: ready for
	 *                       review), vendor ('pending', 'sent', 'dismissed', 'all' for all of the
	 *                       software vendor's, 'none' for all but those)
	 * @param int|null $userId
	 * @return object[] each with `evidenceCount`, `noteCount`, `quote` (the first visitor quote)
	 * @see RecommendationList::get()
	 */
	public static function getList(array $filters = array(), $userId = null) {
		return Cbx::get(RecommendationList::class)->get($filters, ($userId === null) ? null : (int) $userId);
	}

	/**
	 * The counts the dashboard panel and the list's head show, for one account.
	 *
	 * @param int|null $userId
	 * @return array{mine: int[], overdueMine: int, review: int, newForSupervisor: int, overdueAll: int, vendorPending: int, audience: int, total: int}
	 *              mine: status => count of the items assigned to the account
	 * @see RecommendationPanel::getSummary()
	 */
	public static function getSummary($userId = null) {
		return Cbx::get(RecommendationPanel::class)->getSummary(($userId === null) ? null : (int) $userId);
	}

	/**
	 * The items the panel lists for an account: theirs that need them, newest deadline first.
	 *
	 * @param int|null $userId
	 * @param int $limit
	 * @return object[]
	 * @see RecommendationPanel::getItems()
	 */
	public static function getPanelItems($userId = null, $limit = 6) {
		return Cbx::get(RecommendationPanel::class)->getItems(($userId === null) ? null : (int) $userId, (int) $limit);
	}

	/**
	 * @param object $rec
	 * @return bool Whether its deadline has passed while it still wants work
	 * @see RecommendationDeadlines::isOverdue()
	 */
	public static function isOverdue($rec) {
		return Cbx::get(RecommendationDeadlines::class)->isOverdue($rec);
	}

	/**
	 * @return string Today in the store's zone, Y-m-d
	 * @see RecommendationTimes::today()
	 */
	public static function today() {
		return Cbx::get(RecommendationTimes::class)->today();
	}

	/**
	 * @param object $rec
	 * @return bool Whether a vendor recommendation waits for somebody to read it before it is sent
	 * @see VendorReview::isAwaited()
	 */
	public static function awaitsVendorReview($rec) {
		return Cbx::get(VendorReview::class)->isAwaited($rec);
	}

	/**
	 * Where a recommendation for the software vendor stands.
	 *
	 * @param object $rec
	 * @return string VENDOR_PENDING, VENDOR_SENT, VENDOR_DISMISSED or '' for one that is no vendor's or was
	 *                settled without them
	 * @see VendorReview::getState()
	 */
	public static function getVendorState($rec) {
		return Cbx::get(VendorReview::class)->getState($rec);
	}

	/**
	 * Marks the vendor recommendations that wait for review: new ones, while the automatic relay is
	 * off. Called after each analysis sweep and when the list opens; cheap.
	 *
	 * @see VendorReview::markDue()
	 */
	public static function markVendorReviewDue() {
		Cbx::get(VendorReview::class)->markDue();
	}

	/**
	 * @return array<string, string> status => label
	 * @see RecommendationLabels::getStatusLabels()
	 */
	public static function getStatusLabels() {
		return Cbx::get(RecommendationLabels::class)->getStatusLabels();
	}

	/**
	 * @param string $status
	 * @return string
	 * @see RecommendationLabels::getStatusLabel()
	 */
	public static function getStatusLabel($status) {
		return Cbx::get(RecommendationLabels::class)->getStatusLabel(is_scalar($status) ? (string) $status : '');
	}

	/**
	 * @return array<string, string> audience => label (the vendor included)
	 * @see RecommendationLabels::getAudienceLabels()
	 */
	public static function getAudienceLabels() {
		return Cbx::get(RecommendationLabels::class)->getAudienceLabels();
	}

	// ================================================================================================
	// Changing
	// ================================================================================================

	/**
	 * Sets the status.
	 *
	 * @param int $id
	 * @param string $status
	 * @param string $note Why - required to dismiss and to send back from review
	 * @param string $source admin|agent|api|reconciler
	 * @param bool $checked The caller checked who may do it already (keeping one back from the vendor)
	 * @return object The row as it is now
	 * @throws KenedoValidationException|Exception
	 * @see RecommendationStatusChanges::set()
	 */
	public static function setStatus($id, $status, $note = '', $source = 'admin', $checked = false) {
		try {
			return Cbx::get(RecommendationStatusChanges::class)->set((int) $id, (string) $status, (string) $note, (string) $source, (bool) $checked);
		}
		finally {
			// What went to the mailer joins the old name's record
			self::keepDispatched();
		}
	}

	/**
	 * Assigns to an account (0 clears), optionally with a deadline and a note to the assignee.
	 *
	 * @param int $id
	 * @param int $userId
	 * @param string|null $deadline Y-m-d, '' clears, null leaves it
	 * @param string $note
	 * @return object
	 * @throws KenedoValidationException|Exception
	 * @see RecommendationAssignments::assign()
	 */
	public static function assign($id, $userId, $deadline = null, $note = '') {
		try {
			return Cbx::get(RecommendationAssignments::class)->assign((int) $id, (int) $userId, ($deadline === null) ? null : (string) $deadline, (string) $note);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * @param int $id
	 * @param string $deadline Y-m-d, '' clears
	 * @return object
	 * @see RecommendationAssignments::setDeadline()
	 */
	public static function setDeadline($id, $deadline) {
		return Cbx::get(RecommendationAssignments::class)->setDeadline((int) $id, (string) $deadline);
	}

	/**
	 * Adds a note to the thread.
	 *
	 * @param int $id
	 * @param string $text
	 * @return object The note row
	 * @see RecommendationNotes::add()
	 */
	public static function addNote($id, $text) {
		return Cbx::get(RecommendationNotes::class)->add((int) $id, (string) $text);
	}

	/**
	 * A recommendation a person writes - it behaves exactly like one from the analysis.
	 *
	 * @param array $data title, body, stakeholder, effect (1-5), effort (1-5), severity (low|medium|high),
	 *                    evidence_notes, assigned_to_id, deadline
	 * @return object
	 * @throws KenedoValidationException
	 * @see NewRecommendations::create()
	 */
	public static function create(array $data) {
		try {
			return Cbx::get(NewRecommendations::class)->create($data);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * The reconciler reopens a completed recommendation when visitors hit it again.
	 *
	 * @param int $id
	 * @param string $note
	 * @see RecommendationStatusChanges::reopenFromEvidence()
	 */
	public static function reopenFromEvidence($id, $note) {
		Cbx::get(RecommendationStatusChanges::class)->reopenFromEvidence((int) $id, ($note === null) ? null : (string) $note);
	}

	/**
	 * Writes a history row.
	 *
	 * @param int $id
	 * @param string $event status|assigned|deadline|created|vendor_sent|vendor_dismissed|edited
	 * @param string|null $from
	 * @param string|null $to
	 * @param string $note
	 * @param int|null $userId null: the current user
	 * @param string|null $userName
	 * @see RecommendationHistory::add()
	 */
	public static function addHistory($id, $event, $from, $to, $note = '', $userId = null, $userName = null) {
		Cbx::get(RecommendationHistory::class)->add((int) $id, (string) $event, ($from === null) ? null : (string) $from, ($to === null) ? null : (string) $to, (string) $note,
			($userId === null) ? null : (int) $userId, ($userName === null) ? null : (string) $userName);
	}

	/**
	 * What an API write changed, put through the workflow: history, e-mails, webhook. The write itself
	 * was stored by the model; this does what the back office does on top.
	 *
	 * @param object|null $before
	 * @param int $id
	 * @see RecommendationApiWrites::followUp()
	 */
	public static function afterApiStore($before, $id) {
		try {
			Cbx::get(RecommendationApiWrites::class)->followUp($before, (int) $id);
		}
		finally {
			self::keepDispatched();
		}
	}

	// ================================================================================================
	// The software vendor
	// ================================================================================================

	/**
	 * Edits what goes to the software vendor: title, text, the question that sums it up, and the
	 * visitor quotes - each kept, changed (a name taken out) or removed.
	 *
	 * @param int $id
	 * @param array $data title, body, customer_question, quotes (evidence id => text; '' removes the quote)
	 * @return object
	 * @see VendorSubmissions::revise()
	 */
	public static function reviseForVendor($id, array $data) {
		return Cbx::get(VendorSubmissions::class)->revise((int) $id, $data);
	}

	/**
	 * Sends one recommendation to the software vendor, by hand - the reviewed text, now.
	 *
	 * @param int $id
	 * @return array{ok: bool, hubId: int|null, message: string, rec: object}
	 * @see VendorSubmissions::send()
	 */
	public static function sendToVendor($id) {
		return Cbx::get(VendorSubmissions::class)->send((int) $id);
	}

	/**
	 * Sends several to the software vendor - in as few requests as they fit in, not one each. Each is checked
	 * and settled on its own: what is refused or could not be sent stays where it is.
	 *
	 * @param int[] $ids
	 * @return array{done: int[], failed: array<int, string>} failed: id => why
	 * @see VendorSubmissions::sendMany()
	 */
	public static function sendManyToVendor(array $ids) {
		return Cbx::get(VendorSubmissions::class)->sendMany($ids);
	}

	/**
	 * Dismisses several with one reason - or keeps several from the software vendor. Each is checked on its own:
	 * what may not be dismissed stays as it is.
	 *
	 * @param int[] $ids
	 * @param string $reason
	 * @param bool $fromVendor true: keepFromVendor(), false: the status dismissed
	 * @return array{done: int[], failed: array<int, string>} failed: id => why
	 * @throws KenedoValidationException without a reason
	 * @see RecommendationDismissals::dismissMany()
	 */
	public static function dismissMany(array $ids, $reason, $fromVendor = false) {
		try {
			return Cbx::get(RecommendationDismissals::class)->dismissMany($ids, (string) $reason, (bool) $fromVendor);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * Keeps one from the software vendor: dismissed with a reason, and stamped as settled for the relay.
	 *
	 * @param int $id
	 * @param string $reason
	 * @return object
	 * @see VendorSubmissions::keepBack()
	 */
	public static function keepFromVendor($id, $reason) {
		try {
			return Cbx::get(VendorSubmissions::class)->keepBack((int) $id, (string) $reason);
		}
		finally {
			self::keepDispatched();
		}
	}

	// ================================================================================================
	// E-mails
	// ================================================================================================

	/**
	 * @param int $id
	 * @return string The back office's address of the recommendation
	 * @see RecommendationLinks::getItemUrl()
	 */
	public static function getItemUrl($id) {
		return Cbx::get(RecommendationLinks::class)->getItemUrl((int) $id);
	}

	/**
	 * Once a day: each assignee hears about their overdue items (one e-mail per person), the
	 * supervisor about everybody's overdue items and the new ones waiting for them, and in direct mode
	 * each audience's recipients about new unassigned ones.
	 *
	 * @param string|null $today Y-m-d (tests), null for today in the store's zone
	 * @return array{assignees: int, supervisor: int, digest: int}
	 * @see RecommendationReminders::send()
	 */
	public static function sendReminders($today = null) {
		try {
			return Cbx::get(RecommendationReminders::class)->send(($today === null) ? null : (string) $today);
		}
		finally {
			self::keepDispatched();
		}
	}

	// ================================================================================================
	// From the e-mail contacts of before (3.8.290) and the permission
	// ================================================================================================

	/**
	 * The contacts of before (ai_contact_<audience>_email) become the audience's recipients.
	 *
	 * @return array{converted: string[], dropped: string[]}
	 * @see RecipientConversion::convert()
	 */
	public static function convertContactsToAccounts() {
		return Cbx::get(RecipientConversion::class)->convert();
	}

	/**
	 * @return array{converted: string[], dropped: string[]}
	 * @see RecipientConversion::getNotice()
	 */
	public static function getConversionNotice() {
		return Cbx::get(RecipientConversion::class)->getNotice();
	}

	/**
	 * @see RecipientConversion::clearNotice()
	 */
	public static function clearConversionNotice() {
		Cbx::get(RecipientConversion::class)->clearNotice();
	}

	/**
	 * Decides the permission "See all recommendations" - granted to nobody - where nobody decided it yet.
	 *
	 * @return bool Whether it was decided now
	 * @see SeeAllPermission::decide()
	 */
	public static function decidePermission() {
		return Cbx::get(SeeAllPermission::class)->decide();
	}

}
