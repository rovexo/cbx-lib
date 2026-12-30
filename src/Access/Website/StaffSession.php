<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Website;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * What the visitor's session knows about somebody of the staff who signs in on the website.
 *
 * Two states: `waiting` (the password was right, the second step is missing) for WAITING_SECONDS, and `in` for as long as
 * they do something at least every IDLE_SECONDS.
 */
class StaffSession
{
    public const IDLE_SECONDS = 1800;
    public const WAITING_SECONDS = 600;

    protected const CONTEXT = 'com_configbox';
    protected const KEY = 'staff_on_website';
    protected const WAITING = 'waiting';
    protected const IN = 'in';
    protected const ENDED = 'ended';

    public function __construct(protected Session $session)
    {
    }

    public function wait(int $userId, string $mark): void
    {
        $this->renew();
        $this->write(self::WAITING, $userId, $mark);
    }

    /**
     * @param string $mark BackOfficeSignIn::getBackOfficeUserMark(): another one ends the session
     */
    public function enter(int $userId, string $mark): void
    {
        $this->renew();
        $this->write(self::IN, $userId, $mark);
    }

    public function leave(): void
    {
        $this->session->delete(self::KEY, self::CONTEXT);
    }

    /**
     * @return array{userId: int, mark: string}|null
     */
    public function getWaiting(): ?array
    {
        return $this->read(self::WAITING, self::WAITING_SECONDS);
    }

    /**
     * @return array{userId: int, mark: string}|null
     */
    public function getSignedIn(): ?array
    {
        return $this->read(self::IN, self::IDLE_SECONDS);
    }

    /**
     * The person did something: the time without activity starts anew.
     */
    public function touch(): void
    {
        $state = $this->getState();
        $state['since'] = $this->now();
        $this->session->set(self::KEY, $state, self::CONTEXT);
    }

    /**
     * Ends the sign-in by itself; the next page says so.
     */
    public function expire(): void
    {
        $this->write(self::ENDED, 0, '');
    }

    public function hasEnded(): bool
    {
        return (new Row($this->getState()))->string('state') === self::ENDED;
    }

    /**
     * @return int How many wrong answers the second step has taken now
     */
    public function countWrongTry(): int
    {
        $state = $this->getState();
        $state['tries'] = (new Row($state))->int('tries') + 1;
        $this->session->set(self::KEY, $state, self::CONTEXT);

        return $state['tries'];
    }

    public function keepChallenge(string $challenge): void
    {
        $this->session->set(self::KEY, ['challenge' => $challenge] + $this->getState(), self::CONTEXT);
    }

    /**
     * @return string The challenge of the security key, once: an answer cannot be sent a second time
     */
    public function takeChallenge(): string
    {
        $state = $this->getState();
        $this->session->set(self::KEY, ['challenge' => ''] + $state, self::CONTEXT);

        return (new Row($state))->string('challenge');
    }

    /**
     * @return array{userId: int, mark: string}|null
     */
    protected function read(string $kind, int $seconds): ?array
    {
        $state = new Row($this->getState());

        if ($state->string('state') !== $kind || $state->int('userId') === 0) {
            return null;
        }

        if ($state->int('since') + $seconds < $this->now()) {
            $this->expire();

            return null;
        }

        return ['userId' => $state->int('userId'), 'mark' => $state->string('mark')];
    }

    protected function write(string $kind, int $userId, string $mark): void
    {
        $this->session->set(self::KEY, ['state' => $kind, 'userId' => $userId, 'mark' => $mark, 'since' => $this->now(), 'tries' => 0, 'challenge' => ''], self::CONTEXT);
    }

    /**
     * The session goes on under a new name, with everything it holds (the cart of a visitor too).
     */
    protected function renew(): void
    {
        $values = $this->session->getAll();
        $this->session->terminate();

        foreach ($values as $context => $entries) {
            foreach (\is_array($entries) ? $entries : [] as $key => $value) {
                $this->session->set((string) $key, $value, (string) $context);
            }
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function getState(): array
    {
        $state = $this->session->get(self::KEY, null, self::CONTEXT);

        return \is_array($state) ? $state : [];
    }

    protected function now(): int
    {
        return \time();
    }
}
