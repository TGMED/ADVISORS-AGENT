#!/usr/bin/env bash
#
# Deploy the latest code on this server: pull, install, migrate, build, cache.
#
#   ./deploy.sh                  run from anywhere; it works in the directory it lives in
#   DEPLOY_BRANCH=main ./deploy.sh
#
# GitHub Actions runs this over SSH after the tests pass on main (.github/workflows/deploy.yml).
# It stops at the first failing step. If that happens after the site went into maintenance
# mode, the site stays down on purpose: fix the problem and run ./deploy.sh again
# (or `php artisan up` to bring the previous state back online).

set -Eeuo pipefail
cd "$(dirname "$(readlink -f "$0")")"

BRANCH="${DEPLOY_BRANCH:-main}"
BACKUP_DIR="storage/app/backups"   # not web-accessible, ignored by git
KEEP_BACKUPS=10
IN_MAINTENANCE=0

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
fail() { printf '\n\033[1;31mDeploy failed: %s\033[0m\n' "$*" >&2; exit 1; }

on_error() {
    local line=$1
    printf '\n\033[1;31mDeploy failed at line %s.\033[0m\n' "$line" >&2
    if [[ $IN_MAINTENANCE -eq 1 ]]; then
        printf 'The site is still in maintenance mode. Fix the problem and run ./deploy.sh again,\n' >&2
        printf 'or run "php artisan up" to bring it back as it is.\n' >&2
    fi
}
trap 'on_error $LINENO' ERR

env_value() { # read KEY from .env (simple KEY=value lines, optional quotes)
    grep -E "^$1=" .env | tail -n1 | cut -d= -f2- | sed -E 's/^["'\'']//; s/["'\'']$//'
}

backup_database() {
    local connection; connection="$(env_value DB_CONNECTION)"
    if [[ "$connection" != "mysql" && "$connection" != "mariadb" ]]; then
        echo "DB_CONNECTION is '$connection': skipping the automatic backup."
        return
    fi
    command -v mysqldump >/dev/null || fail "mysqldump is not installed, so the database cannot be backed up before migrating. Install it, or run with SKIP_BACKUP=1 if you have your own backup."

    mkdir -p "$BACKUP_DIR"
    local file; file="$BACKUP_DIR/$(env_value DB_DATABASE)-$(date +%Y%m%d-%H%M%S).sql.gz"
    local credentials; credentials="$(mktemp)"
    chmod 600 "$credentials"
    # Password goes through a private temp file, never the command line (visible in `ps`)
    printf '[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n' \
        "$(env_value DB_USERNAME)" "$(env_value DB_PASSWORD)" "$(env_value DB_HOST)" "$(env_value DB_PORT)" > "$credentials"

    if ! mysqldump --defaults-extra-file="$credentials" --single-transaction --quick --no-tablespaces "$(env_value DB_DATABASE)" | gzip > "$file"; then
        rm -f "$credentials" "$file"
        fail "the database backup failed, so nothing was migrated."
    fi
    rm -f "$credentials"
    chmod 600 "$file"
    echo "Backed up to $file"

    # Keep the newest $KEEP_BACKUPS
    ls -1t "$BACKUP_DIR"/*.sql.gz 2>/dev/null | tail -n +$((KEEP_BACKUPS + 1)) | xargs -r rm -f
}

# ---------- Checks that need no downtime ----------

step "Checking the server checkout"
[[ -f .env ]] || fail "no .env file here."
current="$(git rev-parse --abbrev-ref HEAD)"
[[ "$current" == "$BRANCH" ]] || fail "the server is on branch '$current', expected '$BRANCH'."
if ! git diff --quiet || ! git diff --cached --quiet; then
    git status --short
    fail "the server has uncommitted changes to tracked files. Commit them to the repo or discard them first."
fi

step "Fetching $BRANCH"
git fetch --quiet origin "$BRANCH"
has_pending_migrations() {
    # Pending rows end in "Pending" (capital P); the all-clear message says "No pending migrations."
    php artisan migrate:status --pending 2>/dev/null | grep -q 'Pending'
}

if [[ "$(git rev-parse HEAD)" == "$(git rev-parse "origin/$BRANCH")" ]] && [[ "${FORCE_DEPLOY:-0}" != "1" ]]; then
    # Code already current (e.g. someone ran `git pull` by hand): still finish the job if migrations are waiting
    if ! has_pending_migrations; then
        echo "Already up to date ($(git rev-parse --short HEAD)). Nothing to deploy. Use FORCE_DEPLOY=1 to rebuild anyway."
        exit 0
    fi
    echo "Code is current but migrations are pending: finishing the deploy."
fi
git merge-base --is-ancestor HEAD "origin/$BRANCH" || fail "the server's $BRANCH has commits that are not on origin/$BRANCH; it cannot fast-forward."
echo "Deploying $(git rev-parse --short HEAD) -> $(git rev-parse --short "origin/$BRANCH")"
git log --oneline "HEAD..origin/$BRANCH" | sed 's/^/  /'

# ---------- Deploy ----------

step "Maintenance mode on"
php artisan down --retry=15
IN_MAINTENANCE=1

step "Updating code"
git merge --ff-only --quiet "origin/$BRANCH"

step "Installing PHP dependencies"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress

if has_pending_migrations; then
    if [[ "${SKIP_BACKUP:-0}" == "1" ]]; then
        step "Pending migrations (SKIP_BACKUP=1: no automatic backup)"
    else
        step "Backing up the database before migrating"
        backup_database
    fi
    step "Running migrations"
    php artisan migrate --force
else
    step "No pending migrations"
fi

step "Building the frontend"
npm ci --no-audit --no-fund
npm run build

step "Refreshing caches"
php artisan optimize:clear
php artisan optimize
php artisan queue:restart   # running queue workers pick up the new code

step "Maintenance mode off"
php artisan up
IN_MAINTENANCE=0

printf '\n\033[1;32mDeployed %s\033[0m\n' "$(git log -1 --format='%h %s')"
