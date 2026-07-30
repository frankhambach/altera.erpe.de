<?php

namespace App\Console\Commands;

use App\Models\TerritoryGeometry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RemoveGeometries extends Command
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
    protected $signature = 'remove:geometries';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->resetTable(TerritoryGeometry::class);
    }

    private function resetTable($model)
    {
        $model::query()->delete();
        $tableName = with(new $model)->getTable();
        DB::statement("ALTER TABLE $tableName AUTO_INCREMENT = 1;");
    }
}
