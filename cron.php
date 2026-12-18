<?php
// Optional: run once a day from cPanel > Cron Jobs:  php /home/USER/public_html/cron.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/inc/core.php';
echo 'reminders sent: ' . daily_check(true) . PHP_EOL;
