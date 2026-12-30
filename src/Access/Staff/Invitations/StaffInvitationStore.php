<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Invitations;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The invitations of staff in the database (`#__cbx_staff_invitation`). Of a link only the hash of its token is kept.
 */
class StaffInvitationStore
{
    public function __construct(protected Database $database)
    {
    }

    public function get(int $id): ?StaffInvitation
    {
        return $this->find('`id` = :id', ['id' => $id])[0] ?? null;
    }

    public function getByTokenHash(string $hash): ?StaffInvitation
    {
        return $this->find('`token_hash` = :hash', ['hash' => $hash])[0] ?? null;
    }

    /**
     * @return list<StaffInvitation> Those that were neither accepted nor withdrawn, the latest first
     */
    public function getUnfinished(): array
    {
        return $this->find('`status` = :status ORDER BY `id` DESC', ['status' => StaffInvitation::SENT]);
    }

    public function getUnfinishedOf(string $email): ?StaffInvitation
    {
        return $this->find('`status` = :status AND `email` = :email ORDER BY `id` DESC', ['status' => StaffInvitation::SENT, 'email' => $email])[0] ?? null;
    }

    /** The last invitation an account came of */
    public function getOfAccount(int $accountId): ?StaffInvitation
    {
        return $this->find('`account_id` = :account ORDER BY `id` DESC', ['account' => $accountId])[0] ?? null;
    }

    /**
     * @param list<string> $roleIds
     */
    public function add(StaffInvitee $invitee, array $roleIds, int $inviterId, string $inviterName, string $tokenHash, string $expiresAt): int
    {
        $now = $this->now();

        return $this->database->insert(
            'INSERT INTO `#__cbx_staff_invitation` (`email`, `first_name`, `last_name`, `language_tag`, `role_ids`, `note`, `invited_by_id`, `invited_by_name`, `status`, `token_hash`, `expires_at`, `sent_at`, `created_at`)
            VALUES (:email, :first, :last, :language, :roles, :note, :inviter, :inviterName, :status, :hash, :expires, :sent, :created)',
            [
                'email' => $invitee->email, 'first' => $invitee->firstName, 'last' => $invitee->lastName, 'language' => $invitee->languageTag,
                'roles' => (string) \json_encode($roleIds), 'note' => $invitee->note, 'inviter' => $inviterId, 'inviterName' => \mb_substr($inviterName, 0, 255),
                'status' => StaffInvitation::SENT, 'hash' => $tokenHash, 'expires' => $expiresAt, 'sent' => $now, 'created' => $now,
            ]
        );
    }

    /**
     * A new link in place of the earlier one.
     */
    public function renew(int $id, string $tokenHash, string $expiresAt, int $inviterId, string $inviterName): void
    {
        $this->database->run(
            'UPDATE `#__cbx_staff_invitation` SET `token_hash` = :hash, `expires_at` = :expires, `sent_at` = :sent, `invited_by_id` = :inviter, `invited_by_name` = :inviterName WHERE `id` = :id AND `status` = :status',
            ['hash' => $tokenHash, 'expires' => $expiresAt, 'sent' => $this->now(), 'inviter' => $inviterId, 'inviterName' => \mb_substr($inviterName, 0, 255), 'id' => $id, 'status' => StaffInvitation::SENT]
        );
    }

    /**
     * Uses the link up. Of two requests with the same link only one gets true.
     */
    public function claim(int $id, string $tokenHash): bool
    {
        return $this->database->run(
            'UPDATE `#__cbx_staff_invitation` SET `token_hash` = NULL, `status` = :accepted, `accepted_at` = :now WHERE `id` = :id AND `token_hash` = :hash AND `status` = :sent',
            ['accepted' => StaffInvitation::ACCEPTED, 'now' => $this->now(), 'id' => $id, 'hash' => $tokenHash, 'sent' => StaffInvitation::SENT]
        ) === 1;
    }

    /** Gives the link back when what came after claim() did not work */
    public function release(int $id, string $tokenHash): void
    {
        $this->database->run(
            'UPDATE `#__cbx_staff_invitation` SET `token_hash` = :hash, `status` = :sent, `accepted_at` = NULL WHERE `id` = :id AND `status` = :accepted',
            ['hash' => $tokenHash, 'sent' => StaffInvitation::SENT, 'id' => $id, 'accepted' => StaffInvitation::ACCEPTED]
        );
    }

    public function withdraw(int $id): void
    {
        $this->database->run(
            'UPDATE `#__cbx_staff_invitation` SET `token_hash` = NULL, `status` = :withdrawn, `withdrawn_at` = :now WHERE `id` = :id AND `status` = :sent',
            ['withdrawn' => StaffInvitation::WITHDRAWN, 'now' => $this->now(), 'id' => $id, 'sent' => StaffInvitation::SENT]
        );
    }

    public function noteAccount(int $id, int $accountId): void
    {
        $this->database->run('UPDATE `#__cbx_staff_invitation` SET `account_id` = :account WHERE `id` = :id', ['account' => $accountId, 'id' => $id]);
    }

    /** Nothing went out: there is no invitation */
    public function remove(int $id): void
    {
        $this->database->run('DELETE FROM `#__cbx_staff_invitation` WHERE `id` = :id', ['id' => $id]);
    }

    /**
     * @param array<string, int|string> $values
     * @return list<StaffInvitation>
     */
    protected function find(string $where, array $values): array
    {
        return \array_map(
            fn (array $row): StaffInvitation => $this->toInvitation(new Row($row)),
            $this->database->getRows('SELECT * FROM `#__cbx_staff_invitation` WHERE ' . $where, $values)
        );
    }

    protected function toInvitation(Row $row): StaffInvitation
    {
        $roleIds = \json_decode($row->string('role_ids'), true);
        $status = $row->string('status');

        if ($status === StaffInvitation::SENT && $row->string('expires_at') < $this->now()) {
            $status = StaffInvitation::EXPIRED;
        }

        return new StaffInvitation(
            $row->int('id'),
            $row->string('email'),
            $row->string('first_name'),
            $row->string('last_name'),
            $row->string('language_tag'),
            \array_values(\array_filter(\is_array($roleIds) ? $roleIds : [], \is_string(...))),
            $row->string('note'),
            $row->int('invited_by_id'),
            $row->string('invited_by_name'),
            $status,
            $row->string('expires_at'),
            $row->string('sent_at'),
            $row->int('account_id'),
        );
    }

    protected function now(): string
    {
        return \gmdate('Y-m-d H:i:s');
    }
}
