<?php
/**
 * Bagde ERP — Production configuration template
 * Copy to config/config.php on the server (config.php is not in git).
 *
 * ERP URL:  https://erp.bagdeenterprises.in
 * Company:  https://bagdeenterprises.in (DEVELOPER_WEBSITE — do not change to ERP subdomain)
 */

declare(strict_types=1);

define('APP_NAME', 'Bagde ERP');
define('APP_TAGLINE', 'Building Material & Transport Management System');
define('APP_VERSION', '1.1');
define('APP_RELEASE', 'Stable');
define('APP_BUILD', '20260729');
define('APP_RELEASE_DATE', '2026-07-29');
define('DEVELOPER_COMPANY', 'Bagde Enterprises');
define('DEVELOPER_NAME', 'Ranjeet Bagde');
define('DEVELOPER_WEBSITE', 'https://bagdeenterprises.in');
define('DEVELOPER_EMAIL', 'support@bagdeenterprises.in');
define('DEVELOPER_COPYRIGHT', 'Copyright © 2026 Bagde Enterprises');
define('APP_LICENSE', 'Proprietary — Licensed to Bagde Enterprises');
define('PDF_AUTHOR', 'Bagde Enterprises');
define('PDF_CREATOR', 'Bagde ERP');
define('PDF_PRODUCER', 'Bagde ERP PDF Engine');

/** Canonical ERP URL — all routes, assets, and redirects derive from this. */
define('APP_URL', 'https://erp.bagdeenterprises.in');
/** Comma-separated hostnames allowed to serve the ERP (must include production subdomain). */
define('APP_TRUSTED_HOSTS', 'erp.bagdeenterprises.in');
define('APP_BASE_PATH', '');
define('APP_TIMEZONE', 'Asia/Kolkata');

define('ASSET_WEB_ROOT', 'public/assets');
define('UPLOAD_WEB_ROOT', 'public/uploads');
define('USE_PRETTY_URLS', true);

date_default_timezone_set(APP_TIMEZONE);

define('DB_HOST', 'localhost');
define('DB_NAME', 'bagde_erp');
define('DB_USER', 'YOUR_DB_USER');
define('DB_PASS', 'YOUR_DB_PASSWORD');
define('DB_CHARSET', 'utf8mb4');

define('CSRF_TOKEN_NAME', '_csrf_token');
define('SESSION_LIFETIME', 7200);
define('REMEMBER_COOKIE_NAME', 'bagde_remember');
define('REMEMBER_COOKIE_DAYS', 30);

define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024);
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx']);
define('ITEMS_PER_PAGE', 25);
define('DEBUG', false);
define('LOG_PHP_ERRORS', true);
define('FY_START_MONTH', 4);
