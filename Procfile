web: php artisan migrate --force && php -S 0.0.0.0:$PORT -t public public/index.php
worker: php artisan queue:work --tries=2 --timeout=300
