<?php

namespace NeraStatic\LaravelContent\Tests\Support;

use Illuminate\Support\Facades\Process;

/**
 * A throwaway Git repository in the folder of a test, untouched by the Git
 * configuration of the machine.
 */
final class Repository
{
    public const NERA_PRO = "Update a page\n\nEdited in the Nera Pro editor.\n\nNera-Pro: content";

    public function __construct(public readonly string $path)
    {
        $this->git('init', '--quiet', '--initial-branch=main');
    }

    public function git(string ...$arguments): string
    {
        return trim(Process::path($this->path)->env([
            'GIT_CONFIG_GLOBAL' => '/dev/null',
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_AUTHOR_NAME' => 'Author',
            'GIT_AUTHOR_EMAIL' => 'author@example.com',
            'GIT_COMMITTER_NAME' => 'Committer',
            'GIT_COMMITTER_EMAIL' => 'committer@example.com',
        ])->run(['git', ...array_values($arguments)])->throw()->output());
    }

    /**
     * Writes the files (null removes one), commits everything and returns
     * the hash of the commit.
     *
     * @param  array<string, ?string>  $files
     */
    public function commit(array $files, string $message = 'Change', ?string $author = null): string
    {
        foreach ($files as $path => $content) {
            $file = $this->path.'/'.$path;

            if ($content === null) {
                unlink($file);

                continue;
            }

            if (! is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }

            file_put_contents($file, $content);
        }

        $this->git('add', '--all');
        $this->git('commit', '--quiet', '--allow-empty', '--message='.$message, ...($author === null ? [] : ["--author=Somebody <{$author}>"]));

        return $this->git('rev-parse', 'HEAD');
    }
}
