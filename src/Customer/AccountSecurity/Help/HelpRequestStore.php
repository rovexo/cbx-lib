<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity\Help;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The table of requests for help at sign-in. An account has one that is not finished, at most.
 */
class HelpRequestStore
{
    public function __construct(protected Database $database)
    {
    }

    public function getOpenOf(int|string $accountId): ?HelpRequest
    {
        return $this->find('`account_id` = :account AND `status` <> :finished ORDER BY `id` DESC LIMIT 1', ['account' => (string) $accountId, 'finished' => HelpRequest::FINISHED])[0] ?? null;
    }

    public function getByTokenHash(string $hash): ?HelpRequest
    {
        return $this->find('`token_hash` = :hash AND `status` = :sent', ['hash' => $hash, 'sent' => HelpRequest::SENT])[0] ?? null;
    }

    /**
     * @return list<HelpRequest> Those nobody has answered, the oldest first
     */
    public function getAsked(): array
    {
        return $this->find('`status` = :asked ORDER BY `asked_at` ASC, `id` ASC', ['asked' => HelpRequest::ASKED]);
    }

    public function ask(int|string $accountId, int $customerId, bool $isStolen): void
    {
        $now = $this->now();
        $open = $this->getOpenOf($accountId);

        if ($open !== null) {
            // After a reset too: the link ran out or never came. What is set up stays gone
            $this->database->run(
                'UPDATE `#__cbx_signin_help` SET `asked_at` = :now, `stolen` = GREATEST(`stolen`, :stolen) WHERE `id` = :id',
                ['now' => $now, 'stolen' => $isStolen ? 1 : 0, 'id' => $open->id]
            );

            return;
        }

        $this->add($accountId, $customerId, HelpRequest::ASKED, $isStolen, $now, $now);
    }

    /**
     * Notes the reset and its link, on the request it answers or on its own.
     */
    public function noteReset(int|string $accountId, int $customerId, bool $isStolen, string $byName, string $tokenHash, string $expiresAt): void
    {
        $now = $this->now();
        $id = $this->getOpenOf($accountId)->id ?? $this->add($accountId, $customerId, HelpRequest::ASKED, $isStolen, null, $now);

        $this->database->run(
            'UPDATE `#__cbx_signin_help` SET `status` = :sent, `stolen` = GREATEST(`stolen`, :stolen), `reset_by_name` = :name, `reset_at` = :now, `token_hash` = :hash, `expires_at` = :expires WHERE `id` = :id',
            ['sent' => HelpRequest::SENT, 'stolen' => $isStolen ? 1 : 0, 'name' => \mb_substr($byName, 0, 255), 'now' => $now, 'hash' => $tokenHash, 'expires' => $expiresAt, 'id' => $id]
        );
    }

    /**
     * Uses the link up. Of two requests with the same link only one gets true.
     */
    public function claim(int $id, string $tokenHash): bool
    {
        return $this->database->run(
            'UPDATE `#__cbx_signin_help` SET `status` = :opened, `token_hash` = NULL WHERE `id` = :id AND `token_hash` = :hash AND `status` = :sent',
            ['opened' => HelpRequest::OPENED, 'id' => $id, 'hash' => $tokenHash, 'sent' => HelpRequest::SENT]
        ) === 1;
    }

    public function finish(int|string $accountId): void
    {
        $this->database->run(
            'UPDATE `#__cbx_signin_help` SET `status` = :finished, `token_hash` = NULL, `finished_at` = :now WHERE `account_id` = :account AND `status` <> :notFinished',
            ['finished' => HelpRequest::FINISHED, 'now' => $this->now(), 'account' => (string) $accountId, 'notFinished' => HelpRequest::FINISHED]
        );
    }

    public function now(): string
    {
        return \gmdate('Y-m-d H:i:s');
    }

    protected function add(int|string $accountId, int $customerId, string $status, bool $isStolen, ?string $askedAt, string $now): int
    {
        return $this->database->insert(
            'INSERT INTO `#__cbx_signin_help` (`account_id`, `customer_id`, `status`, `stolen`, `asked_at`, `created_at`) VALUES (:account, :customer, :status, :stolen, :asked, :now)',
            ['account' => (string) $accountId, 'customer' => $customerId, 'status' => $status, 'stolen' => $isStolen ? 1 : 0, 'asked' => $askedAt, 'now' => $now]
        );
    }

    /**
     * @param array<string, string> $values
     * @return list<HelpRequest>
     */
    protected function find(string $where, array $values): array
    {
        $requests = [];

        foreach ($this->database->getRows('SELECT * FROM `#__cbx_signin_help` WHERE ' . $where, $values) as $found) {
            $row = new Row($found);
            $requests[] = new HelpRequest(
                $row->int('id'),
                $row->string('account_id'),
                $row->int('customer_id'),
                $row->string('status'),
                $row->int('stolen') === 1,
                $row->string('asked_at'),
                $row->string('reset_by_name'),
                $row->string('reset_at'),
                $row->string('expires_at'),
            );
        }

        return $requests;
    }
}
