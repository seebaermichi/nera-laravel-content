<?php

namespace NeraStatic\LaravelContent\Console;

use Illuminate\Console\Command;
use NeraStatic\LaravelContent\AppYaml;
use NeraStatic\LaravelContent\Assets;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Git;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\Path;
use RuntimeException;

final class GuardCommand extends Command
{
    /** The line Nera Pro writes into the message of each of its commits. */
    private const LINE = 'Edited in the Nera Pro editor.';

    protected $signature = 'nera:guard
        {from : The commit that is live, or any older one}
        {to=HEAD : The commit to deploy}';

    protected $description = 'Check that the commits of Nera Pro changed nothing but content';

    public function handle(Nera $nera): int
    {
        try {
            if ($nera->source() === 'branch') {
                throw new RuntimeException('With `source: branch` a second rule applies that this version cannot check yet.');
            }

            [$checked, $refused] = $this->check();
        } catch (RuntimeException $e) {
            $this->components->error('Not checked: '.$e->getMessage());

            return self::INVALID;
        }

        if ($refused === []) {
            $this->components->info($checked === 1 ? '1 commit of Nera Pro checked, it changed only content.' : "{$checked} commits of Nera Pro checked, they changed only content.");

            return self::SUCCESS;
        }

        $this->components->error('Commits of Nera Pro changed files that are no content:');

        foreach ($refused as [$commit, $path]) {
            // A path comes from the commit: nothing in it may control the terminal.
            $this->output->writeln('rule 1  '.substr($commit, 0, 10).'  '.addcslashes($path, "\0..\37\177"), $this->output::OUTPUT_RAW);
        }

        return self::FAILURE;
    }

    /**
     * Rule 1: a commit of Nera Pro touches pages of the content folder and
     * allowed files of the asset folder, nothing else.
     *
     * @return array{int, list<array{string, string}>} the number of commits of Nera Pro, and commit and path of each breach
     *
     * @throws RuntimeException when it cannot be checked
     */
    private function check(): array
    {
        $git = Git::at(base_path()) ?? throw new RuntimeException('there is no Git repository at the root of the app, or Git cannot read it.');
        $range = [];

        foreach (['from', 'to'] as $name) {
            $revision = $this->argument($name);
            $range[] = (is_string($revision) ? $git->commit($revision) : null)
                ?? throw new RuntimeException("the revision given as <{$name}> is unknown here.");
        }

        $log = $git->run('log', '-z', '--no-show-signature', '--format=%H%x1f%P%x1f%ae%x1f%ce%x1f%B', implode('..', $range), '--')
            ?? throw new RuntimeException('the commits could not be read.');
        $shallow = trim((string) $git->run('rev-parse', '--is-shallow-repository')) === 'true';
        $checked = 0;
        $refused = [];

        foreach (array_filter(explode("\0", $log), fn (string $entry): bool => $entry !== '') as $entry) {
            [$commit, $parents, $author, $committer, $message] = explode("\x1f", $entry, 5);
            $parent = explode(' ', $parents)[0];

            if ($parent === '' && $shallow) {
                throw new RuntimeException('the history is cut off here (a shallow clone). Fetch all of it: git fetch --unshallow');
            }

            if (! $this->fromNeraPro($author, $committer, $message)) {
                continue;
            }

            $checked++;
            $appYaml = $this->appYaml($git, $parent);

            foreach ($this->changes($git, $parent, $commit) as [$mode, $path]) {
                if (! $this->allowed($appYaml, $mode, $path)) {
                    $refused[] = [$commit, $path];
                }
            }
        }

        return [$checked, $refused];
    }

    private function fromNeraPro(string $author, string $committer, string $message): bool
    {
        $authors = array_map(
            fn (mixed $address): string => is_string($address) ? strtolower(trim($address)) : '',
            (array) config('nera.guard.authors'),
        );

        return array_intersect([strtolower($author), strtolower($committer)], array_filter($authors)) !== []
            || in_array(self::LINE, array_map(trim(...), explode("\n", $message)), true);
    }

    /**
     * The folders as they were before the commit, so no commit can move them
     * to where it writes.
     */
    private function appYaml(Git $git, string $parent): AppYaml
    {
        if ($parent === '' || $git->run('ls-tree', $parent, '--', AppYaml::FILE) === '') {
            return AppYaml::parse('');
        }

        $yaml = $git->run('show', $parent.':'.AppYaml::FILE)
            ?? throw new RuntimeException(AppYaml::FILE.' could not be read as it was in '.$parent.'.');

        try {
            return AppYaml::parse($yaml);
        } catch (InvalidConfiguration $e) {
            throw new RuntimeException("in {$parent}: ".$e->getMessage());
        }
    }

    /**
     * Mode and path of every file a commit changed against its first parent,
     * a renamed one with its old and its new path.
     *
     * @return list<array{string, string}>
     */
    private function changes(Git $git, string $parent, string $commit): array
    {
        $output = $git->run('diff-tree', '-r', '-z', '--raw', '--no-renames', '--ignore-submodules=none', '--no-commit-id',
            ...($parent === '' ? ['--root', $commit] : [$parent, $commit]))
            ?? throw new RuntimeException("the changes of {$commit} could not be read.");
        $fields = explode("\0", $output);
        $changes = [];

        // `:<old mode> <new mode> <old hash> <new hash> <status>`, then the path.
        for ($i = 0; isset($fields[$i + 1]); $i += 2) {
            $changes[] = [explode(' ', $fields[$i])[1], $fields[$i + 1]];
        }

        return $changes;
    }

    private function allowed(AppYaml $appYaml, string $mode, string $path): bool
    {
        // A regular file or a removed one: over a link or a submodule the web
        // server would deliver what lies outside the folder.
        if (! in_array($mode, ['100644', '100755', '000000'], true)) {
            return false;
        }

        $page = Path::below($appYaml->pages, $path);
        $asset = Path::below($appYaml->assets, $path);

        return ($page !== null && str_ends_with($page, '.md')) || ($asset !== null && Assets::allowed($asset));
    }
}
