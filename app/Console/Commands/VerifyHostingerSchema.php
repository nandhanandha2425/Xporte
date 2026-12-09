<?php

namespace App\Console\Commands;

use App\Support\Database\Dialect;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use PDOException;

#[Signature('app:verify-hostinger-schema')]
#[Description('Check that the configured Hostinger database is ready for this release')]
final class VerifyHostingerSchema extends Command
{
    public function handle(Migrator $migrator): int
    {
        if (config('app.env') !== 'production' || config('app.debug') || blank(config('app.key'))
            || ! Dialect::isMysql() || config('marketplace.uploads.profile') !== 'shared') {
            $this->error('Set APP_ENV=production, APP_DEBUG=false, APP_KEY, a MariaDB or MySQL connection, and the shared upload profile.');

            return self::FAILURE;
        }

        try {
            $repository = $migrator->getRepository();
            if (! $repository->repositoryExists()) {
                $this->error('The configured database has no Laravel migration history. Database setup requires approval.');

                return self::FAILURE;
            }

            $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);
            $pending = array_diff(array_keys($files), $repository->getRan());
            if ($pending !== []) {
                $this->error('The configured database is missing migrations. Database changes require approval.');
                $this->line(implode(PHP_EOL, $pending));

                return self::FAILURE;
            }

            DB::connection('catalog')->table('catalog_products')->exists();
        } catch (PDOException) {
            $this->error('The application or catalog database could not be read. Check the database settings and permissions.');

            return self::FAILURE;
        }

        $this->info('The database and catalog are ready for this Hostinger release.');

        return self::SUCCESS;
    }
}
