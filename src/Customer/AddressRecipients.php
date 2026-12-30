<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KText;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\HostUsers;

/**
 * Who an address is for. An address without a recipient goes to the person who orders: their account has the name.
 * Somebody whose account has none (WordPress asks for no name) says it with the address - a person or a company,
 * either is enough.
 */
class AddressRecipients
{
    public function __construct(
        protected HostUsers $hostUsers,
        protected Customers $customers,
        protected Database $database
    ) {
    }

    /**
     * Whether the person who is signed in has to name a recipient. A visitor gives their name with their details.
     */
    public function isNeeded(): bool
    {
        return $this->hostUsers->isLoggedIn() && !$this->hasAccountName();
    }

    /**
     * @param array<array-key, mixed> $address recipient_name, organization
     * @return bool Whether the address lacks a recipient it needs
     */
    public function isMissing(array $address): bool
    {
        $address = new Row($address);

        return \trim($address->string('recipient_name')) === ''
            && \trim($address->string('organization')) === ''
            && $this->isNeeded();
    }

    /**
     * The same for an address of the address book.
     */
    public function isMissingIn(int $addressId): bool
    {
        $address = $this->database->getRow(
            'SELECT `recipient_name`, `organization` FROM `#__cbx_address` WHERE `id` = :id',
            ['id' => $addressId]
        );

        return $address !== null && $this->isMissing($address);
    }

    /**
     * What a form says at the recipient's field.
     */
    public function getFieldMessage(): string
    {
        return (string) KText::_('COMMERCE2_FIELD_RECIPIENT_MISSING', 'Enter the name of the recipient or a company.');
    }

    /**
     * What the checkout says about a chosen address of the address book.
     */
    public function getChosenAddressMessage(): string
    {
        return (string) KText::_(
            'COMMERCE2_CHECKOUT_ADDRESS_NAMELESS',
            'The address you chose names neither a person nor a company. Please choose another address or enter a new one.'
        );
    }

    /**
     * The customer's name as the store has it, else as the host has it. A host that keeps first and last name apart
     * says so (HostUsers::getUserProfile()): what it shows for somebody without them is often the login.
     */
    protected function hasAccountName(): bool
    {
        $customer = Row::of($this->customers->get());

        if ($customer !== null && \trim($customer->string('billing_first_name') . $customer->string('billing_last_name')) !== '') {
            return true;
        }

        $profile = $this->hostUsers->getUserProfile();
        $name = ($profile === null) ? $this->hostUsers->getUserFullName() : $profile['first_name'] . $profile['last_name'];

        return \trim($name) !== '';
    }
}
