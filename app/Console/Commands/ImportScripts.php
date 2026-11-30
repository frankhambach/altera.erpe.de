<?php

namespace App\Console\Commands;

use App\Console\Concerns\ResetsTables;
use App\Enums\AssignmentRole;
use App\Enums\Dimension;
use App\Enums\NameKind;
use App\Enums\NodeLevel;
use App\Enums\ScriptCase;
use App\Enums\ScriptFitting;
use App\Enums\ScriptFlow;
use App\Enums\ScriptFormat;
use App\Enums\ScriptHorizontalOrientation;
use App\Enums\ScriptType;
use App\Enums\ScriptVerticalOrientation;
use App\Models\Script;
use App\Support\Graph\NodeGraph;
use App\Support\Import\NameNormalizer;
use App\Support\Import\PolityDirectory;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Imports the scripts and assigns each polity its script. */
class ImportScripts extends Command
{
    use ResetsTables;

    protected $description = 'Import the scripts and each polity\'s script, replacing both';

    protected $signature = 'import:scripts {spreadsheet}';

    public function handle(): int
    {
        $this->purgeDimension(Dimension::Scripts);

        $spreadsheet = (new Xlsx())->load($this->argument('spreadsheet'));

        $scripts = $this->readScripts($spreadsheet->getSheetByName('Pantographia'));
        $this->readAssignments($spreadsheet->getSheetByName('Gaia Polyglotta'), $scripts);

        (new NodeGraph())->rebuild(Dimension::Scripts);

        return Command::SUCCESS;
    }

    /** @param  array<string, Script>  $scripts  by name */
    private function readAssignments(Worksheet $sheet, array $scripts): void
    {
        $directory = new PolityDirectory();

        $maxRowIndex = $sheet->getHighestRow();
        for ($rowIndex = 4; $rowIndex <= $maxRowIndex; $rowIndex++) {
            if (! $sheet->getCell([9, $rowIndex])->getValue()) {
                continue;
            }

            $cultureName = NameNormalizer::culture($sheet->getCell([9, $rowIndex])->getValue());
            if ($cultureName == 'N/A') {
                continue;
            }

            $polity = $directory->find($cultureName);
            if (! $polity) {
                $this->warn("Could not find a state or dependency named $cultureName");
            }

            $scriptName = $sheet->getCell([10, $rowIndex])->getValue();
            $script = $scripts[$scriptName] ?? null;
            if (! $script) {
                $this->warn("Could not find a script named $scriptName");
            }

            if ($polity && $script) {
                $polity->assignments()->updateOrCreate(
                    ['dimension' => Dimension::Scripts, 'role' => AssignmentRole::Primary, 'rank' => 1],
                    ['nodeId' => $script->id],
                );
            }
        }
    }

    private function readFlow(string $value): ScriptFlow
    {
        return match ($value) {
            'linear' => ScriptFlow::Linear,
            'zigzag' => ScriptFlow::ZigZag,
            default => ScriptFlow::None,
        };
    }

    /** @return array<string, Script> by name */
    private function readScripts(Worksheet $sheet): array
    {
        $scripts = [];

        $maxRowIndex = $sheet->getHighestRow();
        for ($rowIndex = 3; $rowIndex <= $maxRowIndex; $rowIndex++) {
            $code = $sheet->getCell([4, $rowIndex])->getValue();
            if (! $code) {
                continue;
            }

            $name = $sheet->getCell([5, $rowIndex])->getValue();
            $script = Script::create(['slug' => Str::slug($name), 'level' => NodeLevel::Script]);
            $script->names()->create(['kind' => NameKind::Short, 'text' => $name]);

            $script->typology()->create([
                'code' => $code,
                'type' => ScriptType::tryFrom((string) $sheet->getCell([7, $rowIndex])->getValue()) ?? ScriptType::None,
                'case' => ScriptCase::tryFrom((string) $sheet->getCell([8, $rowIndex])->getValue()) ?? ScriptCase::None,
                'verticalOrientation' => ScriptVerticalOrientation::tryFrom((string) $sheet->getCell([9, $rowIndex])->getValue()) ?? ScriptVerticalOrientation::None,
                'horizontalOrientation' => ScriptHorizontalOrientation::tryFrom(str_replace('-', '_', (string) $sheet->getCell([10, $rowIndex])->getValue())) ?? ScriptHorizontalOrientation::None,
                'flow' => $this->readFlow((string) $sheet->getCell([11, $rowIndex])->getValue()),
                'fitting' => ScriptFitting::tryFrom((string) $sheet->getCell([12, $rowIndex])->getValue()) ?? ScriptFitting::None,
                'format' => ScriptFormat::tryFrom((string) $sheet->getCell([13, $rowIndex])->getValue()) ?? ScriptFormat::None,
            ]);

            // A grey cell marks an ISO code the script does not really have.
            $isoCode = null;
            if ($sheet->getStyle([18, $rowIndex])->getFill()->getStartColor()->getARGB() != 'FFD9D9D9') {
                $isoCode = $sheet->getCell([18, $rowIndex])->getValue();
            }
            $source = $script->source()->create([
                'name' => $sheet->getCell([16, $rowIndex])->getValue(),
                'notes' => $sheet->getCell([20, $rowIndex])->getValue(),
            ]);
            $source->scriptSource()->create(['isoCode' => $isoCode]);

            $scripts[$name] ??= $script;
        }

        return $scripts;
    }
}
