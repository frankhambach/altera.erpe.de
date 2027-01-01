<?php

namespace App\Console\Commands;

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
 *   "topology": {"full": "…", "high": "…", "medium": "…", "low": "…"}
 * }
 * ```
 *
 * Relative paths are read from the manifest's folder. Importing polities
 * deletes everything that hangs off them, so the importers after it always
 * run too; a section left out is an error rather than a skipped step. So is a
 * file that a step cannot do without.
 */
class ImportWorld extends Command
{
    /** Entries a section must have. The rest are optional. */
    private const REQUIRED = [
        'polities' => ['spreadsheet'],
        'languoids' => ['spreadsheet'],
        'scripts' => ['spreadsheet'],
        'religions' => ['spreadsheet'],
        'flags' => ['spreadsheet'],
        'topology' => ['full', 'high', 'medium', 'low'],
    ];

    /** The steps, in order, with the argument and the options each passes on. */
    private const STEPS = [
        'polities' => ['import:polities', 'spreadsheet', ['officialNames', 'representations']],
        'languoids' => ['import:languoids', 'spreadsheet', ['dialects']],
        'scripts' => ['import:scripts', 'spreadsheet', []],
        'religions' => ['import:religions', 'spreadsheet', []],
        'flags' => ['import:flags', 'spreadsheet', ['directory', 'svgCleanerPath']],
        'topology' => ['import:topology', 'full', ['high', 'medium', 'low']],
    ];

    protected $description = 'Import the whole world from a manifest of source files';

    protected $signature = 'import:world {manifest}';

    private string $root;

    public function handle(): int
    {
        $path = $this->argument('manifest');
        $manifest = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        $this->root = dirname(realpath($path));

        $missing = array_diff(array_keys(self::STEPS), array_keys($manifest));
        if ($missing !== []) {
            $this->error('The manifest has no '.implode(', ', $missing).' section.');

            return Command::FAILURE;
        }

        // Checked before the first step, which already deletes the old world.
        foreach (self::REQUIRED as $key => $entries) {
            $missing = array_diff($entries, array_keys($manifest[$key]));
            if ($missing !== []) {
                $this->error("The section '$key' of the manifest names no ".implode(', ', $missing).'.');

                return Command::FAILURE;
            }
        }

        foreach (self::STEPS as $key => [$command, $argument, $options]) {
            $section = $manifest[$key];
            $arguments = [$argument => $this->resolve($section[$argument])];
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
