# syntax=docker/dockerfile:1
FROM moodlehq/moodle-php-apache:8.1-bookworm AS moodle-base

WORKDIR /var/www/html
RUN curl --fail --silent --show-error --location --retry 2 --max-time 180 --user-agent MoodleBot/1.0 \
        https://packaging.moodle.org/stable404/moodle-4.4.1.tgz -o /tmp/moodle.tar.gz \
    && echo "fa9cc3ad2326f95e291337b5de627f7b285ac5cbe7986fde9e8d1cb024538ac5  /tmp/moodle.tar.gz" | sha256sum -c - \
    && tar -xzf /tmp/moodle.tar.gz --strip-components=1 \
    && rm /tmp/moodle.tar.gz \
    && echo max_input_vars=5000 > "$PHP_INI_DIR/conf.d/schoollibrary.ini"

RUN curl --fail --silent --show-error --location --retry 2 --max-time 60 --user-agent MoodleBot/1.0 \
        https://packaging.moodle.org/langpack/4.4/ru.zip -o /opt/moodle-ru.zip

COPY docker/config.php ./config.php
COPY --chmod=755 docker/start.sh /usr/local/bin/schoollibrary-start

CMD ["/usr/local/bin/schoollibrary-start"]

FROM moodle-base AS demo

COPY mod/schoollibrary ./mod/schoollibrary
COPY docker/seed.php /opt/schoollibrary/seed.php
