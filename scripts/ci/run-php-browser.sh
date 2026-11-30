#!/usr/bin/env bash
set -euo pipefail

command="${0##*/}"
root="${WATERLINE_BROWSER_PHP_ROOT:?}"
state="${WATERLINE_BROWSER_PHP_STATE:?}"
image="${WATERLINE_BROWSER_PHP_IMAGE:?}"
profile="${WATERLINE_BROWSER_PHP_PROFILE:?}"
runner="${RUNNER_TEMP:?}"
[[ "$image" =~ ^sha256:[0-9a-f]{64}$ ]]

# Only generated test apps, evidence and temporary Composer state are writable.
options=(--init --cpus 2 --memory 2g --pids-limit 512 --cap-drop ALL
    --security-opt no-new-privileges --read-only --pull never --user "$(id -u):$(id -g)"
    --tmpfs '/tmp:rw,nosuid,nodev,size=128m' --env "HOME=$state/data/home"
    --mount "type=bind,source=$root,target=$root,readonly"
    --mount "type=bind,source=$state/data,target=$state/data")
budget="$runner/request-budget"
legacy="$runner/request-budget-legacy"
embedded="$runner/waterline-consumer"
case "$profile" in
    request-budget)
        options+=(--mount "type=bind,source=$budget,target=$budget"
                  --mount "type=bind,source=$legacy,target=$legacy")
        ;;
    embedded)
        assets="$runner/waterline-qualified-source"
        options+=(--mount "type=bind,source=$embedded,target=$embedded"
                  --mount "type=bind,source=$assets,target=$assets,readonly")
        ;;
    *) exit 2 ;;
esac
if [[ -n "${GITHUB_ACTION_PATH:-}" ]]; then
    options+=(--mount "type=bind,source=$GITHUB_ACTION_PATH,target=$GITHUB_ACTION_PATH,readonly")
fi

declare -A mounted=()
for variable in SSL_CERT_FILE CURL_CA_BUNDLE GIT_SSL_CAINFO COMPOSER_CAFILE \
    REQUESTS_CA_BUNDLE PIP_CERT SSL_CERT_DIR GIT_SSL_CAPATH COMPOSER_CAPATH; do
    selected="${!variable:-}"
    if [[ -n "$selected" ]]; then
        if [[ -z "${mounted[$selected]:-}" ]]; then
            options+=(--mount "type=bind,source=$selected,target=$selected,readonly")
            mounted[$selected]=1
        fi
        options+=(--env "$variable")
    fi
done
for variable in COMPOSER_HOME COMPOSER_CACHE_DIR DW_CI_CA_SHA256 GITHUB_ACTIONS CI TMPDIR TZ \
    GITHUB_WORKSPACE RUNNER_TEMP EXPECTED_CANDIDATE_SOURCE EXPECTED_WATERLINE_VERSION \
    EXPECTED_WATERLINE_SOURCE EXPECTED_WORKFLOW_VERSION EXPECTED_BUDGET_SDK_VERSION \
    EXPECTED_BUDGET_SDK_SOURCE WATERLINE_CONSUMER_ROOT WATERLINE_QUALIFIED_ASSET_ROOT; do
    options+=(--env "$variable")
done

role_settings() {
    role="$1"
    evidence="$budget/request-budget-evidence"
    logfile="$role.log"
    case "$profile:$role" in
        request-budget:host|request-budget:backend) directory="$budget" ;;
        request-budget:legacy-host|request-budget:legacy-backend) directory="$legacy" ;;
        embedded:embedded)
            directory="$embedded"
            evidence="$embedded/published-embedded-evidence"
            logfile=server.log
            ;;
        *) exit 2 ;;
    esac
}

container_id() {
    local id
    id=$(cat "$state/$1.cid")
    [[ "$id" =~ ^[0-9a-f]{64}$ ]]
    printf '%s\n' "$id"
}

if [[ "$command" == waterline-browser-php ]]; then
    operation="${1:?Pass start or stop}"
    shift
    case "$operation" in
        start)
            [[ "$#" == 1 ]]
            role_settings "$1"
            case "$role" in
                backend|legacy-backend)
                    server_network=(--network bridge --publish 127.0.0.1:8080:8080)
                    address=127.0.0.1:8081
                    router=server.php
                    ;;
                host|legacy-host)
                    server_network=(--network "container:$(container_id "${role%host}backend")")
                    address=0.0.0.0:8080
                    router=host.php
                    ;;
                embedded)
                    server_network=(--network bridge --publish 127.0.0.1:8080:8080)
                    address=0.0.0.0:8080
                    router=host.php
                    ;;
            esac
            docker run --detach --cidfile "$state/$role.cid" --name "waterline-php-browser-$role-$BASHPID" \
                "${options[@]}" "${server_network[@]}" --workdir "$directory" "$image" php -S "$address" "$router" >/dev/null
            ;;
        stop)
            failed=0
            for requested_role in "$@"; do
                role_settings "$requested_role"
                [[ -s "$state/$role.cid" ]] || continue
                id=$(container_id "$role")
                mkdir -p "$evidence"
                docker logs "$id" > "$evidence/$logfile" 2>&1 || failed=1
                if docker rm -f "$id" >/dev/null; then
                    rm "$state/$role.cid"
                else
                    failed=1
                fi
            done
            exit "$failed"
            ;;
        *) exit 2 ;;
    esac
    exit 0
fi

case "$PWD" in
    "$root") ;;
    "$budget"|"$legacy") [[ "$profile" == request-budget ]] ;;
    "$embedded") [[ "$profile" == embedded ]] ;;
    *) exit 2 ;;
esac
case "$command" in
    composer) network=bridge ;;
    php)
        network=none
        if [[ "$PWD" == "$legacy" && "$#" == 1 && "$1" == "$root/scripts/ci/legacy-sdk-budget.php" ]]; then
            network="container:$(container_id legacy-backend)"
        fi
        ;;
    *) exit 2 ;;
esac
arguments=()
for argument in "$@"; do
    if [[ "$argument" == "$state/bin/composer" ]]; then
        argument=/usr/local/bin/composer
    fi
    arguments+=("$argument")
done
exec docker run --rm --interactive --name "waterline-php-browser-$command-$BASHPID" \
    "${options[@]}" --network "$network" --workdir "$PWD" "$image" "$command" "${arguments[@]}"
