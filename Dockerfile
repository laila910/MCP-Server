FROM php:8.3-cli

# git + unzip are needed by Composer (the curl extension is already built into this image)
RUN apt-get update && apt-get install -y git unzip \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
