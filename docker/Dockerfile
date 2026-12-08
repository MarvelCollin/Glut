FROM wordpress:php8.3-apache
RUN a2enmod headers expires
COPY apache-site.conf /etc/apache2/conf-enabled/zz-glut.conf
