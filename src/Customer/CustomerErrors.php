<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What went wrong with a customer's account in this request, in words for the customer: a registration the host
 * refused, a password that could not be changed, a sign-in with the wrong password.
 *
 * Two things are kept, as the class from before the namespaces had them: the list (add(), getAll(), getLast()) and
 * the one message of the last action (setMessage(), getMessage()), which an action sets without adding to the list.
 * add() sets both.
 */
class CustomerErrors
{
    /** @var list<string> */
    protected array $messages = [];

    /** The message of the last action; null before any action said one */
    protected ?string $message = null;

    #[LegacyName('ConfigboxUserHelper::addError')]
    public function add(string $message): void
    {
        $this->messages[] = $message;
        $this->message = $message;
    }

    /**
     * @param list<string> $messages Nothing happens for none
     */
    #[LegacyName('ConfigboxUserHelper::addErrors')]
    public function addAll(array $messages): void
    {
        if ($messages === []) {
            return;
        }

        $this->messages = \array_merge($this->messages, $messages);
        $this->message = $messages[\count($messages) - 1];
    }

    /**
     * Empties the list; the message of the last action is '' afterwards.
     */
    #[LegacyName('ConfigboxUserHelper::resetErrors')]
    public function forget(): void
    {
        $this->messages = [];
        $this->message = '';
    }

    /**
     * @return list<string>
     */
    #[LegacyName('ConfigboxUserHelper::getErrors')]
    public function getAll(): array
    {
        return $this->messages;
    }

    /**
     * @return string The last message of the list, '' for an empty list
     */
    #[LegacyName('ConfigboxUserHelper::getError')]
    public function getLast(): string
    {
        return ($this->messages !== []) ? $this->messages[\count($this->messages) - 1] : '';
    }

    /**
     * The message of the last action, without adding it to the list.
     *
     * @param string|null $message Null: the action has not said anything
     */
    public function setMessage(?string $message): void
    {
        $this->message = $message;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }
}
