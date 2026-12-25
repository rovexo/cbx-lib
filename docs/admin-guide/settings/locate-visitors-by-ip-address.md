---
sidebar_position: 8
sidebar_label: Locate visitors by IP address
description: Choose a geolocation service - MaxMind, IPinfo, IP2Location.io or Cloudflare - set it up in its portal and connect it to your store.
---

# Locate visitors by IP address

> **Audience:** store admins · **Scope:** the section IP Geolocation tracking, and the account at each service · **Last reviewed:** 2026-12-24

> **Available from CBX 4.1.0.** CBX 4.0.x has MaxMind only.

**What this does** — The store guesses from the IP address where a visitor is. The cart then counts tax for that
country, and a new address in the checkout starts with it, in countries with states also with the state. It is only a
first guess: the customer can always change it.

## Choose a service

| Service | Knows | Cost | Your visitors' IP addresses |
|---|---|---|---|
| **MaxMind – database file on this server** | country, state, city, postal code | GeoLite2 is free, GeoIP2 is paid and more accurate | stay on your server |
| **MaxMind – web service** | country, state, city, postal code | GeoLite is free with a daily limit, GeoIP is paid | go to MaxMind |
| **IPinfo** | Lite: the country. Core and higher: also state, city, postal code | Lite is free, the others are paid | go to IPinfo |
| **IP2Location.io** | country, state, city, postal code | a free plan with a monthly limit, and paid plans | go to IP2Location.io |
| **Cloudflare – for websites served through it** | country, or also state, city, postal code | no separate account | Cloudflare sees them anyway, as it serves your website |

**Not sure?** Take the **MaxMind database file**. It has no limit, nobody waits for another server, and no
visitor's address leaves yours. If your website already runs through Cloudflare, take **Cloudflare**: there
is nothing to keep up to date.

How exact it is depends on the connection. The country is mostly right; the city is often that of the
internet provider, and with mobile networks and VPNs it can be far off.

### Try a service for free

| Service | Free account | What you can test with it |
|---|---|---|
| **MaxMind GeoLite** | [Sign up for GeoLite](https://www.maxmind.com/en/geolite2/signup) | database file (30 downloads per day) and web service (1,000 lookups per day), down to the city |
| **MaxMind GeoIP** | [Ask for a trial](https://www.maxmind.com/en/request-service-trial?service_geoip=1) | the paid web service |
| **IPinfo Lite** | [Sign up](https://ipinfo.io/signup), no credit card | the country only. IPinfo names no trial for Core |
| **IP2Location.io** | [Sign up](https://www.ip2location.io/sign-up) | everything the store uses, 50,000 lookups per month |
| **Cloudflare** | [Sign up](https://dash.cloudflare.com/sign-up) | only with a domain that Cloudflare serves; the country is in the free plan |

## Switch it on

1. Open **Settings** and the section **IP Geolocation tracking**.
2. Set **Enable IP Geolocation tracking** to **Yes**.
3. Choose the **Geolocation service**. Below it, the settings of this service appear.
4. Fill them in as described for your service below.
5. At **Try it**, press **Look it up**. You see the place the service gives, or what is wrong.
6. Press **Save**.

![Settings > IP Geolocation tracking, with MaxMind's database file chosen](./img/settings-geolocation.webp)

You can try another service at any time. The keys you saved for the first one are kept.

## MaxMind database file

You need a file from MaxMind. The free one is called **GeoLite2 City**.

### Get an account and a licence key

1. Sign up at [maxmind.com](https://www.maxmind.com/en/create-account). MaxMind sends an e-mail with a link to set your
   password.
2. For the free data, sign in and press **Sign up for GeoLite** in the account summary. Answer the questions and accept the
   licence. Without this step the key opens nothing.
3. Note the **account ID**, the number at the top of the menu.
4. Open **Manage License Keys** and press **Generate new license key**. Only an admin user of the MaxMind
   account can do this.
5. Give the key a name, for example the name of your store, and confirm.
6. Copy the key at once. MaxMind shows it only this one time. If you lose it, make a new one.
7. Wait up to five minutes. Until then MaxMind refuses a new key.

### Let the store download the file

1. In the Settings, enter the **MaxMind account ID** and the **MaxMind licence key**.
2. Choose the **Database to download**: **GeoLite2 City** for the free data, or the GeoIP2 database you bought.
3. Press **Download from MaxMind**. The file is about 60 MB, so this can take a few minutes.
4. The line under **Database file** shows the new file and its date. It is used at once.
5. Press **Save**, so that the account ID and key are there the next time.

### Or upload the file yourself

You do not need to enter the account ID and key for this.

1. In your MaxMind account, open the page with the database downloads and download **GeoLite2 City**. Take the
   file ending in **.tar.gz**, not the one called **CSV**.
2. In the Settings, press **Upload a file** and choose it. You do not have to unpack it; the unpacked **.mmdb** file works as well.
3. Wait until **The new database is in use** appears. It is sent in pieces, so the size limit of your web server does not matter.

A wrong or damaged file is refused, and the one you had stays in use.

### Keep the file current

Addresses change hands all the time. The Settings show a warning when the file is **older than 30 days**. Press
**Download from MaxMind** again, or upload a new file. The store does not do this on its own.

MaxMind's licence for GeoLite2 asks you to delete an old version within 30 days after a new one is out. The store
keeps only one file, so replacing it is enough.

## MaxMind web service

1. Get an account and a licence key as described [above](#get-an-account-and-a-licence-key).
2. In the Settings, choose **MaxMind – web service**.
3. At **Web service**, choose what your account is for: **GeoIP City** (paid) or **GeoLite City** (free, limited per day).
4. Enter the **MaxMind account ID** and the **MaxMind licence key**.
5. Press **Look it up**, then **Save**.

The free GeoLite service answers 1,000 lookups per day. A store with more visitors should take the database file.

## IPinfo

1. Sign up at [ipinfo.io](https://ipinfo.io/signup).
2. In the dashboard, open **Token** and copy your access token.
3. In the Settings, choose **IPinfo** and **Your IPinfo plan**: **Lite** for the free plan, **Core or higher** for a paid one.
4. Paste the **Access token**.
5. Press **Look it up**, then **Save**.

The free Lite plan gives the country only, without a limit on lookups. If you choose **Core or higher** while your account is on
Lite, IPinfo refuses the lookup.

## IP2Location.io

1. Sign up at [ip2location.io](https://www.ip2location.io/sign-up). The free plan is enough to start.
2. In the dashboard, copy your **API key**.
3. In the Settings, choose **IP2Location.io** and paste the **API key**.
4. Press **Look it up**, then **Save**.

The free plan includes 50,000 lookups per month and asks for a **visible link to IP2Location.io** on your website. Paid plans
do not need the link.

## Cloudflare

This works only if your website is served through Cloudflare. No key is needed.

1. Sign in to Cloudflare and choose your domain.
2. Under **Network**, switch on **IP Geolocation**. The store then knows the country.
3. For state, city and postal code, also switch on the Managed Transform **Add visitor location headers**. It is
   under **Rules → Settings**, in the tab **Managed Transforms**.
4. In the Settings, choose **Cloudflare**, press **Look it up**, then **Save**.

**Look it up** shows where you are yourself: Cloudflare only tells where the person opening the page is. It works only if you
opened the back office through the address Cloudflare serves.

## Privacy and what the services ask of you

- **The web services get the IP address of your visitors.** That is personal data in the EU. Name the service in your privacy
  policy, and check whether you need a data processing agreement with it. With the database file and Cloudflare, the
  store passes no address on.
- **The place is asked for once per visit** and kept with the visit.
- **GeoLite needs a mention.** MaxMind asks for this sentence on your website, for example in the imprint: *This
  product includes GeoLite Data created by MaxMind, available from https://www.maxmind.com.*
- **Check whether the free GeoLite fits your store.** MaxMind's licence allows it for your own business purposes, but the account
  page calls it free for open source and personal use and offers a commercial licence. It does not recommend the free City
  data for commercial use. If in doubt, ask MaxMind.
- **GeoLite may not be used to identify a person, household or street address.** The store does not do that.

Prices, limits and terms are those of December 2026. Check them at the service before you decide.

## Troubleshooting

| You see | What to do |
|---|---|
| **The service refused the access data** | Copy the key again, without spaces. A new MaxMind key works after up to five minutes. At IPinfo, check that the plan in the Settings is the one you have. At MaxMind, check that the web service you chose is the one your account is for. |
| **The lookups of your plan are used up for now** | Wait for the next day or month, take a bigger plan, or change to the database file. |
| **The service could not be reached** | Your web server may not call other servers. Ask your host to allow it. The MaxMind download also needs the storage server MaxMind forwards to, at *r2.cloudflarestorage.com*. |
| **The service works, but does not know where this address is** | Nothing is wrong. Some addresses have no known place. Try 8.8.8.8. |
| **This request came without Cloudflare's location headers** | Switch on IP Geolocation in Cloudflare, and open the back office through your public address. |
| **This is no MaxMind database** | You chose the CSV file or an incomplete download. Take the *.tar.gz* or *.mmdb* file. |
| **The last lookup failed** | A visitor's lookup went wrong, with the reason and time. Press **Look it up** to see whether it still happens. |

While a service does not answer, the store goes on without it: visitors choose their country themselves. It asks the
service again after five minutes.

## Good to know

- City and postal code are not filled in in the checkout, because they are too often those of the internet provider. The
  classic checkout does fill them in.
- The **dealer locator** starts in the visitor's country. With the MaxMind database file or Cloudflare it does so even while
  **Enable IP Geolocation tracking** is off, as no address leaves your server.
- On **Magento** stores this section does not show.
- For developers: [add a service of your own](../../customization/com_configbox_geolocation_providers.md).
