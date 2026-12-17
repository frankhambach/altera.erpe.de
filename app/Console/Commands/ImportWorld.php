<?php

namespace App\Console\Commands;

use App\Enums\Resolution;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Runs every importer in the order they depend on each other, from a JSON
 * manifest naming the source files:
 *
 * ```json
 * {
 *   "polities": {"spreadsheet": "Factbook.xlsx", "officialNames": "…", "representations": "…"},
 *   "languoids": {"spreadsheet": "GaiaPolyglotta.xlsx", "dialects": "…"},
 *   "scripts": {"spreadsheet": "…"},
 *   "religions": {"spreadsheet": "…"},
 *   "flags": {"spreadsheet": "…", "directory": "…", "svgCleanerPath": "…"},
 *   "geometries": {"low": ["…"], "medium": ["…"], "high": ["…"]}
 * }
 * ```
 *
 * Relative paths are read from the manifest's folder. Importing polities
 * deletes everything that hangs off them, so the importers after it always
 * run too; a section left out is an error rather than a skipped step. So is a
 * resolution left out, whose old file would keep outdated polity ids.
 */
class ImportWorld extends Command
{
    /** The steps, in order, with the options each passes on. */
    private const STEPS = [
        'polities' => ['import:polities', ['officialNames', 'representations']],
        'languoids' => ['import:languoids', ['dialects']],
        'scripts' => ['import:scripts', []],
        'religions' => ['import:religions', []],
        'flags' => ['import:flags', ['directory', 'svgCleanerPath']],
    ];

    protected $description = 'Import the whole world from a manifest of source files';

    protected $signature = 'import:world {manifest}';

    private string $root;

    public function handle(): int
    {
        $path = $this->argument('manifest');
        $manifest = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        $this->root = dirname(realpath($path));

        $missing = array_diff([...array_keys(self::STEPS), 'geometries'], array_keys($manifest));
        if ($missing !== []) {
            $this->error('The manifest has no '.implode(', ', $missing).' section.');

            return Command::FAILURE;
        }

        $missing = array_diff(array_column(Resolution::cases(), 'value'), array_keys($manifest['geometries']));
        if ($missing !== []) {
            $this->error('The manifest has no geometries for '.implode(', ', $missing).'.');

            return Command::FAILURE;
        }

        foreach (self::STEPS as $key => [$command, $options]) {
            $section = $manifest[$key];
            $arguments = ['spreadsheet' => $this->resolve($section['spreadsheet'])];
            foreach ($options as $option) {
                if (isset($section[$option])) {
                    // The cleaner is a program on the PATH or a path of its own.
                    $arguments["--$option"] = $option === 'svgCleanerPath' ? $section[$option] : $this->resolve($section[$option]);
                }
            }

            if (! $this->runStep($command, $arguments)) {
                return Command::FAILURE;
            }
        }

        foreach ($manifest['geometries'] as $resolution => $files) {
            $arguments = ['geoJson' => array_map(fn (string $file) => $this->resolve($file), $files), '--resolution' => $resolution];
            if (! $this->runStep('import:geometries', $arguments)) {
                return Command::FAILURE;
            }
        }

        return Command::SUCCESS;
    }

    private function resolve(string $path): string
    {
        $isAbsolute = str_starts_with($path, '/') || str_starts_with($path, '\\') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path);

        return $isAbsolute ? $path : $this->root.DIRECTORY_SEPARATOR.$path;
    }

    private function runStep(string $command, array $arguments): bool
    {
        $this->newLine();
        $this->line("<info>$command</info>");
        if ($this->call($command, $arguments) !== Command::SUCCESS) {
            $this->error("$command failed; the steps after it did not run.");

            return false;
        }

        return true;
    }
}
