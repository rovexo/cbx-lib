<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

/**
 * Finds a store's copies of templates that lack something the component's own have and people need: the copy is drawn, no
 * error appears, and a way out is missing or a form no longer sends what its task asks for.
 */
class IncompleteTemplates
{
    /**
     * Template => what its source has to hold, and what is missing without it.
     *
     * @var array<string, array{holds: string, missing: string}>
     */
    protected const TEMPLATES = [
        'user/loginform' => ['holds' => 'getLoginHelpHtml', 'missing' => 'at the second step of the sign-in nobody can ask for help who lost their passkey or app'],
        'commerce2guestdetails/signin_second' => ['holds' => 'getLoginHelpHtml', 'missing' => 'at the second step of the sign-in nobody can ask for help who lost their passkey or app'],
        'commerce2guestdetails/signinforms' => ['holds' => "['help']", 'missing' => 'the form that "Ask for help" belongs to'],
        'admincustomer/default' => ['holds' => "'signinreset'", 'missing' => 'the form that resets a customer\'s sign-in; an older one is refused, because it does not confirm that somebody spoke to the customer'],
        'accountsecurity/content' => ['holds' => "'backupused'", 'missing' => 'after a sign-in with a backup code nobody is asked about the old device'],
    ];

    /**
     * @return list<array{template: string, missing: string, file: string}>
     */
    public function find(string $customizationDir): array
    {
        $found = [];

        foreach (self::TEMPLATES as $template => $needed) {
            $file = $customizationDir . '/templates/' . $template . '.php';

            if (\is_file($file) && !\str_contains((string) \file_get_contents($file), $needed['holds'])) {
                $found[] = ['template' => $template, 'missing' => $needed['missing'], 'file' => $file];
            }
        }

        return $found;
    }
}
