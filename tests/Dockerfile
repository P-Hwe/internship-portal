# Imagem só para rodar a suíte de testes (não vai para produção).
# Mesma versão do PHP da produção (cPanel: PHP 8.3).
FROM php:8.3-cli
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip git libzip-dev \
    && docker-php-ext-install pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
