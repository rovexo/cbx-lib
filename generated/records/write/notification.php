<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\NotificationsModel::getPropertyDefinitions()
 * Table:      #__cbx_notifications
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\NotificationsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_notifications record - the storage-data object
 * Rovexo\CbxCore\Store\Models\NotificationsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordNotification.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string|null $body_de_DE           de-DE text of `body`; NULL when the request did not carry it
 * @property string|null $body_en_GB           en-GB text of `body`; NULL when the request did not carry it
 * @property string|null $bodymanager_de_DE    de-DE text of `bodymanager`; NULL when the request did not carry it
 * @property string|null $bodymanager_en_GB    en-GB text of `bodymanager`; NULL when the request did not carry it
 * @property int|string  $id                   Identifies the record on an update; empty or absent on a create.
 * @property string      $name                 Name — Identifies the notification in the admin. Not sent to anyone.
 * @property bool|string $send_customer        Send to customer — Whether the customer receives this notification.
 * @property bool|string $send_manager         Send to managers — Whether the store's managers receive a copy.
 * @property int|string  $statuscode           Status Code — The numeric status code of the order, which defines if the order is paid, saved etc.
 * @property string|null $subject_de_DE        de-DE text of `subject`; NULL when the request did not carry it
 * @property string|null $subject_en_GB        en-GB text of `subject`; NULL when the request did not carry it
 * @property string|null $subjectmanager_de_DE de-DE text of `subjectmanager`; NULL when the request did not carry it
 * @property string|null $subjectmanager_en_GB en-GB text of `subjectmanager`; NULL when the request did not carry it
 */
class ConfigboxWriteNotification extends stdClass {}
