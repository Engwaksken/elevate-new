<?php

namespace App\Console\Commands;

use App\Services\Import\LegacyLearningImporter;
use Illuminate\Console\Command;
use RuntimeException;

class ImportLegacyLearning extends Command
{
    protected $signature = 'legacy:import-learning
        {folder : Folder with the prepared files 1_branches.csv to 6_certificates.csv}
        {--programme=DE : Code or name of the programme they belong to}
        {--commit : Save the import. Without it this is a trial run that changes nothing}';

    protected $description = 'Bring participants, courses, branches, cohorts, enrolments and certificates over from the old learning site';

    public function handle(LegacyLearningImporter $importer): int
    {
        $commit = (bool) $this->option('commit');
        $this->line($commit ? 'Importing. Nothing is saved unless every row is accepted...' : 'Trial run: nothing will be saved...');

        try {
            $result = $importer->run((string) $this->argument('folder'), (string) $this->option('programme'), $commit);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            $this->line('Nothing was saved.');

            return self::FAILURE;
        }

        $this->table(['Record', 'New', 'Already here', 'Not added'], collect($result['counts'])
            ->map(fn ($c, $name) => [$name === 'user' ? 'participant' : $name, $c['new'], $c['matched'], $c['skipped']])->values());

        $this->list('Good to know', $result['notes']);
        $this->list('Problems to fix in the files', $result['problems']);

        if ($result['problems']) {
            $this->error(count($result['problems']).' problem(s). Nothing was saved.');

            return self::FAILURE;
        }

        $result['saved']
            ? $this->info('Import saved.')
            : $this->info('Trial run finished with no problems. Nothing was saved. Add --commit to import.');

        return self::SUCCESS;
    }

    private function list(string $title, array $entries): void
    {
        if (! $entries) {
            return;
        }
        $this->newLine();
        $this->line($title.' ('.count($entries).'):');
        foreach (array_slice($entries, 0, 100) as $entry) {
            $this->line("  {$entry['file']} [{$entry['record']}] {$entry['message']}");
        }
        if (count($entries) > 100) {
            $this->line('  ...and '.(count($entries) - 100).' more.');
        }
    }
}
