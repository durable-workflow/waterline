FROM composer:2.10.3@sha256:da624c2c705d54e2f5a9bb77a5dc6c7d091711433ebefd7035672e84c2010fee AS vendor

COPY docker/verify-ca-trust.php docker/verify-brotli.php docker/verify-curl.php /usr/local/share/waterline/
RUN php /usr/local/share/waterline/verify-ca-trust.php /usr/bin/composer \
    && apk add --no-cache --upgrade 'brotli-libs>=1.2.1-r0' \
    && apk add --no-cache --upgrade 'curl>=8.23.0-r0' 'libcurl>=8.23.0-r0' \
    && php /usr/local/share/waterline/verify-curl.php \
    && php /usr/local/share/waterline/verify-brotli.php \
    && php /usr/local/share/waterline/verify-ca-trust.php /usr/bin/composer

WORKDIR /build/standalone
COPY standalone/composer.json standalone/composer.lock ./
RUN test ! -e vendor && test ! -L vendor \
    && waterline_composer_cache="$(composer config --no-plugins cache-dir)" \
    && printf '%s cache_directory=%s\n' \
        'waterline-build: fresh_vendor=true composer_install_no_plugins_flag=false' \
        "$waterline_composer_cache" \
    && if [ -e "$waterline_composer_cache" ]; then \
        printf 'waterline-build: cache_directory_present_before_install=true\n'; \
       else \
        printf 'waterline-build: cache_directory_present_before_install=false\n'; \
       fi
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --optimize-autoloader
COPY app /build/standalone/waterline/app
RUN composer dump-autoload \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --optimize \
    && php -r '\
        require "vendor/autoload.php"; \
        $manifest = json_decode(file_get_contents("composer.json"), true, flags: JSON_THROW_ON_ERROR); \
        $expectedSdk = $manifest["require"]["durable-workflow/sdk"] ?? null; \
        $actualSdk = Composer\InstalledVersions::getPrettyVersion("durable-workflow/sdk"); \
        $controller = new ReflectionClass(Waterline\Http\Controllers\Remote\RemoteWorkflowsController::class); \
        $presenter = new ReflectionClass(Waterline\Support\WorkflowStreamPresenter::class); \
        $sourceRoot = realpath("waterline/app").DIRECTORY_SEPARATOR; \
        foreach ([$controller, $presenter] as $class) { \
            $file = $class->getFileName(); \
            if (!is_string($file) || !str_starts_with(realpath($file), $sourceRoot)) { \
                fwrite(STDERR, "Waterline runtime class escaped the candidate source tree.\n"); \
                exit(1); \
            } \
        } \
        if ($actualSdk !== $expectedSdk || !method_exists(DurableWorkflow\Client::class, "listWorkflowStreams")) { \
            fwrite(STDERR, "The packaged SDK does not satisfy the candidate Workflow Streams contract.\n"); \
            exit(1); \
        }'

# On 2026-12-20 Alpine v3.24 served sqlite 3.54.1-r1 (CVE-2026-119586) and
# busybox 1.37.0-r35 (CVE-2026-124747, CVE-2026-38754) for x86_64, but only
# sqlite 3.54.1-r0 and busybox 1.37.0-r32 for aarch64. This stage builds both on
# each architecture from Alpine's own 3.24-stable recipes, kept byte for byte in
# docker/aports: main/sqlite from aports commit
# 89bcb58d7a77890bb005e6d62cb20731fa2c0c02 and main/busybox from aports commit
# 6886ccb041fe43c9cf0f1a76ad3d9a1f2a24785c. docker/aports/SHA256SUMS pins every
# file, and abuild checks every source against the APKBUILD's sha512sums,
# whether it comes from Alpine's distfiles mirror or from upstream.
FROM php:8.3.37-cli-alpine@sha256:63f02eda801a17401962739d9bc934dbbe6658e592efef5a048d04ab2f8da619 AS alpine-packages

COPY docker/verify-ca-trust.php docker/verify-brotli.php docker/verify-curl.php /usr/local/share/waterline/
COPY docker/aports /build/aports
RUN php /usr/local/share/waterline/verify-ca-trust.php \
    && apk add --no-cache --upgrade 'brotli-libs>=1.2.1-r0' \
    && apk add --no-cache --upgrade 'curl>=8.23.0-r0' 'libcurl>=8.23.0-r0' \
    && php /usr/local/share/waterline/verify-curl.php \
    && php /usr/local/share/waterline/verify-brotli.php \
    && cd /build/aports \
    && sha256sum -c SHA256SUMS \
    && test "$(find main -type f | wc -l)" = "$(wc -l < SHA256SUMS)" \
    && apk add --no-cache abuild build-base readline-dev perl linux-headers 'openssl-dev>3' utmps-dev utmps-static zip \
    && USER=waterline-image abuild-keygen -a -n \
    && cp /root/.abuild/*.rsa.pub /etc/apk/keys/ \
    && for aport in sqlite busybox; do \
        (cd "/build/aports/main/$aport" && REPODEST=/build/packages \
            DISTFILES_MIRROR=https://distfiles.alpinelinux.org/distfiles/v3.24 abuild -F) || exit 1; \
       done \
    && mkdir /build/out \
    && for package in sqlite-libs-3.54.1-r1 sqlite-dev-3.54.1-r1 sqlite-3.54.1-r1 \
        busybox-1.37.0-r35 busybox-binsh-1.37.0-r35 ssl_client-1.37.0-r35; do \
        cp "/build/packages/main/$(apk --print-arch)/$package.apk" /build/out/ || exit 1; \
       done \
    && cp /root/.abuild/*.rsa.pub /build/out/

FROM php:8.3.37-cli-alpine@sha256:63f02eda801a17401962739d9bc934dbbe6658e592efef5a048d04ab2f8da619

COPY docker/verify-ca-trust.php docker/verify-brotli.php docker/verify-curl.php /usr/local/share/waterline/

# The busybox and sqlite packages come from the alpine-packages stage through a
# bind mount, so neither they nor that stage's signing key stay in an image layer.
RUN --mount=type=bind,from=alpine-packages,source=/build/out,target=/tmp/alpine-packages \
    php -r 'exit(PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 3 && PHP_VERSION_ID >= 80337 ? 0 : 1);' \
    && php /usr/local/share/waterline/verify-ca-trust.php \
    && apk add --no-cache --upgrade 'brotli-libs>=1.2.1-r0' \
    && apk add --no-cache --upgrade 'curl>=8.23.0-r0' 'libcurl>=8.23.0-r0' \
    && apk add --no-cache --upgrade 'libxml2>=2.13.9-r5' \
    && apk add --no-cache --upgrade 'libcrypto3>=3.5.9-r2' 'libssl3>=3.5.9-r2' 'openssl>=3.5.9-r2' \
    && cp /tmp/alpine-packages/*.rsa.pub /etc/apk/keys/ \
    && apk add --no-cache /tmp/alpine-packages/busybox-1.37.0-r35.apk /tmp/alpine-packages/busybox-binsh-1.37.0-r35.apk /tmp/alpine-packages/ssl_client-1.37.0-r35.apk \
    && apk add --no-cache --upgrade 'busybox>=1.37.0-r35' 'busybox-binsh>=1.37.0-r35' 'ssl_client>=1.37.0-r35' \
    && apk add --no-cache /tmp/alpine-packages/sqlite-libs-3.54.1-r1.apk \
    && apk add --no-cache --upgrade 'sqlite-libs>=3.54.1-r1' \
    && php /usr/local/share/waterline/verify-curl.php \
    && php /usr/local/share/waterline/verify-brotli.php \
    && apk add --no-cache libpq libzip oniguruma sqlite-libs su-exec \
    && apk add --no-cache --virtual .build-deps libpq-dev libzip-dev oniguruma-dev /tmp/alpine-packages/sqlite-dev-3.54.1-r1.apk /tmp/alpine-packages/sqlite-3.54.1-r1.apk \
    && docker-php-ext-install mbstring pdo_mysql pdo_pgsql pdo_sqlite zip \
    && apk del .build-deps \
    && apk list -I sqlite-libs | grep -q "^sqlite-libs-3\.54\.1-r1 " \
    && for package in busybox busybox-binsh ssl_client; do \
        apk list -I "$package" | grep -q "^$package-1\.37\.0-r35 " || exit 1; \
       done \
    && ! apk info -e sqlite sqlite-dev \
    && for key in /tmp/alpine-packages/*.rsa.pub; do rm "/etc/apk/keys/${key##*/}"; done \
    && php /usr/local/share/waterline/verify-ca-trust.php \
    && php /usr/local/share/waterline/verify-curl.php \
    && php /usr/local/share/waterline/verify-brotli.php

WORKDIR /app
COPY standalone /app
COPY --from=vendor /build/standalone/vendor /app/vendor
COPY app /app/waterline/app
COPY config /app/waterline/config
COPY database /app/waterline/database
COPY public /app/waterline/public
COPY resources /app/waterline/resources
COPY routes /app/waterline/routes
COPY public /app/public/vendor/waterline

RUN php -r 'require "/app/vendor/autoload.php";' \
    && chmod +x /app/artisan /app/entrypoint.sh \
    && mkdir -p /data /app/bootstrap/cache /app/storage/framework/cache/data /app/storage/framework/sessions /app/storage/framework/views /app/storage/logs \
    && chown -R www-data:www-data /app/bootstrap/cache /app/storage /data

ENV APP_ENV=production \
    APP_DEBUG=false \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/data/waterline.sqlite \
    PORT=8080 \
    WATERLINE_BACKEND=service \
    WATERLINE_PATH=waterline

VOLUME ["/data"]
EXPOSE 8080
STOPSIGNAL SIGTERM

HEALTHCHECK --interval=5s --timeout=2s --start-period=5s --retries=5 \
    CMD php -r '$c=@file_get_contents("http://127.0.0.1:".(getenv("PORT")?:"8080")."/up"); exit($c===false?1:0);'

ARG WATERLINE_VERSION=0.0.0-dev
ARG SOURCE_COMMIT=0000000000000000000000000000000000000000

LABEL org.opencontainers.image.revision="$SOURCE_COMMIT" \
    dev.durable-workflow.release.tag="$WATERLINE_VERSION"

ENTRYPOINT ["/app/entrypoint.sh"]
