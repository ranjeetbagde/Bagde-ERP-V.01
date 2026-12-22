<?php
/**
 * Developer branding — version, about info, print footers.
 * Does not affect business workflows.
 */

declare(strict_types=1);

class Branding
{
    /** Normalized version number for display (e.g. 1.0) */
    public static function versionNumber(): string
    {
        $v = defined('APP_VERSION') ? (string) APP_VERSION : '1.0';
        if (preg_match('/^(\d+\.\d+)/', $v, $m)) {
            return $m[1];
        }
        return $v;
    }

    public static function versionLabel(bool $includeRelease = false): string
    {
        $label = 'Bagde ERP v' . self::versionNumber();
        if ($includeRelease && self::releaseLabel() !== '') {
            $label .= ' ' . self::releaseLabel();
        }
        return $label;
    }

    public static function releaseLabel(): string
    {
        return defined('APP_RELEASE') ? (string) APP_RELEASE : 'Stable';
    }

    public static function buildNumber(): string
    {
        return defined('APP_BUILD') ? (string) APP_BUILD : date('Ymd');
    }

    public static function releaseDate(): string
    {
        if (defined('APP_RELEASE_DATE')) {
            return (string) APP_RELEASE_DATE;
        }
        return '2026-07-29';
    }

    public static function developerCompany(): string
    {
        return defined('DEVELOPER_COMPANY') ? (string) DEVELOPER_COMPANY : 'Bagde Enterprises';
    }

    public static function developerName(): string
    {
        return defined('DEVELOPER_NAME') ? (string) DEVELOPER_NAME : 'Ranjeet Bagde';
    }

    public static function developerWebsite(): string
    {
        return defined('DEVELOPER_WEBSITE') ? (string) DEVELOPER_WEBSITE : 'https://bagdeenterprises.in';
    }

    public static function supportEmail(): string
    {
        return defined('DEVELOPER_EMAIL') ? (string) DEVELOPER_EMAIL : 'support@bagdeenterprises.in';
    }

    public static function copyright(): string
    {
        return defined('DEVELOPER_COPYRIGHT')
            ? (string) DEVELOPER_COPYRIGHT
            : 'Copyright © 2026 Bagde Enterprises';
    }

    public static function license(): string
    {
        return defined('APP_LICENSE')
            ? (string) APP_LICENSE
            : 'Proprietary — Licensed to Bagde Enterprises';
    }

    public static function pdfAuthor(): string
    {
        return defined('PDF_AUTHOR') ? (string) PDF_AUTHOR : self::developerCompany();
    }

    public static function pdfCreator(): string
    {
        return defined('PDF_CREATOR') ? (string) PDF_CREATOR : 'Bagde ERP';
    }

    public static function pdfProducer(): string
    {
        return defined('PDF_PRODUCER') ? (string) PDF_PRODUCER : 'Bagde ERP PDF Engine';
    }

    /** Whether printed documents show ERP developer footer */
    public static function showPrintFooter(): bool
    {
        return setting('show_erp_footer_on_print', '1') === '1';
    }

    /** Latest migration file number */
    public static function migrationVersion(): string
    {
        $dir = ROOT_PATH . '/database/migrations';
        if (!is_dir($dir)) {
            return '000';
        }
        $max = 0;
        foreach (glob($dir . '/*.sql') ?: [] as $file) {
            if (preg_match('/^(\d+)_/', basename($file), $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        return str_pad((string) $max, 3, '0', STR_PAD_LEFT);
    }

    /** MySQL server version */
    public static function databaseVersion(): string
    {
        try {
            $version = Database::fetchColumn('SELECT VERSION()');
            return $version ? (string) $version : 'Unknown';
        } catch (Throwable) {
            return 'Unknown';
        }
    }

    /** Full about metadata for Settings → About and modal */
    public static function aboutInfo(): array
    {
        return [
            'product'            => defined('APP_NAME') ? APP_NAME : 'Bagde ERP',
            'version'            => self::versionNumber(),
            'version_label'      => self::versionLabel(),
            'release'            => self::releaseLabel(),
            'build'              => self::buildNumber(),
            'release_date'       => self::releaseDate(),
            'developer_company'  => self::developerCompany(),
            'developer_name'     => self::developerName(),
            'website'            => self::developerWebsite(),
            'support_email'      => self::supportEmail(),
            'copyright'          => self::copyright(),
            'license'            => self::license(),
            'database_version'   => self::databaseVersion(),
            'migration_version'  => self::migrationVersion(),
            'show_print_footer'  => self::showPrintFooter(),
        ];
    }
}
