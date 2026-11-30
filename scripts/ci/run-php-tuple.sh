#!/usr/bin/env bash
set -euo pipefail

command="${0##*/}"
root="${WATERLINE_TUPLE_PHP_ROOT:?}"
state="${WATERLINE_TUPLE_PHP_STATE:?}"
image="${WATERLINE_TUPLE_PHP_IMAGE:?}"
[[ "$image" =~ ^sha256:[0-9a-f]{64}$ && ( "$PWD" == "$root" || "$PWD" == "$root/server" ) ]]
case "$command" in
    php|composer) network=bridge ;;
    waterline-tuple)
        [[ "$PWD" == "$root" && "$#" == 1 && "$1" == scripts/ci/service-capacity-tuple.sh ]]
        command=bash
        network=none
        ;;
    *) exit 2 ;;
esac

options=(--rm --init --interactive --name "waterline-tuple-ci-$command-$BASHPID"
    --cpus 2 --memory 2g --pids-limit 512 --cap-drop ALL --security-opt no-new-privileges
    --read-only --pull never --user "$(id -u):$(id -g)" --workdir "$PWD" --network "$network"
    --tmpfs '/tmp:rw,nosuid,nodev,size=128m' --env "HOME=$state/data/home"
    --env "INTEGRATION_SERVER_SOURCE_PATH=$root/server"
    --mount "type=bind,source=$state/project,target=$root"
    --mount "type=bind,source=$state/data,target=$state/data")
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
for variable in COMPOSER_HOME COMPOSER_CACHE_DIR DW_CI_CA_SHA256 GITHUB_ACTIONS CI TMPDIR TZ; do
    options+=(--env "$variable")
done

arguments=()
for argument in "$@"; do
    if [[ "$argument" == "$state/bin/composer" ]]; then
        argument=/usr/local/bin/composer
    fi
    arguments+=("$argument")
done
exec docker run "${options[@]}" "$image" "$command" "${arguments[@]}"
