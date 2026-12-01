<?php

namespace App\Console\Commands;

use App\Console\Concerns\ResetsTables;
use App\Enums\AssignmentRole;
use App\Enums\Dimension;
use App\Enums\NameKind;
use App\Enums\NodeLevel;
use App\Models\Epidoxy;
use App\Models\Faith;
use App\Models\Node;
use App\Models\Polity;
use App\Support\Graph\NodeGraph;
use App\Support\Import\NameNormalizer;
use App\Support\Import\PolityDirectory;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

/**
 * Imports religions with their sects, and epidoxies, and assigns each polity
 * its sect and epidoxy. Both come from the world sheet, so one command reads
 * them, though epidoxies are a dimension of their own.
 */
class ImportReligions extends Command
{
    use ResetsTables;

    protected $description = 'Import religions, sects and epidoxies and each polity\'s, replacing them';

    protected $signature = 'import:religions {spreadsheet}';

    /** @var array<string, Epidoxy> by name */
    private array $epidoxies = [];

    /** @var array<string, Faith> by name */
    private array $religions = [];

    /** @var array<string, Faith> by name */
    private array $sects = [];

    public function handle(): int
    {
        $this->epidoxies = $this->religions = $this->sects = [];
        $this->purgeDimension(Dimension::Religions);
        $this->purgeDimension(Dimension::Epidoxies);

        $directory = new PolityDirectory();
        $sheet = (new Xlsx())->load($this->argument('spreadsheet'))->getSheetByName('Columns of the World');

        $maxRowIndex = $sheet->getHighestRow();
        for ($rowIndex = 4; $rowIndex <= $maxRowIndex; $rowIndex++) {
            if ($sheet->getCell([1, $rowIndex])->getValue() === null || $sheet->getCell([2, $rowIndex])->getValue() === null) {
                continue;
            }

            $cultureName = NameNormalizer::country($sheet->getCell([2, $rowIndex])->getValue());
            if ($cultureName == 'N/A') {
                continue;
            }

            $polity = $directory->find($cultureName);
            if (! $polity) {
                $this->warn("Could not find a state or dependency named $cultureName");
            }

            $sectName = $sheet->getCell([44, $rowIndex])->getValue();
            $religionName = $sheet->getCell([45, $rowIndex])->getValue();
            if ($sectName && $sectName != '#N/A' && $religionName && $religionName != '#N/A' && $religionName != 'Pluralism') {
                $sect = $this->sects[$sectName] ??= $this->createSect($sectName, $religionName);
                $this->assign($polity, Dimension::Religions, $sect);
            }

            $epidoxyName = $sheet->getCell([46, $rowIndex])->getValue();
            if ($epidoxyName && $epidoxyName != 'none') {
                $epidoxy = $this->epidoxies[$epidoxyName] ??= $this->createNode(Epidoxy::class, $epidoxyName, NodeLevel::Epidoxy);
                $this->assign($polity, Dimension::Epidoxies, $epidoxy);
            }
        }

        (new NodeGraph())->rebuild(Dimension::Religions);
        (new NodeGraph())->rebuild(Dimension::Epidoxies);

        return Command::SUCCESS;
    }

    private function assign(?Polity $polity, Dimension $dimension, Node $node): void
    {
        if ($polity) {
            $polity->assignments()->updateOrCreate(
                ['dimension' => $dimension, 'role' => AssignmentRole::Primary, 'rank' => 1],
                ['nodeId' => $node->id],
            );
        }
    }

    /**
     * @template T of Node
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function createNode(string $class, string $name, NodeLevel $level): Node
    {
        $node = $class::create(['slug' => Str::slug($name), 'level' => $level]);
        $node->names()->create(['kind' => NameKind::Short, 'text' => $name]);

        return $node;
    }

    /** A sect under its religion, which is created with its first sect. */
    private function createSect(string $sectName, string $religionName): Faith
    {
        $religion = $this->religions[$religionName] ??= $this->createNode(Faith::class, $religionName, NodeLevel::Religion);
        $sect = $this->createNode(Faith::class, $sectName, NodeLevel::Sect);
        $sect->parents()->attach($religion);

        return $sect;
    }
}
