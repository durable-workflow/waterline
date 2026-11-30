#!/usr/bin/env bash
set -euo pipefail
umask 077

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)"
profile="${1:?Pass request-budget or embedded}"
[[ "$#" == 1 ]]
case "$profile" in
    request-budget) mkdir -p "$RUNNER_TEMP"/{request-budget,request-budget-legacy} ;;
    embedded) mkdir -p "$RUNNER_TEMP/waterline-consumer" ;;
    *) exit 2 ;;
esac
image="$(python3 -I -S -c 'import json,sys; print(json.load(open(sys.argv[1]))["8.3"])' \
    "$root/scripts/ci/php-container-images.json")"
[[ "$image" =~ ^php:8\.3\.[0-9]+-cli-bookworm@sha256:[0-9a-f]{64}$ ]]
apt="$root/.central-apt-source/docker/apt/require-fixed-bookworm-apt.sh"
[[ "$(git -C "$root/.central-apt-source" rev-parse HEAD)" == 18783be6bef737cc778e4c7282a8797e39daa61a ]]
printf '%s  %s\n' 2a36a2417e8947357ea6f6cbc2f6c53a834f3c069f8013a34d6d861b7123d576 "$apt" | sha256sum --check --strict

tag="waterline-browser-php:$profile-${GITHUB_RUN_ID:-local}-${GITHUB_RUN_ATTEMPT:-1}"
docker build --file "$root/docker/php-ci/Dockerfile" --build-arg "PHP_IMAGE=$image" --tag "$tag" "$root"
runtime="$(docker image inspect "$tag" --format '{{.Id}}')"
[[ "$runtime" =~ ^sha256:[0-9a-f]{64}$ ]]

state="$(mktemp -d "${RUNNER_TEMP:?}/waterline-browser-php.XXXXXXXX")"
mkdir -p "$state"/{bin,data/{home,tmp,composer-home/cache}}
for command in php composer waterline-browser-php; do
    ln -s "$root/scripts/ci/run-php-browser.sh" "$state/bin/$command"
done
{
    printf 'WATERLINE_BROWSER_PHP_IMAGE=%s\nWATERLINE_BROWSER_PHP_ROOT=%s\n' "$runtime" "$root"
    printf 'WATERLINE_BROWSER_PHP_STATE=%s\nWATERLINE_BROWSER_PHP_PROFILE=%s\n' "$state" "$profile"
    printf 'COMPOSER_HOME=%s\nCOMPOSER_CACHE_DIR=%s\nTMPDIR=%s\n' \
        "$state/data/composer-home" "$state/data/composer-home/cache" "$state/data/tmp"
} >> "${GITHUB_ENV:?}"
printf '%s\n' "$state/bin" >> "${GITHUB_PATH:?}"
