<?php

namespace Jakyeru\LaravelShell\Support;

use Illuminate\Support\Facades\Process;

class ProcessTree
{
    /**
     * Stop a process and all of its child processes.
     */
    public static function kill(int $pid, ?string $token = null): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            Process::run(['taskkill', '/F', '/T', '/PID', (string) $pid]);
            return;
        }

        $children = array_values(array_diff(array_unique([
            ...($token ? static::withToken($token) : []),
            ...static::children($pid),
        ]), [$pid]));

        static::signal([$pid, ...$children], 15);

        $deadline = microtime(true) + 1;

        while ($children && microtime(true) < $deadline) {
            usleep(50000);
            $children = array_values(array_filter($children, static::isRunning(...)));
        }

        static::signal($children, 9);
    }

    /**
     * Determine if the process belongs to the given token.
     */
    public static function belongsTo(int $pid, string $token): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return true;
        }

        $environment = @file_get_contents("/proc/{$pid}/environ");

        if ($environment === false) {
            return ! is_dir('/proc') && static::isRunning($pid);
        }

        return str_contains($environment, "LARAVEL_SHELL_RUN={$token}");
    }

    /**
     * Find processes carrying the given token.
     *
     * @return array<int>
     */
    protected static function withToken(string $token): array
    {
        $pids = [];

        foreach (glob('/proc/[0-9]*', GLOB_ONLYDIR) ?: [] as $directory) {
            $pid = (int) basename($directory);

            if ($pid !== getmypid() && static::belongsTo($pid, $token)) {
                $pids[] = $pid;
            }
        }

        return $pids;
    }

    /**
     * Get the child processes of a process using pgrep, when available.
     *
     * @return array<int>
     */
    protected static function children(int $pid): array
    {
        try {
            $result = Process::run(['pgrep', '-P', (string) $pid]);
        } catch (\Throwable) {
            return [];
        }

        if (! $result->successful()) {
            return [];
        }

        $children = array_map('intval', preg_split('/\s+/', trim($result->output()), -1, PREG_SPLIT_NO_EMPTY));

        foreach ($children as $child) {
            $children = [...$children, ...static::children($child)];
        }

        return $children;
    }

    /**
     * Send a signal to the given processes.
     *
     * @param  array<int>  $pids
     */
    protected static function signal(array $pids, int $signal): void
    {
        if (! $pids) {
            return;
        }

        if (function_exists('posix_kill')) {
            foreach ($pids as $pid) {
                @posix_kill($pid, $signal);
            }

            return;
        }

        try {
            Process::run(['/bin/sh', '-c', "kill -{$signal} " . implode(' ', array_map('intval', $pids))]);
        } catch (\Throwable) {
            //
        }
    }

    /**
     * Determine if a process is still running.
     */
    protected static function isRunning(int $pid): bool
    {
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }

        $stat = @file_get_contents("/proc/{$pid}/stat");

        // Zombie processes have already exited.
        return $stat !== false && ! preg_match('/\) Z /', $stat);
    }
}
