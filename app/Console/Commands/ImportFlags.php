<?php

namespace App\Console\Commands;

use App\Console\Concerns\ResetsTables;
use App\Enums\FlagShape;
use App\Support\Import\NameNormalizer;
use App\Support\Import\PolityDirectory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

/**
 * Imports the approved flags: a row per polity, and its SVG cleaned into
 * `storage/app/public/flags/<slug>.svg`.
 */
class ImportFlags extends Command
{
    use ResetsTables;

    protected $description = 'Import the approved flags and their SVG files, replacing both';

    protected $signature = 'import:flags {spreadsheet} {--directory=} {--svgCleanerPath=}';

    public function handle(): int
    {
        $this->resetTable('flags');

        $destinationDirectory = storage_path('app/public/flags');
        // Start empty, so that a renamed polity leaves no stale file behind.
        File::deleteDirectory($destinationDirectory);
        File::ensureDirectoryExists($destinationDirectory);

        $directory = new PolityDirectory();
        $sheet = (new Xlsx())->load($this->argument('spreadsheet'))->getSheetByName('Countries');

        $maxRowIndex = $sheet->getHighestRow();
        for ($rowIndex = 2; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $countryName = $sheet->getCell([2, $rowIndex])->getValue() ?? $sheet->getCell([3, $rowIndex])->getValue();
            $fileName = $this->option('directory').DIRECTORY_SEPARATOR.$sheet->getCell([7, $rowIndex])->getValue();
            $shape = $sheet->getCell([8, $rowIndex])->getValue();
            $isApproved = $sheet->getCell([12, $rowIndex])->getCalculatedValue() == 'Yes';
            $attribution = $sheet->getCell([24, $rowIndex])->getValue() ?? '';
            if ($attribution == '*IRL') {
                $attribution = '';
            }

            if (! $isApproved || ! $fileName) {
                continue;
            }

            $this->info("Importing flag for {$countryName} from file {$fileName} with shape {$shape} and attribution {$attribution}");
            if (! File::exists($fileName)) {
                $this->error("File {$fileName} not found for territory {$countryName}");

                continue;
            }

            $name = NameNormalizer::flag($countryName);
            $polity = $directory->find($name, includeOfficial: true);
            if (! $polity) {
                $this->warn("Could not find a polity named $name for the flag of $countryName");

                continue;
            }

            $destinationFileName = $destinationDirectory.DIRECTORY_SEPARATOR.$polity->slug.'.svg';
            // These two are copied as they are, without cleaning.
            if ($name === 'Penang' || $name === 'Kyutsu') {
                File::copy($fileName, $destinationFileName);
            } else {
                exec("\"{$this->option('svgCleanerPath')}\" \"$fileName\" \"$destinationFileName\"");
            }

            $polity->flag()->updateOrCreate([], ['shape' => $this->readShape($shape), 'attribution' => $attribution]);
        }

        return Command::SUCCESS;
    }

    /** "Barbed Shield" → `barbed_shield`. */
    private function readShape(string $value): FlagShape
    {
        return FlagShape::from(str_replace(' ', '_', Str::lower($value)));
    }
}
