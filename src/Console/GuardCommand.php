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
    /** The line Nera Pro ends the message of each of its commits to a content project with. */
    private const LINE = 'Nera-Pro: content';

    protected $signature = 'nera:guard
        {from : The commit that is live, or any older one}
        {to=HEAD : The commit to deploy}
        {--remote=origin : The remote whose content branch is compared (source: branch)}';

    protected $description = 'Check that Nera Pro changed nothing but content, and in the live way that content changed on the content branch only';

    public function handle(Nera $nera): int
    {
        try {
            $git = Git::at(base_path()) ?? throw new RuntimeException('there is no Git repository at the root of the app, or Git cannot read it.');
            $range = [];

            foreach (['from', 'to'] as $name) {
                $revision = $this->argument($name);
                $range[] = (is_string($revision) ? $git->commit($revision) : null)
                    ?? throw new RuntimeException("the revision given as <{$name}> is unknown here.");
            }

            [$checked, $refused] = $this->check($git, $range);
            $compared = null;

            if ($nera->source() === 'branch') {
                [$compared, $differing] = $this->compare($git, $range);
                $refused = [...$refused, ...$differing];
            }
        } catch (InvalidConfiguration|RuntimeException $e) {
            $this->components->error('Not checked: '.$e->getMessage());

            return self::INVALID;
        }

        if ($refused === []) {
            $this->components->info($checked === 1 ? '1 commit of Nera Pro checked, it changed only content.' : "{$checked} commits of Nera Pro checked, they changed only content.");

            if ($compared !== null) {
                $this->components->info($compared === 1 ? '1 changed content file checked, it is as on the content branch.' : "{$compared} changed content files checked, they are as on the content branch.");
            }

            return self::SUCCESS;
        }

        $this->components->error('Rule 1: a commit of Nera Pro changed a file that is no content. Rule 2: content changed that does not come from the content branch.');

        foreach ($refused as [$rule, $commit, $path]) {
            // A path comes from the commit: nothing in it may control the terminal.
            $this->output->writeln("rule {$rule}  ".substr($commit, 0, 10).'  '.addcslashes($path, "\0..\37\177"), $this->output::OUTPUT_RAW);
        }

        return self::FAILURE;
    }

    /**
     * Rule 1: a commit of Nera Pro touches pages of the content folder and
     * allowed files of the asset folder, nothing else.
     *
     * @param  array{string, string}  $range
     * @return array{int, list<array{int, string, string}>} the number of commits of Nera Pro, and rule, commit and path of each breach
     *
     * @throws RuntimeException when it cannot be checked
     */
    private function check(Git $git, array $range): array
    {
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

            foreach ($this->changes($git, $parent, $commit) as [$mode, $path, $blob]) {
                if (! $this->allowed($git, $appYaml, $mode, $path, $blob)) {
                    $refused[] = [1, $commit, $path];
                }
            }
        }

        return [$checked, $refused];
    }

    /**
     * Rule 2, the live way: content changes on the content branch only. A
     * file of the two folders that differs between the two commits is as at
     * the head of the content branch or as that branch had it before; one
     * that is gone is gone there too.
     *
     * @param  array{string, string}  $range
     * @return array{int, list<array{int, string, string}>} the number of files compared, and rule, commit and path of each breach
     *
     * @throws RuntimeException when it cannot be checked
     */
    private function compare(Git $git, array $range): array
    {
        [$from, $to] = $range;
        $remote = $this->option('remote');
        $branch = config('nera.branch');

        if (! is_string($remote) || ! is_string($branch) || preg_match('~^[\w.-]+(/[\w.-]+)*$~D', $remote.'/'.$branch) !== 1) {
            throw new RuntimeException('the remote or the content branch has a name Git cannot be asked for.');
        }

        $head = $git->commit("refs/remotes/{$remote}/{$branch}")
            ?? throw new RuntimeException("the content branch is not known here. Fetch it: git fetch {$remote} {$branch}:refs/remotes/{$remote}/{$branch}");
        $appYaml = $this->appYaml($git, $to);
        $folders = [$appYaml->pages, $appYaml->assets];

        $changed = $git->run('--literal-pathspecs', 'diff-tree', '-r', '-z', '--raw', '--no-abbrev', '--no-renames', '--ignore-submodules=none', $from, $to, '--', ...$folders)
            ?? throw new RuntimeException('the changes between the two commits could not be read.');
        $listed = $git->run('--literal-pathspecs', 'ls-tree', '-r', '-z', $head, '--', ...$folders)
            ?? throw new RuntimeException('the content branch could not be read.');

        // `<mode> <type> <hash>`, a tab, the path.
        $there = [];

        foreach (array_filter(explode("\0", $listed), fn (string $entry): bool => $entry !== '') as $entry) {
            [$meta, $path] = explode("\t", $entry, 2);
            $there[$path] = explode(' ', $meta)[2];
        }

        $fields = explode("\0", $changed);
        $compared = 0;
        $refused = [];

        // `:<old mode> <new mode> <old hash> <new hash> <status>`, then the path.
        for ($i = 0; isset($fields[$i + 1]); $i += 2) {
            [, $mode, , $hash] = explode(' ', $fields[$i]);
            $path = $fields[$i + 1];
            $compared++;

            if ($mode === '000000' ? ! isset($there[$path]) : (($there[$path] ?? null) === $hash || $this->had($git, $head, $path, $hash))) {
                continue;
            }

            $commit = trim((string) $git->run('--literal-pathspecs', 'log', '-1', '--format=%H', "{$from}..{$to}", '--', $path));
            $refused[] = [2, $commit === '' ? $to : $commit, $path];
        }

        return [$compared, $refused];
    }

    /**
     * Whether a file had this content at some time on the content branch:
     * the branch may have moved on since it was merged.
     *
     * @throws RuntimeException when the history of the branch is cut off
     */
    private function had(Git $git, string $head, string $path, string $hash): bool
    {
        $log = $git->run('--literal-pathspecs', 'log', '-m', '--raw', '--no-abbrev', '--no-renames', '--format=', $head, '--', $path)
            ?? throw new RuntimeException('the history of the content branch could not be read.');

        foreach (explode("\n", $log) as $line) {
            if (str_starts_with($line, ':') && (explode(' ', $line)[3] ?? null) === $hash) {
                return true;
            }
        }

        if (trim((string) $git->run('rev-parse', '--is-shallow-repository')) === 'true') {
            throw new RuntimeException('the history is cut off here (a shallow clone), so an older state of the content branch cannot be told from a change on the main branch. Fetch all of it: git fetch --unshallow');
        }

        return false;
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
     * Mode, path and new blob of every file a commit changed against its
     * first parent, a renamed one with its old and its new path.
     *
     * @return list<array{string, string, string}>
     */
    private function changes(Git $git, string $parent, string $commit): array
    {
        $output = $git->run('diff-tree', '-r', '-z', '--raw', '--no-abbrev', '--no-renames', '--ignore-submodules=none', '--no-commit-id',
            ...($parent === '' ? ['--root', $commit] : [$parent, $commit]))
            ?? throw new RuntimeException("the changes of {$commit} could not be read.");
        $fields = explode("\0", $output);
        $changes = [];

        // `:<old mode> <new mode> <old hash> <new hash> <status>`, then the path.
        for ($i = 0; isset($fields[$i + 1]); $i += 2) {
            [, $mode, , $blob] = explode(' ', $fields[$i]);
            $changes[] = [$mode, $fields[$i + 1], $blob];
        }

        return $changes;
    }

    /**
     * @throws RuntimeException when a written asset cannot be read
     */
    private function allowed(Git $git, AppYaml $appYaml, string $mode, string $path, string $blob): bool
    {
        // A regular file or a removed one: over a link or a submodule the web
        // server would deliver what lies outside the folder.
        if (! in_array($mode, ['100644', '100755', '000000'], true)) {
            return false;
        }

        $page = Path::below($appYaml->pages, $path);
        $asset = Path::below($appYaml->assets, $path);

        if ($page !== null && str_ends_with($page, '.md')) {
            return true;
        }

        if ($asset === null || ! Assets::allowed($asset)) {
            return false;
        }

        // A removed file holds nothing; a written one starts as its name says.
        return $mode === '000000' || Assets::genuine($asset, $git->run('cat-file', 'blob', $blob)
            ?? throw new RuntimeException("{$path} could not be read as the commit wrote it."));
    }
}
