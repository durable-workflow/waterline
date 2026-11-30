#!/usr/bin/env bash
set -euo pipefail
umask 077

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
profile="${1:?PHP integration profile is required}"
minor="${2:?PHP minor is required}"
[[ "$#" == 2 ]]
case "$profile:$minor" in
    integration:8.1) image=php:8.1.34-cli-bookworm@sha256:482717722f08d9a6c2b4f98c40bfee6d7935bd1a17fef928881ecd5884dfd76e ;;
    integration:8.2|database:8.2|sqlserver:8.2)
        image=php:8.2.36-cli-bookworm@sha256:0a5ed0098915c11e1db8729b81bdb9a1bf12a998cc5e5b2f9a640afb6104dbe1 ;;
    integration:8.3)
        image=php:8.3.37-cli-bookworm@sha256:ab657f49471efd8ec265ce14ee20a855e19aee3f3ed3c55910528dab9fa3ffd8 ;;
    integration:8.4|database:8.4|visual:8.4)
        image=php:8.4.28-cli-bookworm@sha256:85da896b3eeb8bcd83fe612e51a529b7d5983a1fab92ef5f63c7ac6e2842fc46 ;;
    *) printf 'Unsupported PHP version or integration profile\n' >&2; exit 2 ;;
esac
[[ -f "$root/.central-apt-source/docker/apt/require-fixed-bookworm-apt.sh" ]]
[[ "$(git -C "$root/.central-apt-source" rev-parse HEAD)" = 18783be6bef737cc778e4c7282a8797e39daa61a ]]
echo '2a36a2417e8947357ea6f6cbc2f6c53a834f3c069f8013a34d6d861b7123d576  '"$root/.central-apt-source/docker/apt/require-fixed-bookworm-apt.sh" | sha256sum --check --strict

state="$(mktemp -d "${RUNNER_TEMP:?RUNNER_TEMP is required}/waterline-php-integration.XXXXXXXX")"
runtime="waterline-php-integration:$profile-$minor-${GITHUB_RUN_ID:-local}-${GITHUB_RUN_ATTEMPT:-1}"
build_options=(--build-arg "PHP_IMAGE=$image")
case "$profile" in
    database) build_options+=(--build-arg DATABASE_EXTENSIONS=1) ;;
    visual) build_options+=(--build-arg DATABASE_EXTENSIONS=1 --build-arg REDIS_EXTENSION=1) ;;
    sqlserver) build_options+=(--build-arg SQL_SERVER_DRIVER=1) ;;
esac
if [[ "$minor" == 8.1 ]]; then
    # The old official PHP image supplies PHP files only. The SDK recipe uses
    # a fixed Bookworm parent and verifies APT before its first package request.
    sdk=30cff2e176aa75418d307bdc1c26fddcc1f6605e
    [[ "$(git -C "$root/.php81-sdk" rev-parse HEAD)" == "$sdk" ]]
    git -C "$root/.php81-sdk" show "$sdk:docker/php-ci/Dockerfile.81" > "$state/Dockerfile"
    printf '%s\n' 'COPY --from=node@sha256:4b150b48b4116e2a22f2c39cc27025fbf4f153e2078fd3b14d159fdb5c7279da /usr/local/bin/node /usr/local/bin/node' \
        >> "$state/Dockerfile"
else
    cat "$root/docker/php-ci/Dockerfile" "$root/docker/php-ci/integration.Dockerfile" > "$state/Dockerfile"
fi
cp "$root/docker/php-ci/Dockerfile.dockerignore" "$state/Dockerfile.dockerignore"
docker build --file "$state/Dockerfile" "${build_options[@]}" --tag "$runtime" "$root"
runtime_id="$(docker image inspect "$runtime" --format '{{.Id}}')"
docker run --rm --init --name "waterline-php-ci-probe-${minor}-${GITHUB_RUN_ID:-local}" \
    --cpus 1 --memory 512m --pids-limit 64 --network none "$runtime_id" \
    php -r '
        if (PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION !== $argv[1]) { throw new RuntimeException("The PHP matrix minor does not match the image."); }
        foreach (["mbstring", "intl", "bcmath", "sockets", "zip", "curl", "pcntl", "posix", "dom", "xml", "xmlwriter", "pdo_sqlite", "sqlite3"] as $extension) {
            if (!extension_loaded($extension)) { throw new RuntimeException("Missing extension: ".$extension); }
        }
        foreach (["pcntl_fork", "pcntl_waitpid", "pcntl_signal", "pcntl_async_signals", "posix_kill"] as $function) {
            if (!function_exists($function)) { throw new RuntimeException("Missing function: ".$function); }
        }
        if (in_array($argv[2], ["database", "visual"], true) && (!extension_loaded("pdo_mysql") || !extension_loaded("pdo_pgsql"))) {
            throw new RuntimeException("Missing MySQL or PostgreSQL extension.");
        }
        if ($argv[2] === "visual" && phpversion("redis") !== "6.3.0") {
            throw new RuntimeException("Missing reviewed Redis extension.");
        }
        if ($argv[2] === "sqlserver" && phpversion("pdo_sqlsrv") !== "5.12.0") {
            throw new RuntimeException("Missing reviewed SQL Server extension.");
        }
        if (extension_loaded("xdebug") || extension_loaded("pcov")) { throw new RuntimeException("Coverage must remain none."); }
        if (php_ini_loaded_file() !== "/usr/local/etc/php/php.ini") { throw new RuntimeException("Production INI must be loaded."); }
        echo json_encode(["php" => PHP_VERSION, "extensions" => get_loaded_extensions(), "ini" => php_ini_loaded_file(), "coverage" => "none"]), PHP_EOL;
    ' "$minor" "$profile"
printf 'php_ci_image=%s\n' "$runtime_id"

mkdir -p "$state"/{bin,project,data/{home,tmp,composer-home/cache}}
source="$root"
if [[ "$profile" == visual ]]; then source="$(dirname "$root")/sample-app"; fi
# The Laravel matrix contract is tracked under .github and omitted by git archive.
[[ "$(git -C "$source" write-tree)" == "$(git -C "$source" rev-parse 'HEAD^{tree}')" ]]
git -C "$source" checkout-index --all --prefix="$state/project/"
mkdir "$state/project/vendor"
for command in php composer; do
    ln -s "$root/scripts/ci/run-php-integration.sh" "$state/bin/$command"
done
{
    printf 'WATERLINE_INTEGRATION_PHP_IMAGE=%s\nWATERLINE_INTEGRATION_PHP_ROOT=%s\n' "$runtime_id" "$root"
    printf 'WATERLINE_INTEGRATION_PHP_STATE=%s\nWATERLINE_INTEGRATION_PHP_PROJECT=%s\nWATERLINE_INTEGRATION_PHP_PROFILE=%s\n' \
        "$state" "$state/project" "$profile"
    printf 'COMPOSER_HOME=%s\nCOMPOSER_CACHE_DIR=%s\nTMPDIR=%s\n' \
        "$state/data/composer-home" "$state/data/composer-home/cache" "$state/data/tmp"
} >> "${GITHUB_ENV:?}"
printf '%s\n' "$state/bin" >> "${GITHUB_PATH:?}"
