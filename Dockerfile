# Sử dụng PHP 8.0 kèm Apache (tương thích chính xác với phiên bản PHP 8.0.30 của project hiện tại)
FROM php:8.0-apache

# 1. Chuyển repo Debian 11 (Bullseye) sang archive.debian.org (do Bullseye đã chuyển sang kho lưu trữ)
#    rồi cài đặt các thư viện hệ thống cần thiết cho PHP extensions và Composer
RUN printf "deb http://archive.debian.org/debian bullseye main\ndeb http://archive.debian.org/debian-security bullseye-security main\n" > /etc/apt/sources.list \
    && echo 'Acquire::Check-Valid-Until "false";' > /etc/apt/apt.conf.d/99no-check-valid-until \
    && apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libpq-dev \
    libzip-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libwebp-dev \
    libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pgsql \
        pdo_pgsql \
        gd \
        zip \
        mbstring \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# 2. Cài đặt Composer từ image chính thức
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# 3. Bật mod_rewrite để hỗ trợ URL rewriting và .htaccess
RUN a2enmod rewrite

# 4. Cấu hình Apache DocumentRoot trỏ vào thư mục public/ và lắng nghe cổng 10000 cho Render
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && sed -i 's/Listen 80/Listen 10000/g' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:10000>/g' /etc/apache2/sites-available/000-default.conf \
    && printf "\n<Directory /var/www/html/public>\n    Options -Indexes +FollowSymLinks\n    AllowOverride All\n    Require all granted\n</Directory>\n\n<Directory /var/www/html/public/uploads>\n    Options -Indexes\n    AllowOverride None\n    <FilesMatch \"\\.(php|phtml|php3|php4|php5|phar)$\">\n        Require all denied\n    </FilesMatch>\n</Directory>\n" >> /etc/apache2/sites-available/000-default.conf

# 4b. Cấu hình giới hạn upload PHP & múi giờ Việt Nam (UTC+7)
ENV TZ=Asia/Ho_Chi_Minh
RUN printf "date.timezone = Asia/Ho_Chi_Minh\nfile_uploads = On\nupload_max_filesize = 16M\npost_max_size = 20M\nmax_file_uploads = 20\nmemory_limit = 256M\nmax_execution_time = 120\n" > /usr/local/etc/php/conf.d/uploads.ini

# 5. Thiết lập thư mục làm việc
WORKDIR /var/www/html

# 6. Copy composer.json và composer.lock trước để tận dụng Docker layer cache
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress

# 7. Copy toàn bộ source code project (đã lọc qua .dockerignore)
COPY . .

# 8. Tạo và cấp quyền đọc/ghi cho các thư mục upload/tạm (bao gồm public/uploads/documents)
RUN mkdir -p /var/www/html/public/assets/img_product \
             /var/www/html/public/assets/img_logo \
             /var/www/html/public/assets/img_temp \
             /var/www/html/public/uploads/documents \
    && chown -R www-data:www-data /var/www/html/public/assets/img_product \
                                  /var/www/html/public/assets/img_logo \
                                  /var/www/html/public/assets/img_temp \
                                  /var/www/html/public/uploads \
    && chmod -R 775 /var/www/html/public/assets/img_product \
                    /var/www/html/public/assets/img_logo \
                    /var/www/html/public/assets/img_temp \
                    /var/www/html/public/uploads

# 9. Mở cổng 10000 theo chuẩn Render Web Service
EXPOSE 10000

# 10. Đảm bảo quyền ghi thư mục uploads lúc runtime (hỗ trợ cả khi gắn Render Persistent Disk) rồi chạy Apache
CMD ["sh", "-c", "mkdir -p /var/www/html/public/uploads/documents && chown -R www-data:www-data /var/www/html/public/uploads && chmod -R 775 /var/www/html/public/uploads && exec apache2-foreground"]
