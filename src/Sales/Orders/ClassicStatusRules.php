<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Orders;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Which statuses of an order of the classic checkout say something about its payment. Setting one of those by hand
 * needs Payments on Manage, as marking an order of Commerce paid does; the way of the goods belongs to the orders.
 *
 * Asked where a person or an assistant sets the status. What a payment provider reports goes to the model directly.
 *
 * A store with statuses of its own answers `onConfigBoxGetStatusCodeForType` or replaces this class with
 * `CbxCustom\Sales\Orders\ClassicStatusRules`.
 */
class ClassicStatusRules
{
    public const PERMISSION = 'payments:manage';

    /** The kinds of status that say what was paid, with the number they have when no observer answers */
    protected const PAYMENT = ['paid' => 3, 'refunded' => 7, 'incorrect amount paid' => 9, 'payed in unsupported currency' => 10];

    /** Where a paid order goes on its way, with the numbers the component gives them */
    protected const ONWARDS = ['confirmed' => 4, 'shipped' => 5, 'cancelled' => 6];

    public function __construct(protected AccessCheck $access, protected Permissions $permissions)
    {
    }

    /**
     * Whether a change says something about the payment: to paid or refunded, back to unpaid, or away from refunded.
     */
    public function isAboutPayment(int $from, int $to): bool
    {
        $payment = $this->getCodes(self::PAYMENT);

        if (\in_array($to, $payment, true)) {
            return true;
        }

        return \in_array($from, $payment, true) && ($from === $payment['refunded'] || !\in_array($to, $this->getCodes(self::ONWARDS), true));
    }

    public function maySet(int $from, int $to): bool
    {
        return $from === $to || !$this->isAboutPayment($from, $to) || $this->access->may(self::PERMISSION);
    }

    /**
     * @throws ValidationException
     */
    public function assertMaySet(int $from, int $to): void
    {
        if (!$this->maySet($from, $to)) {
            throw new ValidationException(\sprintf(
                KText::_('PERMISSION_REFUSED', 'This needs the permission %s. Ask an administrator of this site if you need it.'),
                $this->permissions->getLabel(self::PERMISSION)
            ));
        }
    }

    /**
     * @param array<string, int> $kinds
     * @return array<string, int>
     */
    protected function getCodes(array $kinds): array
    {
        foreach ($kinds as $kind => $number) {
            $code = $this->ask($kind);
            $kinds[$kind] = \is_numeric($code) ? (int) $code : $number;
        }

        return $kinds;
    }

    protected function ask(string $kind): mixed
    {
        return Observers::triggerEvent('onConfigBoxGetStatusCodeForType', [$kind], true);
    }
}
