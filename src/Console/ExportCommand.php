<?php

namespace NeraStatic\LaravelContent\Console;

use Illuminate\Console\Command;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Export\Exporter;
use NeraStatic\LaravelContent\Export\ExportFailed;
use Symfony\Component\Console\Formatter\OutputFormatter;

final class ExportCommand extends Command
{
    protected $signature = 'nera:export {--clear : Only remove the exported pages}';

    protected $description = 'Write the pages of the routes marked with neraStatic() as HTML files for the web server';

    public function handle(Exporter $exporter): int
    {
        $folder = 'public/'.Exporter::FOLDER.'/';

        try {
            if ($this->option('clear')) {
                $exporter->clear();
                $this->components->info("Removed {$folder}. Every page comes from Laravel now.");

                return self::SUCCESS;
            }

            $result = $exporter->run();
        } catch (ExportFailed|InvalidConfiguration $e) {
            // Whatever was written before is of the content as it is now,
            // but an export that broke off is better seen whole.
            try {
                $exporter->clear();
            } catch (ExportFailed) {
                // Said below already, or nothing can be done about it here.
            }

            $this->components->error(OutputFormatter::escape($e->getMessage()));

            return self::FAILURE;
        }

        if ($result->routes === 0) {
            $this->components->info('Nothing to export: no route is marked with neraStatic().');

            return self::SUCCESS;
        }

        foreach ($this->output->isVerbose() ? $result->written : [] as $address) {
            $this->components->twoColumnDetail(OutputFormatter::escape($address), 'written');
        }

        foreach ($result->errors as $error) {
            $this->components->error(OutputFormatter::escape($error));
        }

        foreach ($result->failed as $address => $reason) {
            $this->components->error(OutputFormatter::escape("{$address} is not exported: {$reason}. Laravel answers it."));
        }

        $pages = count($result->written) === 1 ? '1 page' : count($result->written).' pages';
        $this->components->info("Wrote {$pages} to {$folder}.");

        return $result->complete() ? self::SUCCESS : self::FAILURE;
    }
}
