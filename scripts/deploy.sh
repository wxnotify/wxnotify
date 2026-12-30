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
# Owns ${DIR} and is in the docker group, so nothing here needs sudo.
SSH_USER=www-data
APP_SERVERS=(a d c)
# Versions of each image left on a server, so going back does not need a download.
KEEP_VERSIONS=4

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
    ssh -n -o ConnectTimeout=10 "${SSH_USER}@server-${server}" "cd ${DIR} && $*"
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
  Look:      ssh ${SSH_USER}@server-a, then in ${DIR}: WXNOTIFY_VERSION=${version} docker compose run --rm --no-deps front-end php artisan migrate:status
  Try again: $0 ${version}
  Go back:   restore the backup on server-b (${DIR}/backups/), then run 'docker compose start' on servers a, d and c.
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
    remote "$server" "test -f compose.yaml" || die "Cannot reach server-${server} as ${SSH_USER}, or it has no ${DIR}/compose.yaml. Nothing was changed."
done
for server in "${APP_SERVERS[@]}"; do
    remote "$server" "test -w .env" || die "${SSH_USER} cannot write ${DIR}/.env on server-${server}. Nothing was changed."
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
    backup="backups/before-${version}-$(date -u +%Y%m%dT%H%M%SZ).dump"
    # umask first, so the dump is private from the moment it exists. zstd:1 because the default is slow on the
    # stored product text, and delivery is stopped while this runs.
    remote b "umask 077 && mkdir -p backups \
        && WXNOTIFY_VERSION=${version} docker compose exec -T pgsql sh -c 'pg_dump -U \"\$POSTGRES_USER\" -Fc -Z zstd:1 \"\$POSTGRES_DB\"' > ${backup}.partial \
        && test -s ${backup}.partial && mv ${backup}.partial ${backup}" \
        || die "The backup failed."
    echo "Saved server-b:${DIR}/${backup}"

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
unpinned=()
for server in "${APP_SERVERS[@]}"; do
    remote "$server" "grep -qx 'WXNOTIFY_VERSION=${version}' .env" && continue
    remote "$server" "sed -i 's/^WXNOTIFY_VERSION=.*/WXNOTIFY_VERSION=${version}/' .env" || unpinned+=("server-${server}")
done

# Old images fill the disk, and a full disk stops the next deploy. Only tags are removed that are older than the
# newest ${KEEP_VERSIONS} versions of each of our images; the one just deployed always stays. A failure here is
# only reported: the new version is already running.
remove_old_images() {
    local server=$1 images old

    images=$(remote "$server" "docker images --format '{{.Repository}} {{.Tag}}'") || return 1
    # Ours are the images that have the deployed version; other tags on the server are left alone.
    old=$(awk -v deployed="$version" '
            $2 == deployed { ours[$1] = 1 }
            $2 ~ /^[0-9]+\.[0-9]+\.[0-9]+$/ { line[NR] = $1 " " $2 }
            END { for (n in line) { split(line[n], part, " "); if (part[1] in ours) print line[n] } }
        ' <<<"$images" \
        | sort -k1,1 -k2,2Vr \
        | awk -v keep="$KEEP_VERSIONS" -v deployed="$version" '++seen[$1] > keep && $2 != deployed { print $1 ":" $2 }' \
        | tr '\n' ' ')

    if [[ -n $old ]]; then
        remote "$server" "docker rmi ${old% }" || return 1
    fi

    # Untagged leftovers of earlier pulls.
    remote "$server" "docker image prune -f"
}

say "Removing old images"
for server in "${APP_SERVERS[@]}"; do
    remove_old_images "$server" || echo "WARNING: could not remove old images on server-${server}" >&2
done

say "Done"
for server in "${APP_SERVERS[@]}"; do
    echo "server-${server}:"
    compose "$server" "ps --format '  {{.Service}}: {{.Status}}'"
done

if [[ ${#unpinned[@]} -gt 0 ]]; then
    die "${version} is running, but set WXNOTIFY_VERSION=${version} by hand in ${DIR}/.env on: ${unpinned[*]}"
fi
