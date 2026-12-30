<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

use ConfigboxMailHelper;
use Exception;
use KenedoTimeHelper;
use KLog;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\Mailer;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientNotifications;
use Rovexo\CbxCore\Sales\Commerce\MailLinks;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * What somebody has to do about a key before a program stops working: the owner of a personal key gets one e-mail two
 * weeks before it ends, and store keys whose contact has left are named for the dashboard.
 *
 * The daily clean-up sends the e-mails. A key is marked only when its e-mail went out, so a failed one is tried again.
 */
class KeyReminders
{
    public const DAYS_BEFORE = 14;

    /** A key younger than this was made for a short time on purpose */
    protected const LEAST_AGE_DAYS = 7;

    public function __construct(
        protected Database $database,
        protected AccessCheck $access,
        protected BackOfficeAccounts $accounts,
        protected RecipientNotifications $notifications,
        protected Mailer $mailer,
        protected StoreRecords $stores,
        protected MailLinks $links,
    ) {
    }

    /**
     * @return int How many e-mails went out
     */
    public function send(): int
    {
        $now = $this->getNow();
        $sent = 0;

        $keys = $this->database->getRows('
        SELECT `id`, `name`, `expires`, `owner_account_id` FROM `#__cbx_api_tokens`
        WHERE `kind` = :kind AND `revoked` = 0 AND `end_told_at` IS NULL
            AND `expires` > :now AND `expires` <= :soon AND `created` <= :made
        ORDER BY `expires` ASC', [
            'kind' => KeyHolder::PERSONAL,
            'now' => \gmdate('Y-m-d H:i:s', $now),
            'soon' => \gmdate('Y-m-d H:i:s', $now + self::DAYS_BEFORE * 86400),
            'made' => \gmdate('Y-m-d H:i:s', $now - self::LEAST_AGE_DAYS * 86400),
        ]);

        foreach ($keys as $values) {
            $key = new Row($values);

            // Somebody who may not open CBX any more has a key that does nothing
            if (!$this->access->mayAccountOpen($key->int('owner_account_id')) || !$this->tell($key)) {
                continue;
            }

            $this->database->run('UPDATE `#__cbx_api_tokens` SET `end_told_at` = :now WHERE `id` = :id', ['now' => \gmdate('Y-m-d H:i:s', $now), 'id' => $key->int('id')]);
            $sent++;
        }

        return $sent;
    }

    /**
     * @return list<Row> The store's working keys nobody can be asked about: id, name
     */
    public function getWithoutContact(): array
    {
        $keys = $this->database->getRows('
        SELECT `id`, `name`, `contact_account_id` FROM `#__cbx_api_tokens`
        WHERE `kind` = :kind AND `revoked` = 0 AND (`expires` IS NULL OR `expires` > :now)
        ORDER BY `name` ASC, `id` ASC', ['kind' => KeyHolder::STORE, 'now' => \gmdate('Y-m-d H:i:s', $this->getNow())]);

        $without = [];

        foreach ($keys as $values) {
            $key = new Row($values);
            $contact = $key->int('contact_account_id');

            if ($contact === 0 || !$this->access->mayAccountOpen($contact)) {
                $without[] = $key;
            }
        }

        return $without;
    }

    protected function tell(Row $key): bool
    {
        $recipient = $this->accounts->getRecipient($key->int('owner_account_id'));

        if ($recipient === null || (new Row(\get_object_vars($recipient)))->raw('email') === '') {
            return false;
        }

        return $this->notifications->notify('key_ends', fn (object $recipient): bool => $this->mail($key, (new Row(\get_object_vars($recipient)))->string('email')), [$recipient]) > 0;
    }

    /**
     * Runs with the recipient's language and time zone.
     */
    protected function mail(Row $key, string $to): bool
    {
        $day = (string) KenedoTimeHelper::getFormattedOnly($key->string('expires'), 'date');
        $url = $this->links->getBackOfficeUrl('index.php?option=com_configbox&controller=adminmykeys');

        $lines = [
            \sprintf(KText::_('KEY_ENDS_MAIL_INTRO', 'Your key "%1$s" ends on %2$s. Programs that use it stop working then.'), $key->string('name'), $day),
            '',
            KText::_('KEY_ENDS_MAIL_WHAT', 'If you still need it, make a new personal key under Keys and enter it in the program.'),
        ];

        if ($url !== '') {
            $lines[] = $url;
        }

        $store = Row::of($this->stores->get());
        $from = ($store !== null) ? $store->string('shopemailsales') : '';
        $fromName = ($store !== null) ? $store->string('shopname') : '';
        $from = ($from !== '') ? $from : $this->mailer->getMailerFromEmail();

        if ($from === '') {
            KLog::log('This site has no sender address, so the e-mail about key #' . $key->int('id') . ' ending was not sent.', 'error');

            return false;
        }

        try {
            return $this->mailer->sendEmail(
                $from,
                ($fromName !== '') ? $fromName : $this->mailer->getMailerFromName(),
                $to,
                \sprintf(KText::_('KEY_ENDS_MAIL_SUBJECT', 'Your key "%1$s" ends on %2$s'), $key->string('name'), $day),
                $this->frame(\implode("\n", $lines)),
                true
            );
        } catch (Exception $e) {
            KLog::log('The e-mail about key #' . $key->int('id') . ' ending failed: ' . $e->getMessage(), 'error');

            return false;
        }
    }

    protected function frame(string $text): string
    {
        return (string) ConfigboxMailHelper::frameText($text);
    }

    protected function getNow(): int
    {
        return \time();
    }
}
