#!/bin/sh
# Prepares a wordpress:cli container to run the test suite. Used by CI.
set -eu

PLUGIN_DIR="${1:?Usage: install.sh <plugin directory>}"
WEBP_UPLOADS_VERSION="2.7.1"
WP_ROOT="/var/www/html"

apk add --no-cache -q imagemagick graphicsmagick >/dev/null

# Separate codec packages only exist from Alpine 3.17, which the PHP 7.4 image predates.
apk add --no-cache -q imagemagick-jpeg imagemagick-webp >/dev/null 2>&1 || true

# Imagick and Gmagick crash when loaded into the same PHP process.
if [ "${IME_PHP_EXTENSION:-imagick}" = "gmagick" ]; then
	apk add --no-cache -q --virtual .gmagick-build $PHPIZE_DEPS graphicsmagick-dev libtool >/dev/null
	printf '\n' | pecl install -f gmagick-2.0.6RC1 >/dev/null
	rm -f "$PHP_INI_DIR"/conf.d/*imagick*
	docker-php-ext-enable gmagick
fi

# Extracting the core zip needs more than the default 128M.
php -d memory_limit=512M "$(command -v wp)" core download --path="$WP_ROOT" --version="${WP_VERSION:-latest}" --allow-root --quiet
WP_RESOLVED="$(php -r "include '$WP_ROOT/wp-includes/version.php'; echo \$wp_version;")"

# Core calls a major release "7.2", but wordpress-develop tags it "7.2.0".
if echo "$WP_RESOLVED" | grep -Eq '^[0-9]+\.[0-9]+$'; then
	WP_RESOLVED="$WP_RESOLVED.0"
fi

mkdir -p /wordpress-phpunit
curl -fsSL "https://github.com/WordPress/wordpress-develop/archive/refs/tags/$WP_RESOLVED.tar.gz" \
	| tar -xz -C /wordpress-phpunit --strip-components=3 "wordpress-develop-$WP_RESOLVED/tests/phpunit"

curl -fsSL "https://downloads.wordpress.org/plugin/webp-uploads.$WEBP_UPLOADS_VERSION.zip" -o /tmp/webp-uploads.zip
unzip -q /tmp/webp-uploads.zip -d "$WP_ROOT/wp-content/plugins"

ln -s "$PLUGIN_DIR" "$WP_ROOT/wp-content/plugins/imagemagick-engine"

curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer

cd "$PLUGIN_DIR"
export COMPOSER_ALLOW_SUPERUSER=1

# The lock file targets PHP 8.1, so older versions resolve their own packages.
if php -r 'exit( PHP_VERSION_ID < 80100 ? 0 : 1 );'; then
	composer config platform.php "$(php -r 'echo PHP_VERSION;')"
	composer update --no-interaction --no-progress --quiet
else
	composer install --no-interaction --no-progress --quiet
fi

echo "Ready: WordPress $WP_RESOLVED"
