<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database;

use mysqli;
use Rovexo\CbxCore\Framework\Platform\DatabaseCredentials;
use Rovexo\CbxCore\Framework\Platform\DatabaseTls;

/**
 * Opens a connection to the database that is encrypted, or none.
 */
class EncryptedLink
{
    /**
     * @return mysqli|false false when there is no connection: mysqli_connect_error() has the reason. Where the host has
     *                      mysqli throw, it throws
     */
    public function open(DatabaseCredentials $credentials, DatabaseTls $tls): mysqli|false
    {
        $link = new mysqli();
        [$caFile, $caFolder] = $this->getTrusted($tls);

        // PHP checks the server's certificate only when it is told whose signature to trust. Without that it encrypts and
        // says nothing, whatever the options are
        $link->options(\MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, $tls->verify ? 1 : 0);
        $link->ssl_set($tls->keyFile, $tls->certificateFile, $caFile, $caFolder, null);

        $connected = $link->real_connect(
            $credentials->hostname,
            $credentials->username,
            $credentials->password,
            $credentials->database,
            $credentials->port,
            $credentials->socket,
            $tls->verify ? \MYSQLI_CLIENT_SSL : \MYSQLI_CLIENT_SSL | \MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT,
        );

        return $connected ? $link : false;
    }

    /**
     * @return array{string|null, string|null} The file and the folder with the certificates that are trusted
     */
    protected function getTrusted(DatabaseTls $tls): array
    {
        if ($tls->caFile !== null || !$tls->verify) {
            return [$tls->caFile, null];
        }

        $places = $this->getSystemPlaces();

        foreach ($places['files'] as $file) {
            if ($file !== '' && \is_file($file)) {
                return [$file, null];
            }
        }

        foreach ($places['folders'] as $folder) {
            if ($folder !== '' && \is_dir($folder)) {
                return [null, $folder];
            }
        }

        // Named although it is not there: the connection fails, where without a name it would go unchecked
        return [$places['files'][\count($places['files']) - 1] ?: '/no-certificates-found', null];
    }

    /**
     * @return array{files: non-empty-list<string>, folders: non-empty-list<string>} Where PHP and the system keep the certificates they trust, the first to look in first
     */
    protected function getSystemPlaces(): array
    {
        $places = \openssl_get_cert_locations();
        $files = [(string) $places['ini_cafile'], (string) \getenv($places['default_cert_file_env']), $places['default_cert_file']];
        $folders = [(string) $places['ini_capath'], (string) \getenv($places['default_cert_dir_env']), $places['default_cert_dir']];

        return ['files' => $files, 'folders' => $folders];
    }
}
