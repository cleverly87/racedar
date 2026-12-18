# Security

racedar holds very little worth stealing: public race data, public athlete times, and no user accounts. The main risks are someone taking over the site (defacing it or using it to spread malware), spam through the forms, and losing data. This setup follows WordPress's own hardening guidance and the OWASP Top 10, in four layers.

| Layer | Who does it |
|---|---|
| Code (headers, login lockout, forms, safe links) | Built into racedar core, nothing to do |
| WordPress settings and plugins | You, once, from the checklist below |
| Hosting (Krystal) and domain (Namecheap) | You, once |
| GitHub and deploys | You, once |

**Settings → racedar → Security checklist** shows ticks and crosses for the WordPress items, so you can see at a glance what's left.

---

## 1. Already built into the code

- **Security headers** on every page: no MIME sniffing, no framing by other sites, tight referrer policy, browser features limited to location (for "races near you").
- **Content Security Policy**: only racedar's own scripts, the map tiles and YouTube embeds can load. Starts in report-only mode (see step 3.4).
- **HSTS** (always use HTTPS) as a switch in Settings, once HTTPS is proven.
- **Map library and fonts self-hosted**: the deploy copies them from npm, which checks each package's integrity hash. Visitors load nothing from Google or a CDN.
- **Dashboard file editor off**, so a stolen password can't be used to edit code. Code only changes through GitHub.
- **XML-RPC off**, an old remote-publishing interface that's a favourite brute-force target.
- **Usernames hidden** from author pages, the REST API, oEmbed and sitemaps.
- **Login lockout**: 5 wrong passwords locks that visitor out for 15 minutes, and error messages don't say whether the username exists.
- **Application passwords** only for the racedar bot account.
- **Forms**: WordPress nonces, a hidden honeypot field, 5 sends per 10 minutes per visitor, all input cleaned and all output escaped. No CAPTCHA, so no third-party tracking.
- **No IP addresses stored**. Rate limits use a salted hash that expires within minutes.
- **Outbound links** (`/go/…`) only ever go to the address saved on the race, so they can't be abused to send people to a scam site.
- **Roles**: the bot can only create draft races; race editors can't touch athletes or settings.
- **security.txt** at `/.well-known/security.txt` so people can report a problem to you.

## 2. Accounts (do first)

- [ ] **Password manager** for every login below. A unique, long password for each.
- [ ] **Two-factor login everywhere**: Krystal, Namecheap, GitHub, your email, and WordPress (step 3.1).
- [ ] **Namecheap**: turn on **Registrar Lock** for the domain so it can't be transferred away.
- [ ] The email account that receives racedar alerts is the key to everything else, so give it 2FA too.

## 3. WordPress (each install: live and staging)

### 3.1 Logins
- [ ] Your administrator username is **not** `admin`.
- [ ] Install the **Two-Factor** plugin (by the WordPress contributors). Turn on an authenticator app for every administrator and editor.
- [ ] Two administrators at most. Helpers get **Editor** or **Race editor**.

### 3.2 wp-config.php
In cPanel → File Manager, edit `wp-config.php` and add above the line `/* That's all, stop editing! */`:

```php
define( 'FORCE_SSL_ADMIN', true );
define( 'WP_DEBUG', false );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );          // from SETUP step 7
define( 'WP_AUTO_UPDATE_CORE', 'minor' );   // security releases install themselves
// Only if you put Cloudflare in front of the site (step 4.4):
// define( 'RACEDAR_BEHIND_CLOUDFLARE', true );
```

- [ ] Set `wp-config.php` permissions to **600** (File Manager → Permissions).
- [ ] Check it has unique security keys (the `AUTH_KEY` lines). Softaculous creates them. If any say `put your unique phrase here`, replace them from https://api.wordpress.org/secret-key/1.1/salt/

### 3.3 Server rules
- [ ] Add the rules in `docs/htaccess-security.txt` to the top of the site's `.htaccess`, and create `wp-content/uploads/.htaccess` from the second block. These block XML-RPC at the server, protect `wp-config.php`, stop folder listings and stop PHP running from the uploads folder.

### 3.4 Content Security Policy
- [ ] On **staging**, browse every page type (home, Find a race with the map, a race page, Pro races, Local legends, the forms) with the browser console open.
- [ ] If there are no `Content-Security-Policy` warnings, set **Settings → racedar → Content Security Policy** to **Enforce**. Then do the same on live.
- [ ] After a week of trouble-free HTTPS, tick **HSTS**.

### 3.5 Plugins
Keep plugins to a minimum: every plugin is extra code that can have holes. The full list should be:
- **Two-Factor** (logins)
- **WP Mail SMTP** (email)
- **UpdraftPlus** (off-site backups, step 4.2)

- [ ] Turn on **auto-updates** for all three (Plugins → Enable auto-updates).
- [ ] Delete unused themes (keep one default theme as a fallback) and any plugins Softaculous installed that you don't use.

## 4. Hosting (Krystal)

### 4.1 HTTPS
- [ ] cPanel → SSL/TLS Status → make sure **AutoSSL** covers the domain, `www` and the staging subdomain.

### 4.2 Backups
Krystal keeps its own backups, but keep a copy somewhere else too.
- [ ] Check in cPanel how far back Krystal's backups go, and that you can restore one.
- [ ] **UpdraftPlus**: daily database, weekly files, sent to cloud storage you own (e.g. Google Drive or Dropbox), 30 days kept.
- [ ] Every few months, restore a backup to staging to prove it works.

### 4.3 Staging stays private
- [ ] Staging: Settings → Reading → tick **Discourage search engines**.
- [ ] cPanel → **Directory Privacy** → password-protect the staging folder, so only you can see it.

### 4.4 Optional: Cloudflare (free plan)
Adds a firewall, bot filtering and protection from traffic floods. Worth doing once the site gets real traffic.
- [ ] Move the domain's DNS to Cloudflare (it replaces Namecheap DNS; the domain stays registered at Namecheap).
- [ ] SSL mode **Full (strict)**, **Always use HTTPS** on.
- [ ] Add `RACEDAR_BEHIND_CLOUDFLARE` to wp-config.php (step 3.2) so rate limits see real visitors rather than Cloudflare.

### 4.5 Uptime
- [ ] A free uptime monitor (e.g. UptimeRobot) checking the home page every 5 minutes, alerting your email.

## 5. GitHub

- [ ] Repo stays **private**.
- [ ] Settings → Code security → turn on **Secret scanning** and **Push protection** (stops passwords being committed by accident), and **Dependabot alerts**. `.github/dependabot.yml` already keeps the workflow actions updated.
- [ ] Settings → Branches → add a rule for `main`: **require status checks to pass** (the `check` job) and **block force pushes**.
- [ ] `production` environment with you as required reviewer (SETUP step 5).
- [ ] **Pin the server's identity**: on your computer run the command below, compare the fingerprint with the one in cPanel → SSH Access (or ask Krystal support), then save the output as a secret called `SSH_KNOWN_HOSTS`. Deploys then refuse to talk to any other server.

```bash
ssh-keyscan -p YOUR_PORT SERVER_HOST
```

- [ ] Workflows only have read access to the repo (`permissions: contents: read`, already set).
- [ ] Replace the deploy key and the bot's application password once a year, or straight away if a laptop is lost.

## 6. Personal data

racedar is built to hold as little as possible: public race data, public athlete times, and athlete consent recorded as a tick. Forms email you and store nothing.

- [ ] Delete form emails once dealt with, as the emails themselves promise.
- [ ] Write the Privacy page (SETUP step 11).
- [ ] Use the ICO's self-assessment to check whether you need to pay the data protection fee: https://ico.org.uk/for-organisations/data-protection-fee/
- [ ] Athlete consent: keep the athlete's message saying yes (an email or DM screenshot) in your own records.

I'm not a lawyer, so if the site grows into a business, get the privacy notice checked.

## 7. If something goes wrong

1. Put the site in maintenance mode or take it offline in cPanel.
2. Change the passwords for WordPress, cPanel, the alert email and GitHub. Log everyone out (Users → your profile → **Log out everywhere else**).
3. Replace the deploy key and bot application password.
4. Restore the last clean backup to staging, check it, then restore live. Redeploy the code from GitHub so it matches the repo.
5. Tell Krystal support. If personal data may have been exposed, check the ICO's breach guidance (72-hour reporting window).
