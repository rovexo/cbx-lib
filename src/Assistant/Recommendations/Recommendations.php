<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\DatabaseException;

/**
 * The recommendations from the conversations with the AI assistant, as they are stored
 * (#__cbx_chat_recommendations), and what one carries: evidence, notes, history, the relay's record.
 *
 * A record is a KenedoObject with one property per column. The columns that hold whole numbers are whole
 * numbers in the record, as the screens, the API and a store's own templates read them; every other value is
 * a text, or null where the column holds NULL. A whole-number column a store adds comes as a text unless the
 * store's class names it in NUMBERS.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\Recommendations`.
 */
class Recommendations
{
    public const STATUS_OPEN = 'open';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_REVIEW = 'ready_for_review';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_DISMISSED = 'dismissed';

    /** The statuses that still want somebody to act */
    public const ACTIVE_STATUSES = [self::STATUS_OPEN, self::STATUS_IN_PROGRESS, self::STATUS_REVIEW];

    public const STATUSES = [self::STATUS_OPEN, self::STATUS_IN_PROGRESS, self::STATUS_REVIEW, self::STATUS_COMPLETED, self::STATUS_DISMISSED];

    /** The columns of a recommendation that hold whole numbers, and the counts a list adds */
    public const NUMBERS = ['id', 'effect', 'effort', 'assigned_to_id', 'occurrences', 'created_by_id', 'vendor_reviewed_by_id', 'evidenceCount', 'noteCount'];

    /** The same for a row of the evidence */
    public const EVIDENCE_NUMBERS = ['id', 'recommendation_id', 'conversation_id'];

    /** The same for a note and for a row of the history */
    public const NOTE_NUMBERS = ['id', 'recommendation_id', 'user_id'];

    /** The same for the relay's record */
    public const RELAY_NUMBERS = ['id', 'recommendation_id', 'hub_id', 'attempts'];

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return KenedoObject|null Null when there is none with that id
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getRecommendation')]
    public function get(int $id): ?KenedoObject
    {
        $row = $this->database->getRow('SELECT * FROM `#__cbx_chat_recommendations` WHERE `id` = :id', ['id' => $id]);

        return ($row !== null) ? $this->toRecord($row) : null;
    }

    /**
     * A recommendation with all it carries: `evidence`, `notes` and `history` (lists of records, oldest first)
     * and `relay` (the record of the send to the software vendor, or null).
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getDetail')]
    public function getDetail(int $id): ?KenedoObject
    {
        $rec = $this->get($id);

        if ($rec === null) {
            return null;
        }

        $rec->evidence = $this->toRecords(
            $this->database->getRows('SELECT * FROM `#__cbx_chat_recommendation_evidence` WHERE `recommendation_id` = :id ORDER BY `created_at` ASC, `id` ASC', ['id' => $id]),
            static::EVIDENCE_NUMBERS
        );
        $rec->notes = $this->toRecords(
            $this->database->getRows('SELECT * FROM `#__cbx_chat_recommendation_notes` WHERE `recommendation_id` = :id ORDER BY `created_at` ASC, `id` ASC', ['id' => $id]),
            static::NOTE_NUMBERS
        );
        $rec->history = $this->toRecords(
            $this->database->getRows('SELECT * FROM `#__cbx_chat_recommendation_history` WHERE `recommendation_id` = :id ORDER BY `created_at` ASC, `id` ASC', ['id' => $id]),
            static::NOTE_NUMBERS
        );

        $rec->relay = null;

        try {
            $relay = $this->database->getRow('SELECT * FROM `#__cbx_chat_recommendation_relays` WHERE `recommendation_id` = :id', ['id' => $id]);
            $rec->relay = ($relay !== null) ? $this->toRecord($relay, static::RELAY_NUMBERS) : null;
        } catch (DatabaseException) {
            // An installation from before the relay's table
            $rec->relay = null;
        }

        return $rec;
    }

    /**
     * @return KenedoObject|null One note of a recommendation's thread
     */
    public function getNote(int $noteId): ?KenedoObject
    {
        $row = $this->database->getRow('SELECT * FROM `#__cbx_chat_recommendation_notes` WHERE `id` = :id', ['id' => $noteId]);

        return ($row !== null) ? $this->toRecord($row, static::NOTE_NUMBERS) : null;
    }

    /**
     * A row of the database as a record.
     *
     * @param array<string, string|null> $row
     * @param array<int, string> $numbers The columns that hold whole numbers
     */
    public function toRecord(array $row, array $numbers = self::NUMBERS): KenedoObject
    {
        $record = new KenedoObject();

        foreach ($row as $column => $value) {
            $record->{$column} = ($value !== null && \in_array($column, $numbers, true)) ? (int) $value : $value;
        }

        return $record;
    }

    /**
     * @param list<array<string, string|null>> $rows
     * @param array<int, string> $numbers The columns that hold whole numbers
     * @return list<KenedoObject>
     */
    public function toRecords(array $rows, array $numbers = self::NUMBERS): array
    {
        $records = [];

        foreach ($rows as $row) {
            $records[] = $this->toRecord($row, $numbers);
        }

        return $records;
    }
}
