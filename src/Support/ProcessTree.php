<?php

namespace Jakyeru\LaravelShell\Support;

use Illuminate\Support\Facades\Process;

class ProcessTree
{
    /**
     * Stop a process and all of its child processes.
     */
    public static function kill(int $pid): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            Process::run(['taskkill', '/F', '/T', '/PID', (string) $pid]);
            return;
        }

        foreach ([$pid, ...static::children($pid)] as $id) {
            if (function_exists('posix_kill')) {
                @posix_kill($id, 15);
            } else {
                Process::run(['kill', '-TERM', (string) $id]);
            }
        }
    }

    /**
     * Get the child processes of a process.
     *
     * @return array<int>
     */
    protected static function children(int $pid): array
    {
        $result = Process::run(['pgrep', '-P', (string) $pid]);

        if (! $result->successful()) {
            return [];
        }

        $children = array_map('intval', preg_split('/\s+/', trim($result->output()), -1, PREG_SPLIT_NO_EMPTY));

        foreach ($children as $child) {
            $children = [...$children, ...static::children($child)];
        }

        return $children;
    }
}
