<?php
/**
 * Hosting Environment Configuration Template
 * Copy this file to config/env.php on your hosting server (e.g. x10Hosting)
 * and fill in your cPanel/DirectAdmin MySQL database credentials.
 * Do NOT commit config/env.php to version control.
 */

define('APP_ENV', 'production');
// Optional: override auto-detected base URL (no trailing slash)
// define('APP_URL', 'https://eventinvitation.x10.mx');

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'your_cpanel_dbname');
define('DB_USER', 'your_cpanel_dbuser');
define('DB_PASS', 'your_cpanel_dbpassword');

// Optional: Meta WhatsApp Cloud API credentials for automated batch dispatch
// define('WHATSAPP_PHONE_NUMBER_ID', '');
// define('WHATSAPP_ACCESS_TOKEN', '');
// define('DEFAULT_COUNTRY_CODE', '255');
