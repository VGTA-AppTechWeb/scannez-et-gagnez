# Scannez & Gagnez : PHP 8.3 + Apache, seul le dossier public/ est servi.
FROM php:8.3-apache

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && { echo 'expose_php = Off'; echo 'session.cookie_httponly = 1'; } > "$PHP_INI_DIR/conf.d/scannez.ini" \
 && sed -ri 's!/var/www/html!/var/www/scannez/public!g' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /var/www/scannez>\n    AllowOverride All\n</Directory>\nServerTokens Prod\nServerSignature Off\n' \
      > /etc/apache2/conf-available/zz-scannez.conf \
 && a2enconf zz-scannez

WORKDIR /var/www/scannez
COPY --chown=root:root . /var/www/scannez
RUN rm -f /var/www/scannez/config.php && mkdir -p /var/www/scannez/donnees

# Les données (volume) doivent appartenir à l'utilisateur d'Apache
CMD ["sh", "-c", "chown -R www-data:www-data /var/www/scannez/donnees && exec apache2-foreground"]
