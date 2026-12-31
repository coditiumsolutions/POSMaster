<?php

namespace App\Console\Commands;

use App\Services\OfflineSitePackageService;
use Illuminate\Console\Command;

class BuildOfflineInstallerCommand extends Command
{
    protected $signature = 'offline:build-installer {--output= : Full path for the zip file}';

    protected $description = 'Build a standalone offline installer zip with app files and a database dump';

    public function handle(OfflineSitePackageService $packages): int
    {
        $built = $packages->buildStandaloneInstallerZip();
        $output = (string) $this->option('output');
        if ($output === '') {
            $output = getcwd() . DIRECTORY_SEPARATOR . $built['filename'];
        }

        $dir = dirname($output);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $this->error('Could not create output folder: ' . $dir);

            return self::FAILURE;
        }

        if (!@copy($built['path'], $output)) {
            $this->error('Could not copy installer zip to ' . $output);

            return self::FAILURE;
        }

        @unlink($built['path']);

        $this->info('Offline installer ready: ' . $output);
        $this->info('Tables: ' . $built['tables'] . '  Rows: ' . $built['rows']);

        return self::SUCCESS;
    }
}
