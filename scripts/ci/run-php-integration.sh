#!/usr/bin/env bash
set -euo pipefail

command="${0##*/}"
case "$command" in php|composer) ;; *) echo 'Invoke this launcher as php or composer.' >&2; exit 2 ;; esac
root="${WATERLINE_INTEGRATION_PHP_ROOT:?PHP CI repository root is required}"
state="${WATERLINE_INTEGRATION_PHP_STATE:?PHP CI state directory is required}"
image="${WATERLINE_INTEGRATION_PHP_IMAGE:?PHP CI image is required}"
if [[ ! "$image" =~ ^sha256:[0-9a-f]{64}$ ]]; then
    echo 'PHP CI must use the inspected immutable image config ID.' >&2
    exit 1
fi

options=(--rm --init --interactive --name "waterline-php-integration-$command-$BASHPID"
    --cpus 2 --memory 2g --pids-limit 512 --network host
    --cap-drop ALL --security-opt no-new-privileges --read-only --pull never
    --user "$(id -u):$(id -g)" --workdir "$PWD" --tmpfs '/tmp:rw,nosuid,nodev,size=128m'
    --env "HOME=$state/data/home"
    --mount "type=bind,source=$state,target=$state,readonly"
    --mount "type=bind,source=$state/data,target=$state/data")
project="${WATERLINE_INTEGRATION_PHP_PROJECT:?}"
[[ "$project" == "$state/project" ]]
if [[ "${WATERLINE_INTEGRATION_PHP_PROFILE:?}" == visual ]]; then
    workspace="$(dirname "$root")"
    if [[ "$PWD" != "$workspace/sample-app" ]]; then
        # The Composer verifier resolves its sample-app input from GITHUB_WORKSPACE.
        [[ "$PWD" == "$workspace" && "$command" == php && -n "${GITHUB_ACTION_PATH:-}" \
            && "${1:-}" == "$GITHUB_ACTION_PATH/verify.php" && "${3:-}" == sample-app && "$#" == 3 ]]
    fi
    options+=(--mount "type=bind,source=$project,target=$workspace/sample-app"
        --mount "type=bind,source=$root,target=$root,readonly"
        --mount "type=bind,source=$workspace/workflow,target=$workspace/workflow,readonly")
else
    [[ "$PWD" == "$root" ]]
    options+=(--mount "type=bind,source=$project,target=$root"
        --mount "type=bind,source=$root/scripts/ci/run-php-integration.sh,target=$root/scripts/ci/run-php-integration.sh,readonly")
fi

# Composer's guard is a composite action outside the repository checkout.
if [[ -n "${GITHUB_ACTION_PATH:-}" ]]; then
    options+=(--mount "type=bind,source=$GITHUB_ACTION_PATH,target=$GITHUB_ACTION_PATH,readonly")
fi
declare -A mounted=()
for variable in SSL_CERT_FILE CURL_CA_BUNDLE GIT_SSL_CAINFO COMPOSER_CAFILE \
    REQUESTS_CA_BUNDLE PIP_CERT NPM_CONFIG_CAFILE CARGO_HTTP_CAINFO CARGO_HTTP_PROXY_CAINFO \
    SSL_CERT_DIR GIT_SSL_CAPATH COMPOSER_CAPATH; do
    if [[ -n "${!variable:-}" ]]; then
        selected="${!variable}"
        if [[ -z "${mounted[$selected]:-}" ]]; then
            options+=(--mount "type=bind,source=$selected,target=$selected,readonly")
            mounted[$selected]=1
        fi
        options+=(--env "$variable")
    fi
done

# Pass only the build/test configuration consumed by the caller.
while IFS= read -r variable; do
    case "$variable" in
        APP_*|DB_*|TESTBENCH_*|SHARED_DB_*|REDIS_*|CACHE_*|QUEUE_*|SESSION_*|MAIL_*|BCRYPT_ROUNDS|\
        COMPOSER_HOME|COMPOSER_CACHE_DIR|COMPOSER_MAX_PARALLEL_*|COMPOSER_IPRESOLVE|\
        WATERLINE_ACCESS_MODE|WATERLINE_BACKEND|WATERLINE_LOCALE|WATERLINE_SERVER_ENDPOINT|WATERLINE_SERVER_TOKEN|\
        COMPOSER_MEMORY_LIMIT|WORKFLOW_VERSION|DW_CI_CA_SHA256|GITHUB_ACTIONS|CI|TMPDIR|TZ)
            options+=(--env "$variable") ;;
        *) ;; # Host credentials and unrelated configuration stay outside.
    esac
done < <(compgen -e)

# The host verifier discovers the launcher, but must inspect the real PHAR.
arguments=()
for argument in "$@"; do
    if [[ "$argument" == "$state/bin/composer" ]]; then
        argument=/usr/local/bin/composer
    fi
    arguments+=("$argument")
done
exec docker run "${options[@]}" "$image" "$command" "${arguments[@]}"
