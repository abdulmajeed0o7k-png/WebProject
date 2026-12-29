FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod headers remoteip setenvif

COPY docker/php.ini /usr/local/etc/php/conf.d/myfklab.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/start.sh /usr/local/bin/start-myfklab
RUN sed -i 's/\r$//' /usr/local/bin/start-myfklab && chmod +x /usr/local/bin/start-myfklab \
    && echo 'ServerName localhost' >> /etc/apache2/apache2.conf \
    && : > /etc/apache2/ports.conf

COPY app /var/www/myfklab/app
COPY public /var/www/myfklab/public
# Dompdf writes its font cache here
RUN install -d -o www-data -g www-data /var/www/myfklab/storage

ENV PORT=8080 MYFKLAB_STORAGE_PATH=/data
EXPOSE 8080
CMD ["start-myfklab"]
