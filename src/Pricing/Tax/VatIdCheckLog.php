<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Exception;
use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The stored answers of the VAT ID check (#__cbx_vat_id_check): every check that asked a service is kept, as the
 * proof that the store checked, and used again while it is young enough (VatIdCheckPolicy).
 *
 * WHY: a VAT-free intra-Community supply (Article 138 Directive 2006/112/EC) needs a buyer whose VAT ID is valid. A
 * store that cannot show it checked owes the VAT itself.
 */
class VatIdCheckLog
{
    public function __construct(protected VatIdFormat $format, protected VatIdCheckPolicy $policy, protected Database $database)
    {
    }

    /**
     * The newest stored answer for an ID, when it is still young enough to be used again.
     */
    #[LegacyName('ConfigboxVatIdValidation::getFreshResult')]
    public function getFresh(string $vatId): ?VatIdCheckResult
    {
        $latest = $this->getLatest($vatId);

        if ($latest === null) {
            return null;
        }

        // A date that cannot be read counts as long ago
        $checkedAt = strtotime($latest->checkedAt . ' UTC');
        $age = $this->now() - (($checkedAt !== false) ? $checkedAt : 0);

        if ($age > $this->policy->getKeepSeconds($latest->status)) {
            return null;
        }

        return $latest->with(['fromCache' => true]);
    }

    /**
     * The newest stored answer for an ID, however old.
     */
    #[LegacyName('ConfigboxVatIdValidation::getLatestResult')]
    public function getLatest(string $vatId): ?VatIdCheckResult
    {
        $vatId = $this->format->normalize($vatId);

        if ($vatId === '') {
            return null;
        }

        return $this->fromRow($this->database->getRow(
            'SELECT * FROM `#__cbx_vat_id_check` WHERE `vat_id` = :vatId ORDER BY `checked_at` DESC, `id` DESC LIMIT 1',
            ['vatId' => $vatId]
        ));
    }

    /**
     * @param int $checkId #__cbx_vat_id_check id
     */
    #[LegacyName('ConfigboxVatIdValidation::getResult')]
    public function get(int $checkId): ?VatIdCheckResult
    {
        if ($checkId === 0) {
            return null;
        }

        return $this->fromRow($this->database->getRow('SELECT * FROM `#__cbx_vat_id_check` WHERE `id` = :id', ['id' => $checkId]));
    }

    /**
     * Keeps an answer as the newest of its ID. The answer stands when it cannot be stored; only the proof is
     * missing then, and the log says so.
     *
     * @return VatIdCheckResult The answer with the id it was stored under - the same record, which got the id
     */
    public function add(VatIdCheckResult $result): VatIdCheckResult
    {
        $row = new \stdClass();
        $row->vat_id = mb_substr($result->vatId, 0, 32);
        $row->country_code = mb_substr($result->countryCode, 0, 2);
        $row->provider = mb_substr($result->provider, 0, 32);
        $row->status = $result->status;
        $row->error_code = ($result->errorCode !== '') ? mb_substr($result->errorCode, 0, 64) : null;
        $row->request_identifier = ($result->requestIdentifier !== '') ? mb_substr($result->requestIdentifier, 0, 64) : null;
        $row->requester_vat_id = ($result->requesterVatId !== '') ? mb_substr($result->requesterVatId, 0, 32) : null;
        $row->trader_name = ($result->traderName !== '') ? $result->traderName : null;
        $row->trader_address = ($result->traderAddress !== '') ? $result->traderAddress : null;
        $row->context = ($result->context !== '') ? mb_substr($result->context, 0, 32) : null;
        $row->checked_at = $result->checkedAt;

        $record = $result->record;

        try {
            $record->id = $this->insertRow($row);
        } catch (Exception $e) {
            // The answer stands for this request; only the proof is missing - say so in the log
            KLog::log('VAT ID check: the result for ' . $result->vatId . ' could not be stored: ' . $e->getMessage(), 'error');
        }

        return VatIdCheckResult::fromRecord($record);
    }

    /**
     * Whether the service failed the last checks in a row - the dashboard's warning that it cannot be reached.
     */
    #[LegacyName('ConfigboxVatIdValidation::serviceLooksUnreachable')]
    public function serviceLooksUnreachable(int $inARow = 3): bool
    {
        $statuses = $this->database->getColumn(
            'SELECT `status` FROM `#__cbx_vat_id_check` WHERE `checked_at` >= :since AND `status` IN (:statuses) ORDER BY `checked_at` DESC, `id` DESC LIMIT ' . $inARow,
            [
                'since' => gmdate('Y-m-d H:i:s', $this->now() - 86400),
                'statuses' => [VatIdCheckResult::VALID, VatIdCheckResult::INVALID, VatIdCheckResult::UNAVAILABLE],
            ]
        );

        return count($statuses) >= $inARow && count(array_unique($statuses)) === 1 && reset($statuses) === VatIdCheckResult::UNAVAILABLE;
    }

    /**
     * Writes a row of the log with the database class from before the interfaces: its insertObject() makes the
     * statement from the row's fields, which the database interface has no method for.
     *
     * @param \stdClass $row The columns of #__cbx_vat_id_check
     * @return int The id the row got; 0 when the database names none
     * @throws Exception When the database refuses the row
     */
    protected function insertRow(\stdClass $row): int
    {
        $db = KenedoPlatform::getDb();
        $db->insertObject('#__cbx_vat_id_check', $row);
        $id = $db->insertid();

        return is_scalar($id) ? (int) $id : 0;
    }

    /**
     * @param mixed $row A #__cbx_vat_id_check row as the database gives it (column => value, or an object of them),
     *                   or nothing in one of its ways
     */
    protected function fromRow(mixed $row): ?VatIdCheckResult
    {
        if (is_object($row)) {
            $row = get_object_vars($row);
        }

        if (!is_array($row)) {
            return null;
        }

        $values = new Row($row);
        [$prefix, $number] = $this->format->split($values->string('vat_id'));

        return VatIdCheckResult::unchecked($this->format->normalize($values->string('vat_id')), $prefix, $number, $values->string('checked_at'))->with([
            'id' => $values->int('id'),
            'countryCode' => $values->string('country_code'),
            'provider' => $values->string('provider'),
            'status' => $values->string('status'),
            'errorCode' => $values->string('error_code'),
            'requestIdentifier' => $values->string('request_identifier'),
            'requesterVatId' => $values->string('requester_vat_id'),
            'traderName' => $values->string('trader_name'),
            'traderAddress' => $values->string('trader_address'),
            'context' => $values->string('context'),
        ]);
    }

    /**
     * @return int The time now (a test sets its own)
     */
    protected function now(): int
    {
        return time();
    }
}
