<?php

namespace App\Console\Commands;

use App\Services\LegacyImportService;
use Illuminate\Console\Command;

class ImportLegacyResultsCommand extends Command
{
    protected $signature = 'iresult:import-legacy
        {--path= : Base path to the legacy reference directory (defaults to base_path("reference"))}
        {--fresh-pins : Overwrite existing legacy PIN values from passwords.csv}';

    protected $description = 'Import the 2026 legacy CSV result records and PINs for CHPRBN, HRORBN, and PCN.';

    public function handle(LegacyImportService $importer): int
    {
        $pathOption = $this->option('path');
        $basePath = is_string($pathOption) && $pathOption !== ''
            ? $pathOption
            : base_path('reference');

        $refreshPins = (bool) $this->option('fresh-pins');

        $this->components->info("Importing 2026 legacy results from: {$basePath}");

        $summary = $importer->importAll($basePath, $refreshPins);

        $rows = [];
        $totals = ['students' => 0, 'attempts' => 0, 'passed' => 0, 'non_passed' => 0, 'pins_synced' => 0, 'missing_pins' => 0];

        foreach ($summary as $bodyCode => $counts) {
            $rows[] = [
                $bodyCode,
                $counts['students'],
                $counts['attempts'],
                $counts['passed'],
                $counts['non_passed'],
                $counts['pins_synced'],
                $counts['missing_pins'],
            ];

            foreach ($totals as $key => $value) {
                $totals[$key] += $counts[$key];
            }
        }

        $rows[] = [
            'TOTAL',
            $totals['students'],
            $totals['attempts'],
            $totals['passed'],
            $totals['non_passed'],
            $totals['pins_synced'],
            $totals['missing_pins'],
        ];

        $this->table(
            ['Body', 'Students', 'Attempts', 'Passed', 'Refer/Resit/Repeat', 'PINs Synced', 'Missing PINs'],
            $rows,
        );

        $this->components->info('Legacy 2026 import completed successfully.');

        return self::SUCCESS;
    }
}
