---
sidebar_label: Protect the private folders
sidebar_position: 11
description: Two folders of CBX hold files only the store may read. How the dashboard checks that visitors cannot open them, and the web server rule for nginx, Caddy, IIS and Apache.
---

# Protect the private folders

> **Audience:** store owners and whoever administers the web server · **Scope:** the web server rule
> that keeps CBX's private files private · **Last reviewed:** 2026-12-21

CBX keeps its files in two data folders below your website's public folder. Each has a `public`
part - product images, logos, everything visitors are meant to see - and a `private` part:

- **customer data / private** - the store's documents for customers: invoices, credit notes,
  quotations;
- **store data / private** - the store's own files: settings, uploads, cached data.

Nobody but CBX should read the private parts. CBX hands those files out itself, after checking who
asks, so the web server must never serve them directly.

| Host | Customer data, private | Store data, private |
|---|---|---|
| Joomla | `/components/com_configbox/data/customer/private/` | `/components/com_configbox/data/store/private/` |
| WordPress | `/wp-content/uploads/cb-customer-data/private/` | `/wp-content/uploads/cb-store-data/private/` |
| Magento | `/media/rovexo/customer/private/` | `/media/rovexo/store/private/` |

The addresses are from the website's root. On Magento they are below `pub/` on disk, and below `/pub/`
in the address when the web server's root is the Magento folder instead of `pub`. On WordPress, a site
that moved its uploads folder has the folders there.

**On Laravel there is nothing to do.** The private folders are in the application's `storage` folder,
which no web server serves; only the public halves are linked into `public`. The rest of this page is
for Joomla, WordPress and Magento.

**On Symfony there is nothing to do either.** The data folder is beside the application's `public` folder,
not in it; only the public halves are linked into `public`.

## How CBX tells you

CBX puts a small test file into each private folder (its name starts with `cbx-access-check-`; leave
it there) and asks your own website for it, the way a visitor would. The result is kept for 12 hours.

- When the test file can be downloaded, the **dashboard's Health card** warns: *Private files can be
  downloaded by anyone who knows their address*. Open it for the folders it found and press **Check
  again** once the rule below is in place.
- When the website cannot ask itself (some firewalls do not allow it), the card says the folders
  **could not be checked**. That is not an all-clear: check by hand, as under *Check it yourself*.
- On a **development address** (`localhost`, `*.test`, `*.local`, `*.ddev.site` and the like) the same
  finding is shown as information, not as a warning: development servers often serve everything.
  The live site needs the rule all the same.

When the folders are protected, the Health card shows nothing about them.

## Apache

CBX puts a `.htaccess` file into each private folder, and on Apache that is enough - as long as the
server reads `.htaccess` files and understands the rule in them. If the dashboard warns on Apache:

- the website's directory needs `AllowOverride All` (or at least `AllowOverride Limit`) in the server's
  configuration, so that `.htaccess` files are read at all;
- older installations have `deny from all` in that file, which Apache 2.4 understands only with the
  module `mod_access_compat`. Write `Require all denied` into both `.htaccess` files instead.

Or deny the folders in the server's configuration, which works whatever `.htaccess` says (Joomla paths
shown; use your host's paths from the table above, as they are on disk):

```apache
<Directory "/path/to/your/website/components/com_configbox/data/customer/private">
    Require all denied
</Directory>
<Directory "/path/to/your/website/components/com_configbox/data/store/private">
    Require all denied
</Directory>
```

## nginx

nginx ignores `.htaccess` files. Add a rule per folder to the site's `server { ... }` block and reload
nginx. Use the `^~` prefix form, exactly as below: a location with `^~` wins over the regular
expression locations that most configurations have for images, scripts and styles. Without `^~`, such
a location (for example `location ~* \.(jpg|png|pdf|js|css)$`) still serves the files.

**Joomla:**

```nginx
location ^~ /components/com_configbox/data/customer/private/ { deny all; }
location ^~ /components/com_configbox/data/store/private/ { deny all; }
```

**WordPress:**

```nginx
location ^~ /wp-content/uploads/cb-customer-data/private/ { deny all; }
location ^~ /wp-content/uploads/cb-store-data/private/ { deny all; }
```

**Magento** (web server root is `pub`):

```nginx
location ^~ /media/rovexo/customer/private/ { deny all; }
location ^~ /media/rovexo/store/private/ { deny all; }
```

Put the rules above Magento's own `location /media/` block from its `nginx.conf.sample`. If your site
is installed in a subfolder, put the subfolder in front of each path.

## Caddy

Caddy ignores `.htaccess` files too. In the site's block of the Caddyfile (Joomla paths shown; use
your host's paths from the table above):

```caddy
@cbxPrivate path /components/com_configbox/data/customer/private/* /components/com_configbox/data/store/private/*
respond @cbxPrivate 403
```

## IIS

IIS ignores `.htaccess` files too. In the site's `web.config`, inside `<system.webServer>` (Joomla paths
shown; use your host's paths from the table above):

```xml
<security>
  <requestFiltering>
    <denyUrlSequences>
      <add sequence="/components/com_configbox/data/customer/private/" />
      <add sequence="/components/com_configbox/data/store/private/" />
    </denyUrlSequences>
  </requestFiltering>
</security>
```

IIS then answers *404 Not Found* for everything in the two folders.

## Check it yourself

Open the address of a private folder's test file in a private browser window - the name of the file
is in the folder on the server, and the dashboard item lists the addresses it tried. Any answer but the
file's text ("ConfigBox access check ...") is right: *403 Forbidden*, *404 Not Found* or your
website's own page. Then press **Check again** on the dashboard.

## For developers

The check is `ConfigboxPrivateFolders` (`helpers/privatefolders.php`). A store whose visitors reach the
site at another address (a CDN, a proxy in front) can point the check there - or add a folder of its
own - with the event `onConfigboxGetPrivateFolders(&$folders)`; see the customization guide's events
and observers.
