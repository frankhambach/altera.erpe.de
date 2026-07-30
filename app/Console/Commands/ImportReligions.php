<?php

namespace App\Console\Commands;

use App\Models\Dependency;
use App\Models\Epidoxy;
use App\Models\FederalState;
use App\Models\FederatedState;
use App\Models\Religion;
use App\Models\Sect;
use App\Models\TerritoryName;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

class ImportReligions extends Command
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
    protected $signature = 'import:religions {spreadsheet}';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->resetTable(Sect::class);
        $this->resetTable(Religion::class);
        $this->resetTable(Epidoxy::class);

        $reader = new Xlsx();
        $fileName = $this->argument('spreadsheet');
        $spreadsheet = $reader->load($fileName);

        $countrySheet = $spreadsheet->getSheetByName('Columns of the World');
        $maxRowIndex = $countrySheet->getHighestRow();
        foreach ([FederalState::class, FederatedState::class, Dependency::class] as $iteration) {
            for ($rowIndex = 4; $rowIndex <= $maxRowIndex; $rowIndex++) {
                if ($countrySheet->getCell([1, $rowIndex])->getValue() === null || $countrySheet->getCell([2, $rowIndex])->getValue() === null) {
                    continue;
                }

                $cultureName = $this->normalizeCountryName($countrySheet->getCell([2, $rowIndex])->getValue());
                if ($cultureName != 'N/A') {
                    $territoryName = TerritoryName::where('name', $cultureName)->whereIn('territory_type', ['unitary_state', 'federal_state', 'federated_state', 'dependency'])->first();
                    if (! $territoryName) {
                        $this->warn("Could not find a state or dependency named $cultureName");
                    }

                    $sectName = $countrySheet->getCell([44, $rowIndex])->getValue();
                    $religionName = $countrySheet->getCell([45, $rowIndex])->getValue();

                    if ($sectName && $sectName != '#N/A' && $religionName && $religionName != '#N/A' && $religionName != 'Pluralism') {
                        $sect = Sect::where('name', $sectName)->first();
                        if (! $sect) {
                            $religion = Religion::where('name', $religionName)->first();
                            if (! $religion) {
                                $religion = Religion::create(['slug' => Str::slug($religionName), 'name' => $religionName]);
                            }

                            $sect = $religion->sects()->create(['slug' => Str::slug($sectName), 'name' => $sectName]);
                        }

                        if ($territoryName && $sect) {
                            $territoryName->territory->culture->sectId = $sect->id;
                            $territoryName->territory->culture->save();
                        }
                    }

                    $epidoxyName = $countrySheet->getCell([46, $rowIndex])->getValue();
                    if ($epidoxyName && $epidoxyName != 'none') {
                        $epidoxy = Epidoxy::where('name', $epidoxyName)->first();
                        if (! $epidoxy) {
                            $epidoxy = Epidoxy::create(['slug' => Str::slug($epidoxyName), 'name' => $epidoxyName]);
                        }

                        if ($territoryName && $epidoxy) {
                            $territoryName->territory->culture->epidoxyId = $epidoxy->id;
                            $territoryName->territory->culture->save();
                        }
                    }
                }
            }
        }

        return Command::SUCCESS;
    }

    private function normalizeCountryName(string $value): string
    {
        $value = Str::before($value, ' (');
        if (Str::startsWith($value, ['the ', 'The '])) {
            $value = Str::substr($value, 4);
        }

        if (Str::endsWith($value, '+')) {
            $value = Str::substr($value, 0, Str::length($value) - 1);
        }

        return $value;
    }

    private function resetTable($model)
    {
        $model::query()->delete();
        $tableName = with(new $model)->getTable();
        DB::statement("ALTER TABLE $tableName AUTO_INCREMENT = 1;");
    }
}
