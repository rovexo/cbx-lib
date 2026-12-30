<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The texts of the store as the translation sees them: what is there in the source, what is missing or out of date
 * in the language that is added, and who is working on what.
 *
 * A text in the target language is a person's unless #__cbx_translation_text knows it by its hash. Only a machine's
 * own text is ever replaced, so a correction made in any form of the back office is safe without being marked.
 *
 * Statements are per field: its table is joined, which leaves out texts whose record is gone.
 */
class TranslationRecords
{
    public const LIST_ALL = 'all';

    /** With a note of the translator, or not translated because it went wrong */
    public const LIST_LOOK = 'look';

    public const LIST_UNAPPROVED = 'unapproved';

    /** Sent back by a person, not translated again yet */
    public const LIST_AGAIN = 'again';

    public const LIST_MISSING = 'missing';

    /** The source is newer than the translation */
    public const LIST_CHANGED = 'changed';

    /** `s` source, `t` target, `w` what is known of the target, `r` the record */
    protected const FROM = '
        FROM `#__cbx_strings` AS s
        INNER JOIN %s AS r ON r.%s = s.`key`
        LEFT JOIN `#__cbx_strings` AS t ON t.`type` = s.`type` AND t.`key` = s.`key` AND t.`language_tag` = :to
        LEFT JOIN `#__cbx_translation_text` AS w ON w.`type` = s.`type` AND w.`key` = s.`key` AND w.`language_tag` = :to
        WHERE s.`type` = :type AND s.`language_tag` = :from AND s.`text` <> \'\'';

    protected const IS_EMPTY = "(t.`text` IS NULL OR t.`text` = '')";
    protected const IS_MACHINES = "(t.`text` <> '' AND w.`text_hash` = SHA1(t.`text`))";
    /** A person's own text, or a machine's that a person approved */
    protected const IS_APPROVED = "(t.`text` <> '' AND (NOT COALESCE(" . self::IS_MACHINES . ', 0) OR w.`approved_hash` = SHA1(t.`text`)))';

    protected const HAS_FAILED = "(w.`state` = 'failed' AND w.`source_hash` = SHA1(s.`text`))";

    public function __construct(protected Database $database)
    {
    }

    /**
     * @param list<string> $before Source languages asked first: texts one of them has are left out
     * @return array{total: int, done: int, own: int, open: int, outdated: int, failed: int, notes: int, approved: int, again: int, characters: int} characters are those of the open texts; open is what
     *               waits for a translation, the outdated among them; own is what a person wrote; done holds own
     */
    public function count(TranslatableField $field, string $from, string $to, array $before = []): array
    {
        $isOpen = $this->isOpen();
        [$beforeSql, $values] = $this->notIn($before);
        $row = $this->database->getRow(
            'SELECT COUNT(*) AS total,
                SUM(IF(' . $isOpen . ', 1, 0)) AS open,
                SUM(IF(' . $isOpen . ' AND ' . self::IS_MACHINES . ' AND w.`is_again` = 0, 1, 0)) AS outdated,
                SUM(IF((' . self::IS_EMPTY . ' OR ' . self::IS_MACHINES . ') AND ' . self::HAS_FAILED . ", 1, 0)) AS failed,
                SUM(IF(t.`text` <> '' AND NOT COALESCE(" . self::IS_MACHINES . ', 0), 1, 0)) AS own,
                SUM(IF(' . self::IS_MACHINES . " AND w.`note` <> '', 1, 0)) AS notes,
                SUM(IF(" . self::IS_APPROVED . ' AND NOT ' . $isOpen . ', 1, 0)) AS approved,
                SUM(IF(COALESCE(w.`is_again`, 0) = 1 AND ' . self::IS_MACHINES . ', 1, 0)) AS again,
                SUM(IF(' . $isOpen . ', CHAR_LENGTH(s.`text`), 0)) AS characters'
            . $this->from($field) . $beforeSql,
            ['type' => $field->type, 'from' => $from, 'to' => $to] + $values
        ) ?? [];

        $count = static fn (string $name): int => (int) ($row[$name] ?? 0);

        return [
            'total' => $count('total'), 'done' => $count('total') - $count('open') - $count('failed'), 'own' => $count('own'), 'open' => $count('open'),
            'outdated' => $count('outdated'), 'failed' => $count('failed'), 'notes' => $count('notes'),
            'approved' => $count('approved'), 'again' => $count('again'), 'characters' => $count('characters'),
        ];
    }

    /**
     * Texts that wait for a translation and that nobody is working on, in the order of their records.
     *
     * @param list<string> $before As for count()
     * @return array<int, string> Record id => source text
     */
    public function findOpen(TranslatableField $field, string $from, string $to, array $before, int $limit): array
    {
        [$beforeSql, $values] = $this->notIn($before);
        $rows = $this->database->getRows(
            'SELECT s.`key`, s.`text`' . $this->from($field) . $beforeSql . '
                AND ' . $this->isOpen() . '
                AND (w.`claimed_until` IS NULL OR w.`claimed_until` < :now)
                AND SHA1(s.`text`) NOT IN (
                    SELECT c.`claimed_hash` FROM `#__cbx_translation_text` AS c WHERE c.`type` = :type AND c.`language_tag` = :to AND c.`claimed_until` >= :now)
            ORDER BY s.`key` LIMIT ' . $limit,
            ['type' => $field->type, 'from' => $from, 'to' => $to, 'now' => \time()] + $values
        );

        $texts = [];

        foreach ($rows as $row) {
            $texts[(int) $row['key']] = (string) $row['text'];
        }

        return $texts;
    }

    /**
     * Reserves texts, so that two workers never translate the same one. What another worker took in the meantime is
     * not in the answer.
     *
     * @param array<int, string> $texts Record id => source text
     * @return list<int> The records that are the worker's now
     */
    public function claim(TranslatableField $field, string $to, array $texts, string $worker, int $seconds): array
    {
        if ($texts === []) {
            return [];
        }

        $claim = \bin2hex(\random_bytes(4)) . '/' . \substr($worker, 0, 30);
        $values = ['type' => $field->type, 'to' => $to, 'claim' => $claim, 'until' => \time() + $seconds, 'now' => \time()];
        $rows = [];
        $index = 0;

        foreach ($texts as $key => $text) {
            $rows[] = '(:type, :key' . $index . ', :to, :claim, :hash' . $index . ', :until)';
            $values['key' . $index] = $key;
            $values['hash' . $index] = \sha1($text);
            $index++;
        }

        // The columns are set from left to right: the date last, the others ask for it
        $free = '`claimed_until` < :now';
        $this->database->run(
            'INSERT INTO `#__cbx_translation_text` (`type`, `key`, `language_tag`, `claimed_by`, `claimed_hash`, `claimed_until`) VALUES ' . \implode(', ', $rows) . '
            ON DUPLICATE KEY UPDATE `claimed_by` = IF(' . $free . ', VALUES(`claimed_by`), `claimed_by`), `claimed_hash` = IF(' . $free . ', VALUES(`claimed_hash`), `claimed_hash`),
                `claimed_until` = IF(' . $free . ', VALUES(`claimed_until`), `claimed_until`)',
            $values
        );

        $claimed = $this->database->getColumn(
            'SELECT `key` FROM `#__cbx_translation_text` WHERE `type` = :type AND `language_tag` = :to AND `claimed_by` = :claim ORDER BY `key`',
            ['type' => $field->type, 'to' => $to, 'claim' => $claim]
        );

        return \array_map('intval', $claimed);
    }

    /**
     * @param list<int> $keys Empty for every text of the language that is reserved
     */
    public function release(string $to, int $type = 0, array $keys = []): void
    {
        $sql = 'UPDATE `#__cbx_translation_text` SET `claimed_until` = 0 WHERE `language_tag` = :to AND `claimed_until` > 0';
        $values = ['to' => $to];

        if ($keys !== []) {
            $sql .= ' AND `type` = :type AND `key` IN (:keys)';
            $values += ['type' => $type, 'keys' => $keys];
        }

        $this->database->run($sql, $values);
    }

    /**
     * @return int Texts somebody is working on
     */
    public function countClaimed(string $to): int
    {
        return (int) $this->database->getValue(
            'SELECT COUNT(*) FROM `#__cbx_translation_text` WHERE `language_tag` = :to AND `claimed_until` >= :now',
            ['to' => $to, 'now' => \time()]
        );
    }

    /**
     * @param list<int>    $keys
     * @param list<string> $languageTags
     * @return array<int, array<string, string>> Record id => language tag => text, texts that are there
     */
    public function getTexts(int $type, array $keys, array $languageTags): array
    {
        if ($keys === [] || $languageTags === []) {
            return [];
        }

        $rows = $this->database->getRows(
            "SELECT `key`, `language_tag`, `text` FROM `#__cbx_strings` WHERE `type` = :type AND `key` IN (:keys) AND `language_tag` IN (:tags) AND `text` <> ''",
            ['type' => $type, 'keys' => $keys, 'tags' => $languageTags]
        );

        $texts = [];

        foreach ($rows as $row) {
            $texts[(int) $row['key']][(string) $row['language_tag']] = (string) $row['text'];
        }

        return $texts;
    }

    /**
     * Translations there are already for the same words in the same field ("White" at forty questions). A person's go
     * before a machine's.
     *
     * @param list<string> $texts Source texts
     * @return array<string, list<array{key: int, text: string}>> Source text => where it is translated, and how
     */
    public function findTranslated(TranslatableField $field, string $from, string $to, array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        $rows = $this->database->getRows(
            'SELECT s.`key`, s.`text` AS source, t.`text` AS target' . $this->from($field) . "
                AND t.`text` <> '' AND NOT COALESCE(" . $this->isOpen() . ', 0) AND SHA1(s.`text`) IN (:hashes)
            ORDER BY COALESCE(' . self::IS_MACHINES . ', 0), s.`key`',
            ['type' => $field->type, 'from' => $from, 'to' => $to, 'hashes' => \array_map('sha1', $texts)]
        );

        $found = [];

        foreach ($rows as $row) {
            $found[(string) $row['source']][] = ['key' => (int) $row['key'], 'text' => (string) $row['target']];
        }

        return $found;
    }

    /**
     * @return array{source: string, target: string, isMachines: bool, claimedHash: string, attempts: int, note: string}|null Null if there is no source text
     */
    public function find(TranslatableField $field, int $key, string $from, string $to): ?array
    {
        $row = $this->database->getRow(
            "SELECT s.`text` AS source, COALESCE(t.`text`, '') AS target, COALESCE(" . self::IS_MACHINES . ", 0) AS is_machines,
                COALESCE(w.`claimed_hash`, '') AS claimed_hash, COALESCE(w.`attempts`, 0) AS attempts, COALESCE(w.`note`, '') AS note"
            . $this->from($field) . ' AND s.`key` = :key',
            ['type' => $field->type, 'from' => $from, 'to' => $to, 'key' => $key]
        );

        return ($row === null) ? null : [
            'source' => (string) $row['source'], 'target' => (string) $row['target'], 'isMachines' => $row['is_machines'] === '1',
            'claimedHash' => (string) $row['claimed_hash'], 'attempts' => (int) $row['attempts'], 'note' => (string) $row['note'],
        ];
    }

    public function store(int $type, int $key, string $from, string $to, string $source, string $translation, string $note, string $by): void
    {
        $this->database->transaction(function () use ($type, $key, $from, $to, $source, $translation, $note, $by): void {
            $this->database->run(
                'REPLACE INTO `#__cbx_strings` (`type`, `key`, `language_tag`, `text`) VALUES (:type, :key, :to, :text)',
                ['type' => $type, 'key' => $key, 'to' => $to, 'text' => $translation]
            );
            $this->write($type, $key, $to, [
                'state' => 'done', 'source_tag' => $from, 'source_hash' => \sha1($source), 'text_hash' => \sha1($translation), 'note' => \mb_substr($note, 0, 500),
                'is_again' => 0, 'wish' => '', 'problem' => '', 'attempts' => 0, 'translated_by' => \mb_substr($by, 0, 100), 'translated' => \gmdate('Y-m-d H:i:s'), 'claimed_until' => 0,
            ]);
        });
    }

    /**
     * Keeps that a translation could not be used. After $mostAttempts the text is left to a person.
     */
    public function storeProblem(int $type, int $key, string $from, string $to, string $source, string $problem, int $attempts, int $mostAttempts): void
    {
        $hasFailed = $attempts >= $mostAttempts;

        $this->write($type, $key, $to, [
            'state' => $hasFailed ? 'failed' : 'open', 'source_tag' => $from, 'source_hash' => $hasFailed ? \sha1($source) : '', 'problem' => $problem, 'attempts' => $attempts,
        ] + ($hasFailed ? ['claimed_until' => 0] : []));
    }

    /**
     * Gives texts that failed another chance.
     */
    public function retryFailed(string $to): int
    {
        return $this->database->run(
            "UPDATE `#__cbx_translation_text` SET `state` = 'open', `source_hash` = '', `attempts` = 0, `problem` = '' WHERE `language_tag` = :to AND `state` = 'failed'",
            ['to' => $to]
        );
    }

    /**
     * Texts a person sent back.
     *
     * @param list<int> $keys
     * @return array<int, array{was: string, wish: string}> By record id
     */
    public function getSentBack(int $type, array $keys, string $to): array
    {
        if ($keys === []) {
            return [];
        }

        $rows = $this->database->getRows(
            'SELECT w.`key`, w.`wish`, t.`text` FROM `#__cbx_translation_text` AS w
            INNER JOIN `#__cbx_strings` AS t ON t.`type` = w.`type` AND t.`key` = w.`key` AND t.`language_tag` = w.`language_tag`
            WHERE w.`type` = :type AND w.`key` IN (:keys) AND w.`language_tag` = :to AND w.`is_again` = 1',
            ['type' => $type, 'keys' => $keys, 'to' => $to]
        );
        $texts = [];

        foreach ($rows as $row) {
            $texts[(int) $row['key']] = ['was' => (string) $row['text'], 'wish' => (string) $row['wish']];
        }

        return $texts;
    }

    /**
     * Sends a translation back, also one a person wrote: whoever asks for another one gives theirs up.
     */
    public function sendBack(int $type, int $key, string $from, string $to, string $source, string $translation, string $wish): void
    {
        $this->write($type, $key, $to, [
            'is_again' => 1, 'wish' => \mb_substr($wish, 0, 500), 'approved_hash' => '', 'source_tag' => $from, 'source_hash' => \sha1($source),
            'text_hash' => \sha1($translation), 'state' => 'open', 'attempts' => 0, 'problem' => '', 'note' => '', 'claimed_until' => 0,
        ]);
    }

    /**
     * The text stays as it is after all.
     *
     * @param list<int> $keys
     */
    public function keep(int $type, array $keys, string $to): void
    {
        if ($keys !== []) {
            $this->database->run(
                "UPDATE `#__cbx_translation_text` SET `is_again` = 0, `wish` = '' WHERE `type` = :type AND `key` IN (:keys) AND `language_tag` = :to",
                ['type' => $type, 'keys' => $keys, 'to' => $to]
            );
        }
    }

    /**
     * A person approves the translations as they are now. A later one is not approved by it.
     *
     * @param list<int> $keys
     * @return int How many were not approved before
     */
    public function approve(int $type, array $keys, string $to): int
    {
        if ($keys === []) {
            return 0;
        }

        return $this->database->run(
            "UPDATE `#__cbx_translation_text` AS w
            INNER JOIN `#__cbx_strings` AS t ON t.`type` = w.`type` AND t.`key` = w.`key` AND t.`language_tag` = w.`language_tag`
            SET w.`approved_hash` = SHA1(t.`text`), w.`note` = '', w.`is_again` = 0, w.`wish` = ''
            WHERE w.`type` = :type AND w.`key` IN (:keys) AND w.`language_tag` = :to AND t.`text` <> ''
                AND (w.`approved_hash` <> SHA1(t.`text`) OR w.`note` <> '' OR w.`is_again` = 1)",
            ['type' => $type, 'keys' => $keys, 'to' => $to]
        );
    }

    /**
     * Stores what a person wrote. No machine writes over it; the source it belongs to is kept, so that the list can say
     * when that one is changed.
     */
    public function storeOwn(int $type, int $key, string $from, string $to, string $source, string $text): void
    {
        $this->database->transaction(function () use ($type, $key, $from, $to, $source, $text): void {
            $this->database->run(
                'REPLACE INTO `#__cbx_strings` (`type`, `key`, `language_tag`, `text`) VALUES (:type, :key, :to, :text)',
                ['type' => $type, 'key' => $key, 'to' => $to, 'text' => $text]
            );
            $this->write($type, $key, $to, [
                'state' => 'done', 'source_tag' => $from, 'source_hash' => \sha1($source), 'text_hash' => '', 'approved_hash' => '', 'is_again' => 0, 'wish' => '',
                'note' => '', 'problem' => '', 'attempts' => 0, 'claimed_until' => 0,
            ]);
        });
    }

    /**
     * Other records whose text of this field is the same in both languages.
     *
     * @return list<int>
     */
    public function findSame(TranslatableField $field, int $key, string $from, string $to, string $source, string $translation): array
    {
        return \array_map('intval', $this->database->getColumn(
            'SELECT s.`key`' . $this->from($field) . ' AND s.`key` <> :key AND SHA1(s.`text`) = :source AND SHA1(t.`text`) = :translation ORDER BY s.`key`',
            ['type' => $field->type, 'from' => $from, 'to' => $to, 'key' => $key, 'source' => \sha1($source), 'translation' => \sha1($translation)]
        ));
    }

    /**
     * The texts of a field for a list, in the order of their records.
     *
     * @param string         $which  One of LIST_…
     * @param list<string>   $before As for count()
     * @param list<int>|null $keys   Only these records; null for all
     * @param string         $search Words of either language
     * @return array{total: int, rows: list<array{key: int, source: string, target: string, note: string, problem: string, wish: string, isMachines: bool, isApproved: bool, isAgain: bool, hasFailed: bool, isOutdated: bool}>}
     */
    public function list(TranslatableField $field, string $from, string $to, array $before, string $which, ?array $keys, string $search, int $limit, int $offset): array
    {
        if ($keys === []) {
            return ['total' => 0, 'rows' => []];
        }

        [$beforeSql, $values] = $this->notIn($before);
        $values += ['type' => $field->type, 'from' => $from, 'to' => $to];
        $isOutdated = "(t.`text` <> '' AND w.`source_hash` <> '' AND w.`source_tag` = :from AND w.`source_hash` <> SHA1(s.`text`))";
        $isAgain = '(COALESCE(w.`is_again`, 0) = 1 AND ' . self::IS_MACHINES . ')';
        $hasFailed = '((' . self::IS_EMPTY . ' OR ' . self::IS_MACHINES . ') AND ' . self::HAS_FAILED . ')';
        $where = $this->from($field) . $beforeSql . ' AND ' . ([
            self::LIST_LOOK => '(' . $hasFailed . ' OR (' . self::IS_MACHINES . " AND w.`note` <> ''))",
            self::LIST_UNAPPROVED => "(t.`text` <> '' AND NOT COALESCE(" . self::IS_APPROVED . ', 0) AND COALESCE(w.`is_again`, 0) = 0)',
            self::LIST_AGAIN => $isAgain,
            self::LIST_MISSING => self::IS_EMPTY,
            self::LIST_CHANGED => $isOutdated,
        ][$which] ?? '1 = 1');

        if ($keys !== null) {
            $where .= ' AND s.`key` IN (:keys)';
            $values['keys'] = $keys;
        }

        if ($search !== '') {
            $where .= ' AND (s.`text` LIKE :search OR t.`text` LIKE :search)';
            $values['search'] = '%' . \addcslashes($search, '%_\\') . '%';
        }

        $total = (int) $this->database->getValue('SELECT COUNT(*)' . $where, $values);

        if ($total <= $offset || $limit === 0) {
            return ['total' => $total, 'rows' => []];
        }

        $rows = $this->database->getRows(
            "SELECT s.`key`, s.`text` AS source, COALESCE(t.`text`, '') AS target, COALESCE(w.`note`, '') AS note, COALESCE(w.`problem`, '') AS problem, COALESCE(w.`wish`, '') AS wish,
                COALESCE(" . self::IS_MACHINES . ', 0) AS is_machines, COALESCE(' . self::IS_APPROVED . ', 0) AS is_approved, COALESCE(' . $isAgain . ', 0) AS is_again,
                COALESCE(' . $hasFailed . ', 0) AS has_failed, COALESCE(' . $isOutdated . ', 0) AS is_outdated'
            . $where . ' ORDER BY s.`key` LIMIT ' . $limit . ' OFFSET ' . $offset,
            $values
        );

        return ['total' => $total, 'rows' => \array_map(static fn (array $row): array => [
            'key' => (int) $row['key'], 'source' => (string) $row['source'], 'target' => (string) $row['target'], 'note' => (string) $row['note'], 'problem' => (string) $row['problem'],
            'wish' => (string) $row['wish'], 'isMachines' => $row['is_machines'] === '1', 'isApproved' => $row['is_approved'] === '1', 'isAgain' => $row['is_again'] === '1',
            'hasFailed' => $row['has_failed'] === '1', 'isOutdated' => $row['is_outdated'] === '1',
        ], $rows)];
    }

    /**
     * What a person should look at: translations with a note, and texts without one because it went wrong.
     *
     * @param list<int> $types
     * @return list<array{type: int, key: int, note: string, problem: string}>
     */
    public function findToReview(string $to, array $types, int $limit, int $offset = 0): array
    {
        if ($types === []) {
            return [];
        }

        $rows = $this->database->getRows(
            "SELECT w.`type`, w.`key`, w.`note`, w.`problem` FROM `#__cbx_translation_text` AS w
            LEFT JOIN `#__cbx_strings` AS t ON t.`type` = w.`type` AND t.`key` = w.`key` AND t.`language_tag` = w.`language_tag`
            WHERE w.`language_tag` = :to AND w.`type` IN (:types)
                AND ((w.`note` <> '' AND w.`text_hash` = SHA1(t.`text`)) OR (w.`state` = 'failed' AND (t.`text` IS NULL OR t.`text` = '' OR w.`text_hash` = SHA1(t.`text`))))
            ORDER BY w.`state` DESC, w.`type`, w.`key` LIMIT " . $limit . ' OFFSET ' . $offset,
            ['to' => $to, 'types' => $types]
        );

        return \array_map(static fn (array $row): array => [
            'type' => (int) $row['type'], 'key' => (int) $row['key'], 'note' => (string) $row['note'], 'problem' => (string) $row['problem'],
        ], $rows);
    }

    /**
     * Short texts people of the store wrote in the language, those they corrected first: the best examples there are.
     *
     * @param list<int> $types
     * @return list<array{source: string, text: string}>
     */
    public function findWrittenByPeople(array $types, string $from, string $to, int $limit): array
    {
        if ($types === []) {
            return [];
        }

        $rows = $this->database->getRows(
            'SELECT s.`text` AS source, t.`text`, MAX(w.`type` IS NOT NULL) AS corrected
            FROM `#__cbx_strings` AS t
            INNER JOIN `#__cbx_strings` AS s ON s.`type` = t.`type` AND s.`key` = t.`key` AND s.`language_tag` = :from
            LEFT JOIN `#__cbx_translation_text` AS w ON w.`type` = t.`type` AND w.`key` = t.`key` AND w.`language_tag` = :to
            WHERE t.`language_tag` = :to AND t.`type` IN (:types) AND NOT COALESCE(' . self::IS_MACHINES . ", 0)
                AND t.`text` <> '' AND s.`text` <> t.`text` AND CHAR_LENGTH(s.`text`) BETWEEN 3 AND 120 AND s.`text` NOT LIKE '%<%'
            GROUP BY s.`text`, t.`text` ORDER BY corrected DESC, CHAR_LENGTH(s.`text`) DESC LIMIT " . $limit,
            ['from' => $from, 'to' => $to, 'types' => $types]
        );

        return \array_map(static fn (array $row): array => ['source' => (string) $row['source'], 'text' => (string) $row['text']], $rows);
    }

    /**
     * @return list<int> The types the store has texts of at all
     */
    public function getTypesInUse(): array
    {
        return \array_map('intval', $this->database->getColumn('SELECT DISTINCT `type` FROM `#__cbx_strings`'));
    }

    protected function isOpen(): string
    {
        return '((' . self::IS_EMPTY . ' AND NOT COALESCE(' . self::HAS_FAILED . ', 0)) OR COALESCE(' . self::IS_MACHINES . ' AND ((w.`source_hash` <> SHA1(s.`text`) AND w.`source_tag` = :from) OR w.`is_again` = 1), 0))';
    }

    protected function from(TranslatableField $field): string
    {
        return \sprintf(self::FROM, $this->quoteTable($field->table), $this->database->quoteName($field->keyColumn));
    }

    protected function quoteTable(string $table): string
    {
        return '`' . \str_replace('`', '', $table) . '`';
    }

    /**
     * @param list<string> $languageTags
     * @return array{0: string, 1: array<string, list<string>>}
     */
    protected function notIn(array $languageTags): array
    {
        if ($languageTags === []) {
            return ['', []];
        }

        return [" AND NOT EXISTS (SELECT 1 FROM `#__cbx_strings` AS b WHERE b.`type` = s.`type` AND b.`key` = s.`key` AND b.`language_tag` IN (:before) AND b.`text` <> '')", ['before' => $languageTags]];
    }

    /**
     * @param array<string, int|string> $columns
     */
    protected function write(int $type, int $key, string $to, array $columns): void
    {
        $names = \array_keys($columns);

        $this->database->run(
            'INSERT INTO `#__cbx_translation_text` (`type`, `key`, `language_tag`, `' . \implode('`, `', $names) . '`) VALUES (:type, :key, :to, :' . \implode(', :', $names) . ')
            ON DUPLICATE KEY UPDATE ' . \implode(', ', \array_map(static fn (string $name): string => '`' . $name . '` = VALUES(`' . $name . '`)', $names)),
            ['type' => $type, 'key' => $key, 'to' => $to] + $columns
        );
    }
}
