<?php

namespace App\Console\Commands;

use App\Console\Concerns\ResetsTables;
use Illuminate\Console\Command;

class RemoveGeometries extends Command
{
    use ResetsTables;

    protected $description = 'Delete every polity geometry';

    protected $signature = 'remove:geometries';

    public function handle(): int
    {
        $this->resetTable('geometries');

        return Command::SUCCESS;
    }
}
