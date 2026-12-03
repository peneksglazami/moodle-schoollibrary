#!/bin/sh
set -eu

install -d -o www-data -g www-data -m 2770 /var/moodledata /var/moodledata/lang

if [ "${1:-}" = "--with-package-demo" ]; then
    test -f /opt/schoollibrary-package/version.php
    if [ ! -e "$SCHOOLLIBRARY_MODULE_PATH" ]; then
        package_stage=$(mktemp -d "${SCHOOLLIBRARY_MODULE_PATH}.XXXXXX")
        trap 'rm -rf -- "$package_stage"' EXIT
        cp -R /opt/schoollibrary-package "$package_stage/schoollibrary"
        mv -T "$package_stage/schoollibrary" "$SCHOOLLIBRARY_MODULE_PATH"
        rmdir "$package_stage"
        trap - EXIT
    fi
    diff -qr /opt/schoollibrary-package "$SCHOOLLIBRARY_MODULE_PATH"
fi

if [ ! -f /var/moodledata/lang/ru/langconfig.php ]; then
    langdir=$(runuser -u www-data -- mktemp -d /var/moodledata/lang/.ru.XXXXXX)
    trap 'rm -rf -- "$langdir"' EXIT
    runuser -u www-data -- unzip -q /opt/moodle-ru.zip -d "$langdir"
    test -f "$langdir/ru/langconfig.php"
    runuser -u www-data -- mv -T "$langdir/ru" /var/moodledata/lang/ru
    rm -rf -- "$langdir"
    trap - EXIT
fi

database_version=$(runuser -u www-data -- php -r '
    define("CLI_SCRIPT", true);
    require "config.php";
    $version = $DB->get_manager()->table_exists("config") ? $DB->get_field("config", "value", ["name" => "version"]) : false;
    if (!$version && $DB->get_tables()) {
        fwrite(STDERR, "The Moodle database contains tables but has no core version.\n"
            . "Stop this Compose project and retry with a new project name and fresh volumes. See README.md.\n");
        exit(1);
    }
    echo $version;
')

if [ -z "$database_version" ]; then
    runuser -u www-data -- php admin/cli/install_database.php \
        --agree-license --lang=en --fullname="School Library Demo" --shortname="School Library" \
        --adminuser=admin --adminpass='DemoLibrary1!' --adminemail=admin@example.test
elif [ "${1:-}" != "--without-demo" ]; then
    runuser -u www-data -- php admin/cli/upgrade.php --non-interactive
fi

if [ "${1:-}" != "--without-demo" ]; then
    runuser -u www-data -- php /opt/schoollibrary/seed.php
fi
exec apache2-foreground
