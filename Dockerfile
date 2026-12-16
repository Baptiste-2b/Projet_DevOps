# Image de l'application : PHP 8.3 + Apache, exécutée SANS root.
FROM php:8.3-apache

# Correctifs de sécurité Debian publiés depuis la construction de l'image de base
# (sans eux, Trivy trouve des vulnérabilités critiques déjà corrigées).
# La CI passe la date du jour dans APT_CACHE_BUST : la couche est refaite une fois par jour.
ARG APT_CACHE_BUST=none
RUN echo "Mises à jour du ${APT_CACHE_BUST}" \
 && apt-get update \
 && apt-get upgrade -y --no-install-recommends \
 && rm -rf /var/lib/apt/lists/*

# Extension MariaDB/MySQL, puis retrait des outils de compilation (gcc, make,
# en-têtes du noyau…) : inutiles une fois l'extension compilée, ils grossissent
# l'image et apportent leurs propres vulnérabilités.
# php.ini de production, Apache sur le port 8080 (un utilisateur non-root ne peut
# pas écouter sur le port 80).
RUN docker-php-ext-install pdo_mysql \
 && apt-get purge -y --auto-remove $PHPIZE_DEPS libc6-dev libcrypt-dev rpcsvc-proto linux-libc-dev \
 && rm -rf /var/lib/apt/lists/* \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && sed -ri 's/^expose_php = On/expose_php = Off/' "$PHP_INI_DIR/php.ini" \
 && sed -ri 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
 && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/000-default.conf \
 && chown -R www-data:www-data /var/run/apache2 /var/lock/apache2 /var/log/apache2

# « zz- » : chargée après security.conf pour pouvoir la surcharger
COPY docker/apache.conf /etc/apache2/conf-enabled/zz-app.conf

# Le code appartient à root : l'utilisateur www-data peut le lire, pas le modifier.
COPY src/ /var/www/html/

# Version du schéma de base attendu par ce code (voir src/app/Core/Schema.php).
# scripts/deploy.ps1 refuse une image dont le schéma est plus ancien que celui de la base.
# À incrémenter à chaque migration incompatible avec la version précédente.
LABEL org.taskflow.schema-version="2"

# Version affichée par /health et dans l'en-tête. Déclarée après le code
# pour que changer de version n'invalide pas le cache des couches précédentes.
ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION}

USER www-data
EXPOSE 8080

HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=3 \
  CMD curl -fsS http://localhost:8080/health || exit 1
