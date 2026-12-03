# syntax=docker/dockerfile:1
ARG MOODLE_PHP_IMAGE=moodlehq/moodle-php-apache:8.1-bookworm
FROM scratch AS moodle-downloads
COPY docker/Dockerfile /Dockerfile

FROM ${MOODLE_PHP_IMAGE} AS moodle-base

ARG MOODLE_BRANCH=404
ARG MOODLE_RELEASE=4.4.1
ARG MOODLE_SHA256=fa9cc3ad2326f95e291337b5de627f7b285ac5cbe7986fde9e8d1cb024538ac5
ARG MOODLE_LANG_BRANCH=4.4
ARG MOODLE_WEBROOT=.
ENV SCHOOLLIBRARY_MODULE_PATH=${MOODLE_WEBROOT}/mod/schoollibrary

WORKDIR /var/www/html
RUN --mount=type=bind,from=moodle-downloads,target=/tmp/downloads \
    if [ -f "/tmp/downloads/moodle-${MOODLE_RELEASE}.tgz" ]; then \
        cp "/tmp/downloads/moodle-${MOODLE_RELEASE}.tgz" /tmp/moodle.tar.gz; \
    else \
        curl --fail --silent --show-error --location --retry 2 --max-time 180 --user-agent MoodleBot/1.0 \
            "https://packaging.moodle.org/stable${MOODLE_BRANCH}/moodle-${MOODLE_RELEASE}.tgz" -o /tmp/moodle.tar.gz; \
    fi \
    && echo "${MOODLE_SHA256}  /tmp/moodle.tar.gz" | sha256sum -c - \
    && tar -xzf /tmp/moodle.tar.gz --strip-components=1 \
    && rm /tmp/moodle.tar.gz \
    && test -d "${MOODLE_WEBROOT}/mod" \
    && echo max_input_vars=5000 > "$PHP_INI_DIR/conf.d/schoollibrary.ini"

RUN --mount=type=bind,from=moodle-downloads,target=/tmp/downloads \
    if [ -f "/tmp/downloads/ru-${MOODLE_LANG_BRANCH}.zip" ]; then \
        cp "/tmp/downloads/ru-${MOODLE_LANG_BRANCH}.zip" /opt/moodle-ru.zip; \
    else \
        curl --fail --silent --show-error --location --retry 2 --max-time 60 --user-agent MoodleBot/1.0 \
            "https://packaging.moodle.org/langpack/${MOODLE_LANG_BRANCH}/ru.zip" -o /opt/moodle-ru.zip; \
    fi

COPY docker/config.php ./config.php
COPY --chmod=755 docker/start.sh /usr/local/bin/schoollibrary-start
COPY docker/seed.php /opt/schoollibrary/seed.php

CMD ["/usr/local/bin/schoollibrary-start"]

FROM moodle-base AS demo

COPY mod/schoollibrary ${SCHOOLLIBRARY_MODULE_PATH}
