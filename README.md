# ZCAS University — Research Management System (RMS)

PHP 8.3 + MySQL 8 web app for ethical clearances, topic approvals and research
outputs. This repository is the **single source of truth** for the live site:
whatever is on the `main` branch is what runs on the server, within about
2 minutes of being pushed.

```
GitHub (main) ──► server checks every 2 min ──► new release built & checked ──► switched live
                                                     │ fails? live site untouched
                                                     └► fails after switch? switched straight back
```

### Where the code lives
| Repository | Role |
|---|---|
| **[O-OTA-Consulting-Ltd/rms](https://github.com/O-OTA-Consulting-Ltd/rms)** | **Main copy.** The live server deploys from here; push and open pull requests here. |
| [UnrealLogic/rms](https://github.com/UnrealLogic/rms) | Automatic backup copy, updated within a minute of every change to `main` by the *Mirror to UnrealLogic* workflow. **Don't push to it directly.** |

When staff change, give the newcomer access to `O-OTA-Consulting-Ltd/rms`
(Settings → Collaborators and teams) and remove the leaver. Nothing on the
server changes: it uses a read-only deploy key, not anyone's personal login.

---

## Everyday use

### Making a change
1. Create a branch, make the change, push it.
2. Open a pull request. GitHub runs **CI** automatically: PHP syntax, database
   schema + every migration on MySQL 8, and a smoke test. Wait for the green tick.
3. Merge into `main`. Within ~2 minutes the server picks it up and it is live.

> **Never edit files on the server.** `/var/www/html` now points at a
> read-only release folder; anything changed there disappears on the next
> deploy. Every change goes through GitHub.

### Database changes
Add a file to `database/migrations/` named `YYYYMMDD_NNN_description.sql`.
It runs once, automatically, before the new code goes live, after a database
backup. Read [`database/migrations/README.md`](database/migrations/README.md)
first: never edit an applied migration, and keep the old code working with the
new schema.

### On the server (as root)
| What | Command |
|---|---|
| What's live, what's on GitHub, any failures | `rms-deploy status` |
| Deploy log | `tail -f /var/log/rms-deploy.log` |
| Undo the last deploy (instant) | `rms-deploy rollback` *(also pauses auto-deploy)* |
| Stop auto-deploys (e.g. exam week) | `rms-deploy pause` |
| Allow them again | `rms-deploy resume` |
| Deploy now / retry a failed commit | `rms-deploy --force` |
| List kept releases (`*` = live) | `rms-deploy releases` |

A deploy that fails (PHP syntax error, failed migration, failed health check)
leaves the live site as it was and is **not retried** until a new commit is
pushed (or `--force`). Rollback switches code only; database migrations are
never undone automatically — backups are in `/var/backups/rms/`.

---

## Server layout

```
/var/www/html            -> /var/www/rms/current   (symlink; Apache docroot unchanged)
/var/www/rms/
  current                -> releases/20261021-143000-c56cb36
  releases/<id>/         one folder per deploy (last 5 kept), REVISION file inside
  shared/uploads/        user uploads   (RMS_DATA_DIR=/var/www/rms/shared)
  shared/img/            logo/images    (linked into each release)
  repo/                  bare clone of GitHub
  state/                 pause / failed-commit markers
/etc/rms/.env            DB, SMTP, APP_URL, RMS_DATA_DIR   (never in Git)
/etc/rms/deploy.conf     deploy settings
/var/www/rms-private/    SIS secret (never in Git)
/var/backups/rms/        DB backup before each migration (last 14)
```

---

## One-time server setup

Do this once, at a quiet time (it takes ~10 minutes; the site is never down
for more than a moment, and it puts the old site back by itself if anything
fails).

**Before you start — do these two today, independent of Git:**
- Lock the default admin account (its password is a public default):
  `UPDATE users SET status='suspended' WHERE id=1 AND username='admin';`
  (migration `20261021_001` does this too, but don't wait for it).
- Reassign the applications stuck with that account as supervisor:
  EC/2026/0003, EC/2026/0011, TA/2026/0001.

**1. GitHub**
- Create a **private** repository and push this code to it.
- Settings → Branches → protect `main`: require a pull request and the **CI** check.

**2. Server prerequisites** (Ubuntu): `sudo apt install git mysql-client curl`

**3. Copy `deploy/install.sh` to the server** (e.g. with `scp`, or open it on
GitHub → *Raw* and paste it into a file), then run:

```bash
sudo bash install.sh \
  --repo git@github.com:O-OTA-Consulting-Ltd/rms.git \
  --app-url https://<the site's public address>
```

If the campus firewall blocks outbound SSH (port 22), use
`--repo ssh://git@ssh.github.com:443/O-OTA-Consulting-Ltd/rms.git`.

The script will:
1. check prerequisites and `/etc/rms/.env` (copies it from `/var/www/html/.env` if needed);
2. create a **read-only deploy key** and show it — add it on GitHub under
   *Settings → Deploy keys* (leave "Allow write access" **unticked**) and press Enter;
3. clone the repo;
4. **compare the live files with Git** (tag `live-baseline`) and list any
   differences — if someone changed the live site and those changes matter,
   stop, commit them, and re-run. (`get_oauth_token.php` showing up is
   expected: it is deliberately removed.)
5. copy `uploads/` and `img/` to `/var/www/rms/shared` (originals untouched);
6. add `RMS_DATA_DIR` and `APP_URL` to `/etc/rms/.env` (backup kept);
7. install `rms-deploy`, the timer and the Apache hardening config;
8. build the first release — **this applies the two new migrations** (suspends
   the default admin; keeps audit history when a user is deleted), after a DB backup;
9. move the current site to `/var/www/html.pre-git-<date>` and point
   `/var/www/html` at the release; if the health check fails it **puts the old
   site back** and stops;
10. turn on auto-deploy.

**4. Check**
- `rms-deploy status` shows the live commit.
- Log in with SIS and as a local user; open an existing clearance attachment.
- Keep `/var/www/html.pre-git-*` for a week or two, then delete it.

**Things that depend on this server's setup** (the script handles the usual
Ubuntu defaults):
- If Apache only serves the site for a named virtual host, set `HEALTH_HOST`
  in `/etc/rms/deploy.conf`.
- `/var/www/` must allow `FollowSymLinks` (Ubuntu's default `apache2.conf` does).
- With nginx instead of Apache, add `deploy/nginx-rms-hardening.conf` to the site
  config by hand.

---

## Local development (XAMPP or similar)

```bash
git clone git@github.com:O-OTA-Consulting-Ltd/rms.git rms && cd rms
cp .env.example .env        # fill in your local DB; leave RMS_DATA_DIR unset
mysql journal_platform < database/schema.sql
for f in database/migrations/*.sql; do mysql journal_platform < "$f"; done
```

`database/schema.sql` is structure only (plus roles and schools) — **no
personal data ever goes into this repository**. PHPMailer 7.0.2 is committed
under `vendor/`, so Composer is not needed on the server.
