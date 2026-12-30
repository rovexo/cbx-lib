<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxSecretRotation;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Console\WrongInput;

/**
 * Encrypts the stored credentials again after the site's secret changed.
 */
class SecretsRotateCommand extends Command
{
    /** The environment variable with the old secret */
    public const VARIABLE = 'CBX_OLD_SITE_SECRET';

    public static function describe(): Description
    {
        return Description::of('configbox:secrets:rotate', 'Re-encrypt the stored payment and part-source credentials after the site secret changed')
            ->flag('dry-run', 'Check that every stored credential opens with the old secret and count them; change nothing.')
            ->needs('system:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
CBX encrypts the credentials it stores (payment method keys, part-source passwords, ...) with a key derived from the site secret:

  Joomla     <comment>$secret</comment> in configuration.php
  WordPress  <comment>AUTH_KEY</comment> in wp-config.php
  Magento    <comment>crypt/key</comment> in app/etc/env.php

When you change that secret, every stored credential has to be encrypted again with the new one, or it reads as empty.

  1. Note the current secret, then change it.
  2. Run this command and give it the OLD secret:

  <info>CBX_OLD_SITE_SECRET='old secret' %command.full_name% --dry-run</info>
  <info>CBX_OLD_SITE_SECRET='old secret' %command.full_name%</info>

  or type it when asked (it is not shown), or pipe it in:

  <info>%command.full_name% < old-secret.txt</info>

Every value is checked first; when one opens with neither the old nor the current secret nothing is written. Values already on the current secret are left alone, so a second run is harmless.

What cannot be carried over: sign-in backup codes are kept as hashes made with the secret - they stop working and people make new ones. Passkeys keep working.

Exit codes:
  <info>0</info>  re-encrypted (with --dry-run: everything can be)
  <info>1</info>  no old secret given, the old secret is the current one, or a value opens with neither
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $isDryRun = $input->isOn('dry-run');
        $output->title('CBX — Re-encrypt stored credentials' . ($isDryRun ? ' (dry run)' : ''));

        $result = ConfigboxSecretRotation::rotate($this->getOldSecret($input, $output), $isDryRun);

        foreach ($result['columns'] as $column => $count) {
            $output->text($column . ': ' . $count);
        }

        if ($result['current'] > 0) {
            $output->text($result['current'] . ' value(s) are on the current secret already and stay as they are.');
        }

        if (!$result['ok']) {
            foreach ($result['problems'] as $problem) {
                $output->error($problem);
            }

            if ($result['failed'] > 0) {
                $output->error('Nothing was changed.');
            }

            return self::FAILED;
        }

        if ($result['rotated'] === 0) {
            $output->success('No credential is encrypted with the old secret - nothing to do.');

            return self::DONE;
        }

        $output->success($result['rotated'] . ($isDryRun
            ? ' stored credential(s) open with the old secret and would be re-encrypted. Nothing was changed.'
            : ' stored credential(s) re-encrypted with the current site secret.'));
        $output->note('Sign-in backup codes were made with the old secret and no longer work - people who use them make new ones in their account.');

        return self::DONE;
    }

    /**
     * @throws WrongInput When there is none
     */
    protected function getOldSecret(Input $input, Output $output): string
    {
        $secret = (string) \getenv(self::VARIABLE);

        if ($secret === '' && $input->isInteractive() && \function_exists('posix_isatty') && @\posix_isatty(STDIN)) {
            $secret = $output->askHidden('The site secret BEFORE the change');
        } elseif ($secret === '') {
            $secret = (string) \stream_get_contents(STDIN);
        }

        // The end of the line only: a secret may begin or end with a space (the keys of WordPress can)
        $secret = \rtrim($secret, "\r\n");

        if ($secret === '') {
            throw new WrongInput('No old secret given. Set ' . self::VARIABLE . ' or pass it on standard input.');
        }

        return $secret;
    }
}
