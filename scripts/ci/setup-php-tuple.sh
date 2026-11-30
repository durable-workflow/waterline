#!/usr/bin/env bash
set -euo pipefail
umask 077

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)"
image="$(python3 -I -S -c 'import json,sys; print(json.load(open(sys.argv[1]))["8.3"])' \
    "$root/scripts/ci/php-container-images.json")"
[[ "$image" =~ ^php:8\.3\.[0-9]+-cli-bookworm@sha256:[0-9a-f]{64}$ ]]
apt="$root/.central-apt-source/docker/apt/require-fixed-bookworm-apt.sh"
[[ "$(git -C "$root/.central-apt-source" rev-parse HEAD)" == 18783be6bef737cc778e4c7282a8797e39daa61a ]]
printf '%s  %s\n' 2a36a2417e8947357ea6f6cbc2f6c53a834f3c069f8013a34d6d861b7123d576 "$apt" | sha256sum --check --strict
server=62344aadb8bc554ad3914ecaf68b974fec8b405c
[[ "$(git -C "$root/server" rev-parse HEAD)" == "$server" ]]

tag="waterline-tuple-php:${GITHUB_RUN_ID:-local}-${GITHUB_RUN_ATTEMPT:-1}"
docker build --file "$root/docker/php-ci/Dockerfile" --build-arg "PHP_IMAGE=$image" --tag "$tag" "$root"
runtime="$(docker image inspect "$tag" --format '{{.Id}}')"
[[ "$runtime" =~ ^sha256:[0-9a-f]{64}$ ]]

# Composer and Laravel write their own staged trees. The host checkouts and
# launchers stay outside the writeable bind mounts.
state="$(mktemp -d "${RUNNER_TEMP:?}/waterline-tuple-php.XXXXXXXX")"
mkdir -p "$state"/{bin,data/{home,tmp,composer-home/cache},project/server}
git -C "$root" archive HEAD | tar -x -C "$state/project"
git -C "$root/server" archive "$server" | tar -x -C "$state/project/server"
for file in composer.json scripts/ci/service-capacity-tuple.sh tests/Feature/ServerIntegrationTest.php server/artisan server/composer.json; do
    [[ -f "$state/project/$file" ]]
done
for command in php composer waterline-tuple; do
    ln -s "$root/scripts/ci/run-php-tuple.sh" "$state/bin/$command"
done
{
    printf 'WATERLINE_TUPLE_PHP_IMAGE=%s\nWATERLINE_TUPLE_PHP_ROOT=%s\nWATERLINE_TUPLE_PHP_STATE=%s\n' "$runtime" "$root" "$state"
    printf 'COMPOSER_HOME=%s\nCOMPOSER_CACHE_DIR=%s\nTMPDIR=%s\n' \
        "$state/data/composer-home" "$state/data/composer-home/cache" "$state/data/tmp"
} >> "${GITHUB_ENV:?}"
printf '%s\n' "$state/bin" >> "${GITHUB_PATH:?}"
