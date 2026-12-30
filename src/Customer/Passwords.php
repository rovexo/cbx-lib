<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use ConfigboxPasswordSetup;
use ConfigboxSignInLockout;
use KenedoPlatform;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * A customer's password: changing it (the host's account has the password; the customer's record keeps a copy of
 * the hash where the host hands one out), and making one up.
 */
class Passwords
{
    /** The kinds of characters a made-up password has at least one of each of */
    protected const CHARACTER_CLASSES = ['abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', '0123456789'];

    public function __construct(protected CustomerErrors $errors)
    {
    }

    /**
     * Changes the password of a customer's host account and of their record.
     *
     * The host gives no way to hash a password: the account is stored first, then the hash is read from it. Where
     * the customer's record cannot be written, the account gets its old hash back.
     *
     * @return bool False when it could not be changed; CustomerErrors::getMessage() says so in the customer's words
     */
    #[LegacyName('ConfigboxUserHelper::changeUserPassword')]
    public function change(int $customerId, string $newPassword): bool
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT `platform_user_id` FROM `#__cbx_users` WHERE `id` = ' . $customerId);
        $hostAccountId = $db->loadResult();

        if (!$hostAccountId) {
            KLog::log('Could not change the password for customer with ID "' . $customerId . '". The customer account is not connected to a platform account.', 'error');
            $this->errors->setMessage($this->getFailureMessage());

            return false;
        }

        $platform = KenedoPlatform::p();

        // Keep a copy of the old password for later
        $oldPassword = $platform->getUserPasswordEncoded($hostAccountId);

        if ($platform->changeUserPassword($hostAccountId, $newPassword) == false) {
            $this->errors->setMessage($this->getFailureMessage());

            return false;
        }

        // Now get the password
        $password = ConfigboxPasswordSetup::hostSetsPassword() ? '' : $platform->getUserPasswordEncoded($hostAccountId);

        $db->setQuery("UPDATE `#__cbx_users` SET `password` = '" . $db->getEscaped($password) . "' WHERE `id` = " . $customerId);

        if ($db->query()) {
            // A new password ends a lock after wrong passwords (ConfigboxSignInLockout).
            ConfigboxSignInLockout::clearForPlatformUser($hostAccountId, 'password');

            return true;
        }

        // Change back the password to avoid out-of-sync issues
        $platform->changeUserPassword($hostAccountId, $oldPassword);
        $this->errors->setMessage($this->getFailureMessage());

        return false;
    }

    /**
     * A password of letters and digits (a verification code uses this too, it goes into links and e-mails), with at
     * least one lower case letter, one capital and one digit: host password rules ask for kinds of characters -
     * Magento for three - and 8 characters drawn freely missed a digit about one time in four.
     *
     * @param int $length At least three characters are made
     */
    #[LegacyName('ConfigboxUserHelper::getPassword')]
    public function generate(int $length): string
    {
        $all = \implode('', self::CHARACTER_CLASSES);
        $length = \max($length, \count(self::CHARACTER_CLASSES));

        $characters = [];

        foreach (self::CHARACTER_CLASSES as $class) {
            $characters[] = $class[\random_int(0, \strlen($class) - 1)];
        }

        while (\count($characters) < $length) {
            $characters[] = $all[\random_int(0, \strlen($all) - 1)];
        }

        // Shuffle with the same generator, so the kinds are not always at the front.
        for ($i = \count($characters) - 1; $i > 0; $i--) {
            $j = \random_int(0, $i);
            $swap = $characters[$i];
            $characters[$i] = $characters[$j];
            $characters[$j] = $swap;
        }

        return \implode('', $characters);
    }

    protected function getFailureMessage(): string
    {
        return KText::_('We could not change your password because of a system error. Please contact us to solve this issue.');
    }
}
