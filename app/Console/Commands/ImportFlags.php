<?php

namespace App\Console\Commands;

use App\Models\TerritoryFlag;
use App\Models\TerritoryName;
use App\Models\TerritoryOfficialName;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

class ImportFlags extends Command
{
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:flags {spreadsheet} {--directory=} {--svgCleanerPath=}';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->resetTable(TerritoryFlag::class);

        $reader = new Xlsx();
        $fileName = $this->argument('spreadsheet');
        $spreadsheet = $reader->load($fileName);

        $destinationDirectory = storage_path('app/public/flags');
        File::ensureDirectoryExists($destinationDirectory);

        $countrySheet = $spreadsheet->getSheetByName('Countries');
        $maxRowIndex = $countrySheet->getHighestRow();
        for ($rowIndex = 2; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $countryName = $countrySheet->getCell([2, $rowIndex])->getValue() ?? $countrySheet->getCell([3, $rowIndex])->getValue();
            $fileName = $this->option('directory').DIRECTORY_SEPARATOR.$countrySheet->getCell([7, $rowIndex])->getValue();
            $shape = $countrySheet->getCell([8, $rowIndex])->getValue();
            $isApproved = $countrySheet->getCell([12, $rowIndex])->getCalculatedValue() == 'Yes';
            $attribution = $countrySheet->getCell([24, $rowIndex])->getValue() ?? '';
            if ($attribution == '*IRL') {
                $attribution = '';
            }

            if ($isApproved && $fileName) {
                $this->info("Importing flag for {$countryName} from file {$fileName} with shape {$shape} and attribution {$attribution}");
                if (File::exists($fileName)) {
                    $name = $this->normalizeName($countryName);
                    $territoryName = TerritoryName::where('name', $name)->whereIn('territory_type', ['unitary_state', 'federal_state', 'federated_state', 'dependency'])->first()
                        ?? TerritoryOfficialName::where('name', $name)->whereIn('territory_type', ['unitary_state', 'federal_state', 'federated_state', 'dependency'])->first();

                    if ($territoryName) {
                        $destinationFileName = $destinationDirectory.DIRECTORY_SEPARATOR.$territoryName->territory->slug.'.svg';
                        if ($territoryName->name === 'Penang' || $territoryName->name === 'Kyutsu') {
                            File::copy($fileName, $destinationFileName);
                        } else {
                            exec("\"{$this->option('svgCleanerPath')}\" \"$fileName\" \"$destinationFileName\"");
                        }

                        $territoryName->territory->flag()->create(['shape' => $this->readFlagShape($shape), 'attribution' => $attribution]);
                    }
                } else {
                    $this->error("File {$fileName} not found for territory {$countryName}");
                }
            }
        }
    }

    private function normalizeName(string $value): string
    {
        $value = Str::before($value, ' (');
        if (Str::endsWith($value, ' ZOA (SON)')) {
            $value = Str::substr($value, 0, Str::length($value) - 10);
        }

        if (Str::endsWith($value, ' (SON)')) {
            $value = Str::substr($value, 0, Str::length($value) - 6);
        }

        return $value;
    }

    private function readFlagShape(string $value): string
    {
        return match ($value) {
            'Barbed Shield' => 'barbed_shield',
            'Cloven Shield' => 'cloven_shield',
            'Crowtail' => 'crowtail',
            'Double Pennon' => 'double_pennon',
            'Dovetail' => 'dovetail',
            'Fanion' => 'fanion',
            'Forked Shield' => 'forked_shield',
            'Frilled Square' => 'frilled_square',
            'Gigged Fanion' => 'gigged_fanion',
            'Hawktail' => 'hawktail',
            'Heater Shield' => 'heater_shield',
            'Kitetail' => 'kitetail',
            'Long Rectangular' => 'long_rectangular',
            'Necked Shield' => 'necked_shield',
            'Notched Fanion' => 'notched_fanion',
            'Pennon' => 'pennon',
            'Pointed Shield' => 'pointed_shield',
            'Rounded Fanion' => 'rounded_fanion',
            'Short Rectangular' => 'short_rectangular',
            'Split Fanion' => 'split_fanion',
            'Split Oval' => 'split_oval',
            'Square' => 'square',
            'Square Shield' => 'square_shield',
            'Swallowtail' => 'swallowtail',
            'Tapered Fanion' => 'tapered_fanion',
            'Trapezoidal' => 'trapezoidal',
            'Vertical Rectangular' => 'vertical_rectangular',
            'Wankel Shield' => 'wankel_shield',
        };
    }

    private function resetTable($model)
    {
        $model::query()->delete();
        $tableName = with(new $model)->getTable();
        DB::statement("ALTER TABLE $tableName AUTO_INCREMENT = 1;");
    }
}
