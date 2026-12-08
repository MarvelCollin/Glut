#!/bin/sh
set -e
cd /var/www/html
until wp db check >/dev/null 2>&1; do sleep 2; done
if ! wp core is-installed 2>/dev/null; then
  wp core install --url="$WP_URL" --title="Glut Sauna & Kaltbad" --admin_user="$WP_ADMIN_USER" --admin_password="$WP_ADMIN_PASSWORD" --admin_email="$WP_ADMIN_EMAIL" --skip-email
fi
wp option update blogdescription "Wood-fired sauna and Elbe cold plunge in Hamburg-Altona"
wp option update timezone_string "Europe/Berlin"
wp option update date_format "j F Y"
wp option update time_format "H:i"
wp option update start_of_week 1
wp option update glut_house_address "Glut Sauna & Kaltbad, Grosse Elbstrasse 212, 22767 Hamburg"
wp rewrite structure '/%postname%/' --hard
wp plugin install woocommerce woocommerce-gateway-stripe woocommerce-paypal-payments limit-login-attempts-reloaded cache-enabler --activate
wp plugin activate glut-classes
wp theme activate glut
wp plugin delete akismet hello 2>/dev/null || true
wp theme delete twentytwentythree twentytwentyfour 2>/dev/null || true
for f in /scripts/setup-*.php; do echo "== $f"; wp eval-file "$f"; done
wp glut generate
wp cache-enabler clear 2>/dev/null || true
wp rewrite flush --hard
echo done
