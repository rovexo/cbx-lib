<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Shared;

use mysqli;

/**
 * What a connection of the host's has to be like for CBX to work on it. On a connection of its own CBX sets all of
 * this; here a changed setting would change what the application reads and writes, so it is only looked at.
 *
 * Two things are taken care of. group_concat_max_len is raised where it is lower than CBX needs: it cuts long lists off
 * without a word, and nobody can want that. And a time zone other than UTC may stay: the few statements that depend on it
 * get UTC for themselves (SharedKenedoDatabase).
 */
class ConnectionNeeds
{
    public const GROUP_CONCAT_LENGTH = 20000;

    protected const QUESTION = 'SELECT @@session.time_zone AS `zone`, @@system_time_zone AS `systemZone`, @@session.sql_mode AS `mode`, @@character_set_client AS `sends`, @@character_set_results AS `receives`, @@session.group_concat_max_len AS `listLength`, DATABASE() AS `database`, VERSION() AS `version`';

    /**
     * @return array{mode: string, zone: string, database: string, problems: list<string>} The zone as the session has it;
     *         '' for UTC
     */
    public function look(mysqli|PdoLink $link): array
    {
        $answer = $link->query(self::QUESTION);
        $row = \is_object($answer) ? $answer->fetch_assoc() : null;
        $is = \array_map(static fn (mixed $value): string => \is_scalar($value) ? (string) $value : '', \is_array($row) ? $row : []);

        if ($is === []) {
            return ['mode' => '', 'zone' => '', 'database' => '', 'problems' => ['The connection does not answer: ' . $link->error]];
        }

        if ((int) $is['listLength'] < self::GROUP_CONCAT_LENGTH) {
            $link->query('SET SESSION group_concat_max_len = ' . self::GROUP_CONCAT_LENGTH);
        }

        return ['mode' => $is['mode'], 'zone' => $this->isUtc($is) ? '' : $is['zone'], 'database' => $is['database'], 'problems' => $this->findProblems($is)];
    }

    /**
     * @param array<array-key, string> $is
     * @return list<string>
     */
    protected function findProblems(array $is): array
    {
        $problems = [];

        if ($is['sends'] !== 'utf8mb4' || $is['receives'] !== 'utf8mb4') {
            $problems[] = 'Its character set is ' . $is['sends'] . ' and has to be utf8mb4.';
        }

        $modes = \explode(',', \strtoupper($is['mode']));

        if (\array_intersect($modes, ['STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES']) === []) {
            $problems[] = 'Its SQL mode has no STRICT_TRANS_TABLES: the database would cut off or change a value that does not fit, without an error.';
        }

        foreach (\array_intersect($modes, $this->getUnwantedModes($is['version'])) as $mode) {
            $problems[] = 'Its SQL mode has ' . $mode . ', with which statements of CBX mean something else or fail.';
        }

        if ($is['database'] === '') {
            $problems[] = 'It has no database selected.';
        }

        return $problems;
    }

    /**
     * @param array<array-key, string> $is
     */
    protected function isUtc(array $is): bool
    {
        $zone = (\strtoupper($is['zone']) === 'SYSTEM') ? $is['systemZone'] : $is['zone'];

        return \in_array(\strtoupper($zone), ['+00:00', '-00:00', 'UTC', 'ETC/UTC'], true);
    }

    /**
     * @return list<string>
     */
    protected function getUnwantedModes(string $version): array
    {
        $modes = ['ANSI_QUOTES', 'PIPES_AS_CONCAT', 'NO_BACKSLASH_ESCAPES', 'NO_UNSIGNED_SUBTRACTION', 'HIGH_NOT_PRECEDENCE'];

        // MariaDB refuses with it what MySQL takes, see KenedoDatabase::getSqlModeFor()
        return (\stripos($version, 'mariadb') === false) ? $modes : [...$modes, 'ONLY_FULL_GROUP_BY'];
    }
}
