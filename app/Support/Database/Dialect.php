<?php

namespace App\Support\Database;

use Illuminate\Database\Connection;

/**
 * Which SQL dialect the application is talking to.
 *
 * The application runs on two quite different deployments: PostgreSQL 18 under Docker (row-level security, the
 * `catalog` role, `pg_trgm` search) and MySQL on Hostinger shared hosting, where none of those exist. Every place
 * that needs to emit raw SQL or choose an isolation strategy asks here first, so the difference lives in one class
 * instead of being scattered through migrations and queries.
 *
 * Only the driver name is inspected; nothing connects. Resolve it from the default connection unless a caller names
 * another one.
 */
final class Dialect
{
    public const string PGSQL = 'pgsql';

    public const string MYSQL = 'mysql';

    public const string MARIADB = 'mariadb';

    private static ?string $override = null;

    public static function driver(?Connection $connection = null): string
    {
        if ($connection !== null) {
            return $connection->getDriverName();
        }

        if (self::$override !== null) {
            return self::$override;
        }

        return (string) config('database.default_driver')
            ?: (string) config('database.connections.'.config('database.default').'.driver', self::PGSQL);
    }

    public static function isPgsql(?Connection $connection = null): bool
    {
        return self::driver($connection) === self::PGSQL;
    }

    public static function isMysql(?Connection $connection = null): bool
    {
        return in_array(self::driver($connection), [self::MYSQL, self::MARIADB], true);
    }

    /** True when the database can enforce isolation itself (row-level security, role separation). */
    public static function hasRowLevelSecurity(?Connection $connection = null): bool
    {
        return self::isPgsql($connection);
    }

    /**
     * True when the host can run the moderation binaries (ClamAV, Tesseract, zbar, qpdf, poppler, LibreOffice).
     * Shared hosting cannot, so uploads there are restricted to images and every file needs human approval.
     */
    public static function hasModerationTooling(): bool
    {
        // Only an explicit `shared` switches the scanners off. A typo keeps them required, so uploads fail visibly
        // instead of silently skipping the malware scan.
        return (string) config('marketplace.uploads.profile', 'container') !== 'shared';
    }

    /**
     * Pin the dialect for a process that deliberately runs against the other driver (the MySQL test suite, schema
     * diffing, data migration scripts). Passing null restores detection from the default connection.
     */
    public static function override(?string $driver): void
    {
        self::$override = $driver;
    }
}
