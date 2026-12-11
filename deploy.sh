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

has_pending_migrations() {
    # Pending rows end in "Pending" (capital P); the all-clear message says "No pending migrations."
    php artisan migrate:status --pending 2>/dev/null | grep -q 'Pending'
}

# Everything runs inside main(), so bash reads the whole script before starting.
# This script updates itself in the "Updating code" step; without this, bash could carry on
# reading the new file at the old position.
main() {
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
}

main "$@"
exit
