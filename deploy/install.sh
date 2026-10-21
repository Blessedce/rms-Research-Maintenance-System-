#!/usr/bin/env bash
#
# One-time setup of Git-based deploys on the live RMS server.
# Safe to re-run: every step checks before it changes anything.
#
#   sudo bash install.sh --repo git@github.com:OWNER/REPO.git --app-url https://rms.example.ac.zm
#
# Options:
#   --repo URL       GitHub repo (SSH URL; ssh://git@ssh.github.com:443/OWNER/REPO.git if port 22 is blocked)
#   --app-url URL    public address of the site, used in email links (APP_URL)
#   --branch NAME    branch to deploy (default: main)
#   --live DIR       current web root (default: /var/www/html)
#   --baseline REF   Git ref that matches what is live today (default: tag live-baseline)
#   --yes            don't stop for confirmations (still stops on errors)
#
# What it does:
#   1. checks prerequisites and the app's .env
#   2. creates a read-only deploy key and waits for you to add it on GitHub
#   3. clones the repo to /var/www/rms/repo
#   4. compares the live files with the Git baseline and shows any drift
#   5. copies uploads/ and img/ into /var/www/rms/shared (originals untouched)
#   6. adds RMS_DATA_DIR / APP_URL (and the SIS secret path if needed) to the .env
#   7. installs rms-deploy, the systemd timer and the Apache hardening config
#   8. builds the first release (runs the DB migrations, with a backup first)
#   9. swaps /var/www/html for a symlink to the release; reverts by itself if the site fails
#  10. turns on the 2-minute auto-deploy timer

set -Eeuo pipefail

REPO_URL=""; APP_URL=""; BRANCH="main"; LIVE_DIR="/var/www/html"; BASELINE="live-baseline"; YES=0
while [[ $# -gt 0 ]]; do
    case "$1" in
        --repo) REPO_URL="$2"; shift 2 ;;
        --app-url) APP_URL="$2"; shift 2 ;;
        --branch) BRANCH="$2"; shift 2 ;;
        --live) LIVE_DIR="$2"; shift 2 ;;
        --baseline) BASELINE="$2"; shift 2 ;;
        --yes) YES=1; shift ;;
        -h|--help) sed -n '2,30p' "$0"; exit 0 ;;
        *) echo "Unknown option $1"; exit 1 ;;
    esac
done

RMS_BASE="/var/www/rms"
CONF_DIR="/etc/rms"
ENV_FILE="$CONF_DIR/.env"
KEY="/root/.ssh/rms_deploy_key"
WEB_USER="www-data"
TS="$(date +%Y%m%d-%H%M%S)"

say()  { echo -e "\n\033[1m==> $*\033[0m"; }
ok()   { echo "    ok: $*"; }
warn() { echo -e "    \033[33mWARNING:\033[0m $*"; }
die()  { echo -e "\n\033[31mSTOPPED:\033[0m $*\n"; exit 1; }
confirm() {
    [[ $YES -eq 1 ]] && return 0
    read -r -p "    $1 [y/N] " a; [[ "$a" =~ ^[Yy] ]]
}
envval() { grep -E "^[[:space:]]*$1[[:space:]]*=" "$ENV_FILE" 2>/dev/null | tail -n1 | cut -d= -f2- | sed -e 's/^[[:space:]"'\'']*//' -e 's/[[:space:]"'\'']*$//'; }
setenv() { # add KEY=VALUE to the .env if KEY isn't there yet
    if ! grep -qE "^[[:space:]]*$1[[:space:]]*=" "$ENV_FILE"; then
        printf '\n# added by deploy/install.sh on %s\n%s=%s\n' "$(date +%F)" "$1" "$2" >> "$ENV_FILE"
        ok "added $1 to $ENV_FILE"
    else
        ok "$1 already set in $ENV_FILE ($(envval "$1"))"
    fi
}

# ------------------------------------------------------------------ 1 ---
say "1/10 Checking prerequisites"
[[ $EUID -eq 0 ]] || die "Run as root: sudo bash $0 ..."
[[ -n "$REPO_URL" ]] || die "--repo is required"
for c in git php mysql mysqldump curl flock tar gzip runuser systemctl; do
    command -v "$c" >/dev/null || die "Missing command: $c (apt install git mysql-client curl util-linux)"
done
ok "tools present ($(php -r 'echo PHP_VERSION;'), $(git --version))"
[[ -d "$LIVE_DIR" || -L "$LIVE_DIR" ]] || die "$LIVE_DIR not found"
id "$WEB_USER" >/dev/null 2>&1 || die "Web user $WEB_USER not found"

mkdir -p "$CONF_DIR"
if [[ ! -f "$ENV_FILE" ]]; then
    if [[ -f "$LIVE_DIR/.env" ]]; then
        cp -p "$LIVE_DIR/.env" "$ENV_FILE"
        ok "copied $LIVE_DIR/.env to $ENV_FILE (the release folders never contain .env)"
    else
        die "No $ENV_FILE and no $LIVE_DIR/.env. Create $ENV_FILE from .env.example first."
    fi
fi
chown root:"$WEB_USER" "$ENV_FILE"; chmod 640 "$ENV_FILE"
for k in DB_HOST DB_NAME DB_USER DB_PASS; do [[ -n "$(envval $k)" ]] || die "$k missing in $ENV_FILE"; done
ok "$ENV_FILE has database settings"

if [[ -z "$APP_URL" ]]; then
    APP_URL="$(envval APP_URL)"
    if [[ -z "$APP_URL" ]]; then
        [[ $YES -eq 1 ]] && die "--app-url is required (the site's public address, e.g. https://rms.zcasu.edu.zm)"
        read -r -p "    Public address of the site (for email links), e.g. https://rms.zcasu.edu.zm : " APP_URL
    fi
fi
[[ "$APP_URL" =~ ^https?:// ]] || die "APP_URL must start with http:// or https://"

# ------------------------------------------------------------------ 2 ---
say "2/10 GitHub access (read-only deploy key)"
mkdir -p /root/.ssh; chmod 700 /root/.ssh
export GIT_SSH_COMMAND="ssh -i $KEY -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new"
if [[ "$REPO_URL" == git@* || "$REPO_URL" == ssh://* ]]; then
    if [[ ! -f "$KEY" ]]; then
        ssh-keygen -q -t ed25519 -N "" -C "rms-deploy@$(hostname)" -f "$KEY"
        ok "created $KEY"
    fi
    until git ls-remote "$REPO_URL" "refs/heads/$BRANCH" >/dev/null 2>&1; do
        echo
        echo "    Add this key on GitHub: repo -> Settings -> Deploy keys -> Add deploy key"
        echo "    Title: rms-live-server    Allow write access: leave UNTICKED"
        echo
        cat "$KEY.pub"
        echo
        [[ $YES -eq 1 ]] && die "Deploy key not accepted yet (re-run after adding it)."
        read -r -p "    Press Enter once it's added (Ctrl+C to stop)... " _
        if ! git ls-remote "$REPO_URL" >/dev/null 2>&1; then
            warn "Still can't reach the repo. If port 22 is blocked, re-run with"
            warn "  --repo ssh://git@ssh.github.com:443/OWNER/REPO.git"
        fi
    done
fi
git ls-remote "$REPO_URL" "refs/heads/$BRANCH" | grep -q . || die "Branch $BRANCH not found in $REPO_URL"
ok "can read $REPO_URL ($BRANCH)"

# ------------------------------------------------------------------ 3 ---
say "3/10 Repository and folders"
mkdir -p "$RMS_BASE"/{releases,shared/uploads,shared/img,state}
if [[ ! -f "$RMS_BASE/repo/HEAD" ]]; then
    git clone --quiet --bare "$REPO_URL" "$RMS_BASE/repo"
    ok "cloned to $RMS_BASE/repo"
else
    git -C "$RMS_BASE/repo" remote set-url origin "$REPO_URL"
    ok "repo already at $RMS_BASE/repo"
fi
git -C "$RMS_BASE/repo" fetch --quiet --prune --tags origin "+refs/heads/$BRANCH:refs/remotes/origin/$BRANCH"
TARGET="$(git -C "$RMS_BASE/repo" rev-parse "refs/remotes/origin/$BRANCH")"
ok "latest $BRANCH: ${TARGET:0:7} $(git -C "$RMS_BASE/repo" log -1 --format=%s "$TARGET")"

# ------------------------------------------------------------------ 4 ---
say "4/10 Comparing what is live with Git"
if [[ -L "$LIVE_DIR" ]]; then
    ok "$LIVE_DIR is already a symlink ($(readlink -f "$LIVE_DIR")) — skipping drift check"
elif git -C "$RMS_BASE/repo" rev-parse -q --verify "$BASELINE^{commit}" >/dev/null; then
    TMP="$(mktemp -d)"
    git -C "$RMS_BASE/repo" archive "$BASELINE" | tar -x -C "$TMP"
    REPORT="$CONF_DIR/drift-$TS.txt"
    diff -rq --strip-trailing-cr \
        -x uploads -x img -x vendor -x .env -x '*.sql' -x '*.log' -x '.git' -x 'rms-private' \
        -x database -x deploy -x .gitignore -x composer.json -x 'uploads.htaccess.example' \
        "$LIVE_DIR" "$TMP" > "$REPORT" 2>&1 || true
    rm -rf "$TMP"
    if [[ -s "$REPORT" ]]; then
        warn "The live site differs from the Git baseline ($BASELINE) in $(wc -l < "$REPORT") place(s):"
        sed 's/^/      /' "$REPORT" | head -n 40
        warn "Full list: $REPORT"
        warn "Files 'Only in $LIVE_DIR' or that differ will NOT be in the new release."
        warn "If any of those changes matter, commit them to GitHub first and re-run."
        confirm "Continue anyway? (the current site is kept as a backup either way)" || die "Stopped at your request. Nothing on the live site was changed."
    else
        ok "live files match $BASELINE exactly"
    fi
else
    warn "Baseline ref '$BASELINE' not found; skipping drift check"
fi

# ------------------------------------------------------------------ 5 ---
say "5/10 Copying user data to $RMS_BASE/shared (originals are left in place)"
for d in uploads img; do
    if [[ -d "$LIVE_DIR/$d" && ! -L "$LIVE_DIR/$d" ]]; then
        cp -a "$LIVE_DIR/$d/." "$RMS_BASE/shared/$d/"
        ok "$d: $(find "$RMS_BASE/shared/$d" -type f | wc -l) files"
    fi
done
chown -R "$WEB_USER:$WEB_USER" "$RMS_BASE/shared/uploads"
[[ -f "$RMS_BASE/shared/uploads/.htaccess" ]] || cp "$(dirname "$0")/../uploads.htaccess.example" "$RMS_BASE/shared/uploads/.htaccess" 2>/dev/null || true

# ------------------------------------------------------------------ 6 ---
say "6/10 App settings in $ENV_FILE"
cp -p "$ENV_FILE" "$ENV_FILE.bak-$TS"
setenv RMS_DATA_DIR "$RMS_BASE/shared"
setenv APP_URL "$APP_URL"
SIS="/var/www/rms-private/sis_auth_secret.php"
if [[ -f "$SIS" ]]; then
    ok "SIS secret found at $SIS"
elif [[ -z "$(envval RMS_SIS_PRIVATE_CONFIG)" ]]; then
    FOUND="$(ls /home/*/rms-private/sis_auth_secret.php "$(dirname "$LIVE_DIR")"/rms-private/sis_auth_secret.php 2>/dev/null | head -n1 || true)"
    if [[ -n "$FOUND" ]]; then
        setenv RMS_SIS_PRIVATE_CONFIG "$FOUND"
    elif [[ -z "$(envval RMS_SIS_CLIENT_SECRET)" ]]; then
        warn "No SIS secret file found and RMS_SIS_CLIENT_SECRET not set — SIS logins may already be failing."
    fi
fi

# ------------------------------------------------------------------ 7 ---
say "7/10 Installing rms-deploy, timer and web server hardening"
if [[ ! -f "$CONF_DIR/deploy.conf" ]]; then
    git -C "$RMS_BASE/repo" show "$TARGET:deploy/deploy.conf.example" \
      | sed -e "s#^REPO_URL=.*#REPO_URL=\"$REPO_URL\"#" -e "s#^BRANCH=.*#BRANCH=\"$BRANCH\"#" > "$CONF_DIR/deploy.conf"
    ok "wrote $CONF_DIR/deploy.conf"
else
    ok "$CONF_DIR/deploy.conf already exists (left as is)"
fi
git -C "$RMS_BASE/repo" show "$TARGET:deploy/rms-deploy" > /usr/local/bin/rms-deploy; chmod 755 /usr/local/bin/rms-deploy
git -C "$RMS_BASE/repo" show "$TARGET:deploy/rms-deploy.service" > /etc/systemd/system/rms-deploy.service
git -C "$RMS_BASE/repo" show "$TARGET:deploy/rms-deploy.timer" > /etc/systemd/system/rms-deploy.timer
systemctl daemon-reload
ok "installed /usr/local/bin/rms-deploy and systemd units"
touch /var/log/rms-deploy.log; chmod 640 /var/log/rms-deploy.log

if [[ -d /etc/apache2/conf-available ]]; then
    git -C "$RMS_BASE/repo" show "$TARGET:deploy/apache-rms-hardening.conf" > /etc/apache2/conf-available/rms-hardening.conf
    a2enconf -q rms-hardening >/dev/null
    if apache2ctl configtest >/dev/null 2>&1; then
        ok "Apache hardening enabled (blocks /vendor, /database, /deploy, /uploads, .env ...)"
    else
        a2disconf -q rms-hardening >/dev/null
        warn "Apache rejected rms-hardening.conf — disabled it again; see: apache2ctl configtest"
    fi
elif command -v nginx >/dev/null; then
    warn "nginx detected: add deploy/nginx-rms-hardening.conf to the site config by hand."
fi

# ------------------------------------------------------------------ 8 ---
say "8/10 Building the first release (database is backed up before migrations)"
SKIP_HTTP_CHECK=1 /usr/local/bin/rms-deploy --force || die "First release failed — see /var/log/rms-deploy.log. The live site was NOT changed."
NEW="$(readlink -f "$RMS_BASE/current")"
ok "release ready: $NEW"

# ------------------------------------------------------------------ 9 ---
say "9/10 Switching $LIVE_DIR to the release"
reload() { for s in php8.3-fpm apache2 nginx; do systemctl is-active --quiet $s && systemctl reload $s; done; sleep 1; }
if [[ -L "$LIVE_DIR" ]]; then
    ln -sfn "$RMS_BASE/current" "$LIVE_DIR.new" && mv -T "$LIVE_DIR.new" "$LIVE_DIR"
    ok "$LIVE_DIR now points to $RMS_BASE/current"
else
    BACKUP="$LIVE_DIR.pre-git-$TS"
    confirm "Replace $LIVE_DIR with a link to the release? (current site moves to $BACKUP)" || die "Stopped. Release is built; re-run to switch."
    mv "$LIVE_DIR" "$BACKUP"
    ln -s "$RMS_BASE/current" "$LIVE_DIR"
    reload
    # Same health URL/Host as rms-deploy uses (deploy.conf may set HEALTH_HOST).
    HC_URL="$( . "$CONF_DIR/deploy.conf" 2>/dev/null; echo "${HEALTH_URL:-http://127.0.0.1/health.php}" )"
    HC_HOST="$( . "$CONF_DIR/deploy.conf" 2>/dev/null; echo "${HEALTH_HOST:-}" )"
    HC_ARGS=(-fsS -m 10); [[ -n "$HC_HOST" ]] && HC_ARGS+=(-H "Host: $HC_HOST")
    if curl "${HC_ARGS[@]}" "$HC_URL" 2>/dev/null | grep -q '^OK'; then
        ok "site is answering from the new release (old site kept at $BACKUP)"
        # Catch files uploaded to the old site between step 5 and the switch
        # (copy only files that aren't in shared/ yet; never overwrite).
        for d in uploads img; do
            if [[ -d "$BACKUP/$d" ]]; then
                cp -an "$BACKUP/$d/." "$RMS_BASE/shared/$d/"
            fi
        done
        chown -R "$WEB_USER:$WEB_USER" "$RMS_BASE/shared/uploads"
        ok "re-synced any uploads made during the switch"
    else
        warn "Health check failed — putting the old site back"
        rm -f "$LIVE_DIR"; mv "$BACKUP" "$LIVE_DIR"; reload
        die "Reverted to the original $LIVE_DIR. Check: curl -v $HC_URL and /var/log/apache2/error.log (if Apache only serves a named host, set HEALTH_HOST in $CONF_DIR/deploy.conf)."
    fi
fi

# ----------------------------------------------------------------- 10 ---
say "10/10 Turning on auto-deploy"
systemctl enable --now rms-deploy.timer >/dev/null
ok "rms-deploy.timer active — new commits on $BRANCH go live within ~2 minutes"
echo
/usr/local/bin/rms-deploy status || true
echo
echo "Done. Useful commands:  rms-deploy status | rms-deploy rollback | rms-deploy pause | tail -f /var/log/rms-deploy.log"
