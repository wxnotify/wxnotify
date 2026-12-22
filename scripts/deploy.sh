#!/bin/bash
#
# Deploys one released version to the four production servers, from your own machine.
#
#   scripts/deploy.sh 0.0.32
#
# Server A runs the web app, B the database, C ingestion, D delivery. Every image is pulled before anything
# changes. When the version brings database migrations, delivery and the web app stop, the database is backed up
# on B, A migrates once, and only then does the new version start. The pipeline API and the feed clients keep
# running meanwhile: the NWWS feed posts each product once, so they only queue work for the workers. A migration
# must therefore never stop the previous version's pipeline API from storing a product and queuing its job.
#
# Re-running the same version after a failure is safe.

set -euo pipefail

DIR=/var/www/wxnotify
APP_SERVERS=(a d c)

usage() {
    echo "Usage: $0 <version>    a released version, such as 0.0.32" >&2
    exit 2
}

[[ $# -eq 1 ]] || usage
version="${1#v}"
[[ $version =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || usage

say() { printf '\n== %s\n' "$*"; }
die() { echo "ERROR: $*" >&2; exit 1; }

remote() {
    local server=$1
    shift
    ssh -n -o ConnectTimeout=10 "wxnadmin@server-${server}" "cd ${DIR} && $*"
}

# docker compose on a server, for the version being deployed whatever its .env says.
compose() {
    local server=$1
    shift
    remote "$server" "WXNOTIFY_VERSION=${version} docker compose $*"
}

pending_migrations() {
    compose a "run --rm --no-deps -T front-end php artisan migrate:status --pending"
}

# The services that run application code against the database, stopped around a migration.
services_to_stop() {
    case $1 in
        a) echo "front-end reverb" ;;
        d) echo "scheduler queue queue-heartbeat" ;;
        c) echo "queue-long" ;;
    esac
}

phase=preparing
pending_before=''

restore_instructions() {
    cat >&2 <<TEXT

The database may be partly migrated, so nothing was restarted. Alerts are NOT being delivered.
  Look:      ssh wxnadmin@server-a, then in ${DIR}: WXNOTIFY_VERSION=${version} docker compose run --rm --no-deps front-end php artisan migrate:status
  Try again: $0 ${version}
  Go back:   restore the backup on server-b (~/wxnotify-backups/), then run 'docker compose start' on servers a, d and c.
TEXT
}

on_exit() {
    local status=$?
    trap - EXIT INT TERM

    if [[ $status -ne 0 && $phase == stopped ]]; then
        local now
        if now=$(pending_migrations) && [[ $now == "$pending_before" ]]; then
            say "Nothing was migrated: starting the previous version again"
            for server in "${APP_SERVERS[@]}"; do
                remote "$server" "docker compose start $(services_to_stop "$server")" || echo "ERROR: run 'docker compose start' on server-${server} by hand" >&2
            done
        else
            restore_instructions
        fi
    elif [[ $status -ne 0 && $phase == migrated ]]; then
        echo "The database is migrated but ${version} is not fully started. Run again: $0 ${version}" >&2
    fi

    exit "$status"
}
trap on_exit EXIT
trap 'exit 130' INT TERM

say "Checking the servers"
for server in a b c d; do
    remote "$server" "test -f compose.yaml" || die "Cannot reach server-${server}, or it has no ${DIR}/compose.yaml. Nothing was changed."
done

running=$(remote a 'docker inspect --format "{{index .Config.Labels \"org.opencontainers.image.version\"}}" $(docker compose ps -q front-end)' || true)
running="${running#v}"
echo "Running now: ${running:-unknown}. Deploying: ${version}."

if [[ -n $running && $running != "$version" && $(printf '%s\n%s\n' "$running" "$version" | sort -V | head -n1) == "$version" ]]; then
    echo "${version} is older than what is running. The database keeps its newer shape, which the older code may not work with."
    read -r -p "Type 'rollback' to continue: " answer || answer=''
    [[ $answer == rollback ]] || die "Stopped. Nothing was changed."
fi

say "Downloading ${version} (the servers keep running)"
for server in "${APP_SERVERS[@]}"; do
    compose "$server" pull || die "Could not download ${version} on server-${server}. Is the release build finished? Nothing was changed."
done

say "Looking for database migrations"
pending_before=$(pending_migrations) || die "Could not read the migration status. Nothing was changed."

if grep -q 'Pending' <<<"$pending_before"; then
    echo "$pending_before"
    echo "Alert delivery and the web app will stop while the database is backed up and migrated."
    read -r -p "Type 'yes' to continue: " answer || answer=''
    [[ $answer == yes ]] || die "Stopped. Nothing was changed."

    say "Stopping delivery and the web app"
    phase=stopped
    for server in d c a; do
        compose "$server" "stop $(services_to_stop "$server")"
    done

    say "Backing up the database on server-b"
    backup="wxnotify-backups/before-${version}-$(date -u +%Y%m%dT%H%M%SZ).dump"
    # umask first, so the dump is private from the moment it exists.
    remote b "umask 077 && mkdir -p ~/wxnotify-backups \
        && WXNOTIFY_VERSION=${version} docker compose exec -T pgsql sh -c 'pg_dump -U \"\$POSTGRES_USER\" -Fc \"\$POSTGRES_DB\"' > ~/${backup}.partial \
        && test -s ~/${backup}.partial && mv ~/${backup}.partial ~/${backup}" \
        || die "The backup failed."
    echo "Saved server-b:~/${backup}"

    say "Migrating"
    compose a "run --rm --no-deps -T front-end php artisan migrate --force" || die "The migration failed."
    phase=migrated
fi

say "Starting ${version}"
compose a "up -d --wait front-end"
compose a "exec -T front-end php artisan view:clear"
compose a "exec -T front-end php artisan settings:clear-cache"
for server in "${APP_SERVERS[@]}"; do
    compose "$server" "up -d --wait"
done
phase=done

# So that a later "docker compose up -d" on a server cannot fall back to another version.
say "Recording ${version} in each server's .env"
edit="s/^WXNOTIFY_VERSION=.*/WXNOTIFY_VERSION=${version}/"
unpinned=()
for server in "${APP_SERVERS[@]}"; do
    remote "$server" "grep -qx 'WXNOTIFY_VERSION=${version}' .env" && continue

    if remote "$server" "test -w .env"; then
        # Written in place: the directory need not be writable, and the file keeps its owner and mode.
        remote "$server" "umask 077 && sed '${edit}' .env > ~/.wxnotify-env && cat ~/.wxnotify-env > .env && rm ~/.wxnotify-env" || unpinned+=("server-${server}")
    else
        echo "server-${server}: .env is not writable by this user, so sudo may ask for your password."
        ssh -t "wxnadmin@server-${server}" "sudo sed -i '${edit}' ${DIR}/.env" || unpinned+=("server-${server}")
    fi
done

say "Done"
for server in "${APP_SERVERS[@]}"; do
    echo "server-${server}:"
    compose "$server" "ps --format '  {{.Service}}: {{.Status}}'"
done

if [[ ${#unpinned[@]} -gt 0 ]]; then
    die "${version} is running, but set WXNOTIFY_VERSION=${version} by hand in ${DIR}/.env on: ${unpinned[*]}"
fi
