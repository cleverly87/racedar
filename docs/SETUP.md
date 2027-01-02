# Infrastructure setup checklist

This is the one-off setup for finalap. Work through it top to bottom. Most steps take a few minutes.

## What you're setting up

| Part | Provider | Job |
|---|---|---|
| Domain | Namecheap (already owned) | The address people type |
| Hosting | Krystal **Ruby** plan (up to 5 sites) | Runs WordPress, the database and the nightly checker |
| CMS | WordPress (free) | Admin area for races, athletes, clubs and sources |
| Code | GitHub (this repo) | Master copy of the plugin and theme; deploys to the host |

Other sites (personal site, psychskills, UK policy site) can be added to the same Ruby plan later, each as a separate WordPress install with its own database, admin and GitHub repo.

---

## 1. Hosting (Krystal)

- [ ] Sign up for Krystal **Ruby** (5 sites, cPanel).
- [ ] Turn on two-factor login for your Krystal account and for cPanel.
- [ ] Note the cPanel username, server hostname and **SSH port** (shown in cPanel under *SSH Access*; Krystal uses a non-standard port, so don't assume 22).

## 2. Domain (Namecheap)

- [ ] In Krystal cPanel, add the finalap domain (Domains → Create a New Domain). Give it its own folder, e.g. `finalap.co.uk`.
- [ ] In Namecheap → Domain List → Manage → Nameservers, choose **Custom DNS** and enter Krystal's nameservers (listed in your Krystal welcome email).
  - Or keep Namecheap DNS and add an `A` record for `@` and `www` pointing at your Krystal server IP.
- [ ] Wait for DNS to update (usually under an hour, can take up to 24).

## 3. WordPress (live and staging)

- [ ] In cPanel → WordPress Manager (Softaculous), install WordPress into the finalap domain folder.
  - Admin username: something other than `admin`. Strong password. Use a site-specific email such as `admin@your-domain`.
- [ ] Create a staging copy: in WordPress Manager use **Staging**, or create a subdomain `staging.your-domain` with a second install.
- [ ] Hide staging from search engines: Settings → Reading → *Discourage search engines* (staging only).
- [ ] Turn on the free SSL certificate for both (cPanel → SSL/TLS Status → Run AutoSSL).
- [ ] Settings → Permalinks → **Post name**, then save (needed for `/races/…` addresses).

## 4. SSH access for GitHub deploys

On your own computer:

```bash
ssh-keygen -t ed25519 -C "finalap-deploy" -f ~/.ssh/finalap_deploy
```

- [ ] In cPanel → SSH Access → Manage SSH Keys → **Import Key**: paste the contents of `finalap_deploy.pub`, then **Authorize** it.
- [ ] Test it:

```bash
ssh -i ~/.ssh/finalap_deploy -p YOUR_PORT CPANEL_USER@SERVER_HOST "wp --info"
```

If `wp --info` prints details, WP-CLI is available (Krystal includes it).

## 5. GitHub

- [ ] Create a **private** repo called `finalap` and push this folder to it.
- [ ] Repo → Settings → Secrets and variables → Actions → add these secrets:

| Secret | Value |
|---|---|
| `SSH_HOST` | Krystal server hostname |
| `SSH_PORT` | SSH port from cPanel |
| `SSH_USER` | cPanel username |
| `SSH_KEY` | Contents of the **private** key `~/.ssh/finalap_deploy` |
| `STAGING_PATH` | Full path to the staging WordPress folder, e.g. `/home/USER/staging.your-domain` |
| `PRODUCTION_PATH` | Full path to the live WordPress folder, e.g. `/home/USER/your-domain` |
| `SSH_KNOWN_HOSTS` | The server's identity, so deploys can't be sent to a fake server. How to get it: `docs/SECURITY.md` step 5 |

- [ ] Repo → Settings → Environments → create `production` and add yourself as a **required reviewer**. Live deploys then wait for your approval.

## 6. First deploy

- [ ] Push to `main`. The **Deploy** workflow lints the code and copies the plugin and theme to **staging**.
- [ ] On staging: Plugins → activate **finalap core**. Appearance → Themes → activate **finalap**.
- [ ] Check staging looks right, then run **Deploy** manually (Actions → Deploy → Run workflow → `production`) and approve it.
- [ ] Activate the plugin and theme on the live site.

## 7. Scheduled jobs (nightly checker)

WordPress's built-in scheduler only runs when someone visits the site. Use a real server cron instead:

- [ ] Add to `wp-config.php` on each install: `define( 'DISABLE_WP_CRON', true );`
- [ ] cPanel → Cron Jobs → add (once per install, nightly at 02:15):

```
15 2 * * * cd /home/USER/your-domain && wp cron event run --due-now >/dev/null 2>&1
```

## 8. Email

WordPress sends the correction requests, race submissions and red-source alerts by email.

- [ ] Create a mailbox in cPanel, e.g. `hello@your-domain`.
- [ ] Install **WP Mail SMTP** (free) and point it at that mailbox so emails don't land in spam.
- [ ] In WordPress → Settings → finalap, set the email address that receives requests and alerts.

## 9. First data load

See `docs/DATA.md` for the file formats. Run on **staging first**, always with `--dry-run` before the real run. Order matters:

```bash
wp finalap import clubs   data/clubs-wales.csv    --dry-run
wp finalap import sources data/sources-wales.csv  --dry-run
wp finalap import races   data/races-wales.csv    --dry-run
wp finalap import athletes data/athletes.csv      --dry-run
```

Then run each again without `--dry-run`. Or use the **Import data** workflow in GitHub Actions, which takes a database backup first. No SSH? The same importers are under **Tools → finalap import** in the WordPress admin.

## 10. Bot user (for GitHub-run scrapers, later)

- [ ] Users → Add New → username `finalap-bot`, role **finalap bot**.
- [ ] Edit that user → **Application Passwords** → create one called `github`.
- [ ] Save it as a GitHub secret `FINALAP_BOT_AUTH` in the form `finalap-bot:xxxx xxxx xxxx xxxx`.

The bot role can only update sources and create **draft** races. It can't publish, delete or change settings.

## 10b. Turn on deploys

- [ ] GitHub → Settings → Secrets and variables → Actions → **Variables** tab → New repository variable: `DEPLOY_ENABLED` = `true`. Until this is set, pushes to `main` only run the code checks.

## 10c. Keep it closed until launch

- [ ] Leave **Settings → finalap → Site is live** unticked. Check by opening the site in a private/incognito window: you should only see the coming-soon page.
- [ ] Leave **Show Pro races** unticked until that section is ready.
- [ ] Give helpers the **Editor** or **Race editor** role (never Administrator), so they can see the site while it's closed but can't change settings or install plugins.

## 11. Security

- [ ] Work through `docs/SECURITY.md`. Most of it is one-off ticks; **Settings → finalap → Security checklist** shows what's left on each WordPress install.

## 12. Before launch

- [ ] **Organiser terms** page: decide the finder's fee, fill in the blanks, remove the DRAFT line and get the wording checked.
- [ ] Privacy notice page: public race data only, no accounts, how to request corrections or removal.
- [ ] Ask featured athletes (e.g. Dewi Griffiths, Dafydd Jones) for consent and their preferred links; set **Consent** on their profiles.
- [ ] Fill in the unconfirmed source addresses (`url_checked = no` in `data/sources-wales.csv`).
- [ ] Ask the key sources (OpenTrack, Fabian4, leagues) whether they're happy to be checked automatically.
- [ ] Check the ICO's cookie and UK GDPR guidance.
