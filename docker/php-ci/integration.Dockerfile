ARG DATABASE_EXTENSIONS=0
RUN if [ "$DATABASE_EXTENSIONS" = 1 ]; then \
        sh /usr/local/share/durable-workflow/php-ci/brotli/install-vendor.sh \
            /usr/local/share/durable-workflow/php-ci/brotli libpq-dev \
        && docker-php-ext-install -j2 pdo_mysql pdo_pgsql \
        && rm -rf /var/lib/apt/lists/*; \
    fi

ARG REDIS_EXTENSION=0
RUN if [ "$REDIS_EXTENSION" = 1 ]; then \
        set -eu; \
        work=$(mktemp -d); \
        curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' \
            https://codeload.github.com/phpredis/phpredis/tar.gz/df4fab2de7fc327c54c94a13af2b9542e4fbd720 \
            --output "$work/phpredis.tar.gz"; \
        printf '%s  %s\n' 79ecabd899e50a6efa56d9fc28a987a25d78deecc32fdd0fa9840b1b3d83740e "$work/phpredis.tar.gz" | sha256sum --check --strict; \
        tar -xzf "$work/phpredis.tar.gz" -C "$work" --strip-components=1; \
        (cd "$work" && phpize && ./configure && make -j2 && make install); \
        docker-php-ext-enable redis; \
        rm -rf "$work"; \
    fi

ARG SQL_SERVER_DRIVER=0
RUN if [ "$SQL_SERVER_DRIVER" = 1 ]; then \
        set -eu; \
        test "$(dpkg --print-architecture)" = amd64; \
        test "$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')" = 8.2; \
        work=$(mktemp -d); \
        curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' \
            https://packages.microsoft.com/debian/12/prod/pool/main/m/msodbcsql18/msodbcsql18_18.7.2.1-1_amd64.deb \
            --output "$work/msodbcsql18.deb"; \
        printf '%s  %s\n' c739ba71614ca757ff8946d1c5723725c326720906b410daee155ce79fa816fa "$work/msodbcsql18.deb" | sha256sum --check --strict; \
        ACCEPT_EULA=Y sh /usr/local/share/durable-workflow/php-ci/brotli/install-vendor.sh \
            /usr/local/share/durable-workflow/php-ci/brotli "$work/msodbcsql18.deb"; \
        odbcinst -q -d -n 'ODBC Driver 18 for SQL Server'; \
        curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' \
            https://github.com/microsoft/msphpsql/releases/download/v5.12.0/Linux_5.12.0RTW.tar.gz \
            --output "$work/msphpsql.tar.gz"; \
        printf '%s  %s\n' 76a16b8833d90b031484d498a34891bb2ccd65d407fea7935d59ef99cc5dcd8f "$work/msphpsql.tar.gz" | sha256sum --check --strict; \
        tar -xOzf "$work/msphpsql.tar.gz" ./Linux/PDO_SQLSRV_8.2_NTS.so > "$(php-config --extension-dir)/pdo_sqlsrv.so"; \
        docker-php-ext-enable pdo_sqlsrv; \
        php -r 'exit(phpversion("pdo_sqlsrv") === "5.12.0" ? 0 : 1);'; \
        rm -rf "$work" /var/lib/apt/lists/*; \
    fi
