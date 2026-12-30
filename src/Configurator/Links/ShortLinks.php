<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRuns;
use Rovexo\CbxCore\Store\ScheduledJobs\ScheduledJobs;

/**
 * The short links to configurations (#__cbx_configuration_links): /cbx-api/c/<code> stands for a row that
 * holds the payload, for as many days as the store says.
 *
 * A row outlives its time: it loses what it opens (which frees the uploaded files it named for the cleanup) and
 * still leads to its product for REMEMBER_EXPIRED_DAYS, then it goes.
 */
class ShortLinks
{
    /** An expired link still leads to its product for this many days, then its row goes */
    public const REMEMBER_EXPIRED_DAYS = 365;

    /** How often a code is drawn for a new link before it counts as not storable: a drawn code may be another link's */
    public const CODE_TRIES = 5;

    public function __construct(
        protected Database $database,
        protected LinkSettings $settings,
        protected LinkPayloads $payloads,
        protected LinkCodec $codec,
        protected LinkAddresses $addresses,
        protected ShortLinkCodes $codes,
        protected JobRuns $jobRuns
    ) {
    }

    /**
     * Makes a short link to a configuration. The same configuration gets the same link again, its time starting
     * anew.
     *
     * A drawn code that another link has already stores nothing (the code is unique): a new one is drawn, up to
     * CODE_TRIES times.
     *
     * @param int $positionId The cart position
     * @throws Exception When the link is not there after the last try
     */
    #[LegacyName('ConfigboxConfigurationLinks::createShortLink')]
    public function create(int $positionId): ShortLink
    {
        $payload = $this->payloads->get($positionId);
        $json = $this->codec->toJson($payload);
        $hash = \hash('sha256', $json);
        $now = $this->now();

        $row = null;

        // No row for the content after the statement: the drawn code is another link's, whose row the statement
        // left as it is. Another code is drawn
        for ($try = 0; $try < static::CODE_TRIES && $row === null; $try++) {
            // One statement, so two requests for the same configuration end up with one row: the content's hash is
            // unique, and a row that has it keeps its code and gets the later of the two times
            $this->database->run(
                'INSERT INTO `' . LinkSettings::TABLE . '` (`code`, `product_id`, `selections`, `content_hash`, `created_at`, `expires_at`)
            VALUES (:code, :product, :selections, :hash, :now, :expires)
            ON DUPLICATE KEY UPDATE `expires_at` = IF(`content_hash` = VALUES(`content_hash`), GREATEST(`expires_at`, VALUES(`expires_at`)), `expires_at`)',
                [
                    'code' => $this->codes->make(),
                    'product' => $payload->productId,
                    'selections' => $json,
                    'hash' => $hash,
                    'now' => \gmdate('Y-m-d H:i:s', $now),
                    'expires' => \gmdate('Y-m-d H:i:s', $now + $this->settings->getShortLinkDays() * 86400),
                ]
            );

            $row = $this->database->getRow(
                'SELECT `code`, `expires_at` FROM `' . LinkSettings::TABLE . '` WHERE `content_hash` = :hash',
                ['hash' => $hash]
            );
        }

        if ($row === null) {
            throw new Exception('The short link could not be stored.');
        }

        $code = (string) $row['code'];

        return new ShortLink($code, $this->addresses->getShortUrl($code), (string) $row['expires_at']);
    }

    /**
     * @param string $code A short link's code, without the format character
     * @return StoredShortLink|null Null for what is no code and for a code nobody was given
     */
    #[LegacyName('ConfigboxConfigurationLinks::getShortLink')]
    public function find(string $code): ?StoredShortLink
    {
        if (!$this->codes->isCode($code) || !$this->settings->hasShortLinkTable()) {
            return null;
        }

        $row = $this->database->getRow(
            'SELECT `product_id`, `selections`, `expires_at` FROM `' . LinkSettings::TABLE . '` WHERE `code` = :code',
            ['code' => $code]
        );

        if ($row === null) {
            return null;
        }

        $expiresAt = (string) $row['expires_at'];
        $until = \strtotime($expiresAt . ' UTC');

        // The cleanup empties expired rows only when it runs: the time decides, not the row
        $expired = ($until === false || $until < $this->now());

        return new StoredShortLink((int) $row['product_id'], $expired ? null : $row['selections'], $expiresAt);
    }

    /**
     * Counts that a short link was opened (also one whose time is up: it still leads to its product).
     *
     * @param string $code A short link's code
     */
    #[LegacyName('ConfigboxConfigurationLinks::countOpening')]
    public function countOpening(string $code): void
    {
        $this->database->run(
            'UPDATE `' . LinkSettings::TABLE . '` SET `open_count` = `open_count` + 1 WHERE `code` = :code',
            ['code' => $code]
        );
    }

    /**
     * Empties the links whose time is up - which frees their files for the upload sweep - and removes the rows
     * that expired long ago. The work of the scheduled job `configuration_links_prune`
     * (configbox:configurationlinks:prune, WP-Cron, Magento's cron) and of the in-request cleanup, recorded as the
     * job's run under the trigger given.
     *
     * @param string|null $trigger Null: console on the command line, manual otherwise; the cleanup passes
     *                             `maintenance`
     * @return array{expired: int, removed: int} Links emptied now, and rows removed (expired more than
     *                                           REMEMBER_EXPIRED_DAYS ago)
     * @throws \Throwable What the database refused, after the run was recorded as failed
     */
    #[LegacyName('ConfigboxConfigurationLinks::prune')]
    public function prune(?string $trigger = null): array
    {
        $report = ['expired' => 0, 'removed' => 0];

        if (!$this->settings->hasShortLinkTable()) {
            return $report;
        }

        $startedAt = $this->recordStart($trigger, $report);

        try {
            $now = $this->now();

            // Without its content hash an emptied row no longer stands for a configuration: the same configuration
            // gets a new link
            $report['expired'] = $this->database->run(
                'UPDATE `' . LinkSettings::TABLE . '` SET `selections` = NULL, `content_hash` = NULL WHERE `expires_at` < :now AND `selections` IS NOT NULL',
                ['now' => \gmdate('Y-m-d H:i:s', $now)]
            );

            $report['removed'] = $this->database->run(
                'DELETE FROM `' . LinkSettings::TABLE . '` WHERE `expires_at` < :before',
                ['before' => \gmdate('Y-m-d H:i:s', $now - self::REMEMBER_EXPIRED_DAYS * 86400)]
            );
        } catch (\Throwable $e) {
            $this->recordFinish($trigger, $startedAt, 'failed', $report);

            throw $e;
        }

        $this->recordFinish($trigger, $startedAt, 'done', $report);

        return $report;
    }

    /**
     * @param array{expired: int, removed: int} $report What the record starts out with
     * @return int The start time, for recordFinish()
     */
    protected function recordStart(?string $trigger, array $report): int
    {
        return $this->jobRuns->recordStart(ScheduledJobs::CONFIGURATION_LINKS_PRUNE, $trigger, $report);
    }

    /**
     * @param string $status done or failed
     * @param array{expired: int, removed: int} $report
     */
    protected function recordFinish(?string $trigger, int $startedAt, string $status, array $report): void
    {
        $this->jobRuns->recordFinish(ScheduledJobs::CONFIGURATION_LINKS_PRUNE, $trigger, $startedAt, $status, $report);
    }

    /**
     * @return int The time now, as a Unix timestamp (a test names its own)
     */
    protected function now(): int
    {
        return \time();
    }
}
