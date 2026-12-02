<?php

namespace Jakyeru\LaravelShell\Support;

use Illuminate\Support\Facades\Process;
use Throwable;

class Capabilities
{
    /**
     * How long the detected terminal helper is remembered, in seconds.
     */
    protected const int CACHE_FOR = 3600;

    /**
     * The detected terminal helper.
     */
    protected static string|false|null $terminal = null;

    /**
     * Get what the server supports.
     *
     * @return array{processes: bool, terminal: string|null, unlimited: bool, enabled: bool, interactive: bool}
     */
    public static function toArray(): array
    {
        return [
            'processes' => CommandRunner::canStartProcesses(),
            'terminal' => static::terminal(),
            'unlimited' => static::canRunWithoutTimeLimit(),
            'enabled' => (bool) config('laravel-shell.interactive', true),
            'interactive' => static::interactive(),
        ];
    }

    /**
     * Determine if commands can run in a terminal and read input.
     */
    public static function interactive(): bool
    {
        return config('laravel-shell.interactive', true)
            && CommandRunner::canStartProcesses()
            && static::canRunWithoutTimeLimit()
            && static::terminal() !== null;
    }

    /**
     * Determine if PHP may run for as long as a command needs.
     */
    public static function canRunWithoutTimeLimit(): bool
    {
        return function_exists('set_time_limit') || (int) ini_get('max_execution_time') === 0;
    }

    /**
     * Get the program that gives commands a terminal: "script" or "python".
     */
    public static function terminal(): ?string
    {
        if (static::$terminal === null) {
            static::$terminal = static::cachedTerminal() ?? static::detectTerminal();
        }

        return static::$terminal ?: null;
    }

    /**
     * Get the terminal helper found by an earlier request.
     */
    protected static function cachedTerminal(): string|false|null
    {
        $cache = json_decode((string) @file_get_contents(static::cacheFile()), true);

        if (! is_array($cache) || ! isset($cache['time']) || time() - $cache['time'] > self::CACHE_FOR) {
            return null;
        }

        return $cache['terminal'] ?? false;
    }

    /**
     * Find a program that can give commands a terminal.
     */
    protected static function detectTerminal(): string|false
    {
        $terminal = false;

        if (PHP_OS_FAMILY !== 'Windows' && CommandRunner::canStartProcesses()) {
            if (static::succeeds(['script', '--version'], 'util-linux')) {
                $terminal = 'script';
            } elseif (static::succeeds(['python3', '-c', 'import os, pty'])) {
                $terminal = 'python';
            }
        }

        $file = static::cacheFile();

        if (! is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }

        @file_put_contents($file, json_encode(['terminal' => $terminal ?: null, 'time' => time()]), LOCK_EX);

        return $terminal;
    }

    /**
     * Determine if a command runs successfully, optionally printing the given text.
     *
     * @param  array<string>  $command
     */
    protected static function succeeds(array $command, ?string $contains = null): bool
    {
        try {
            $result = Process::timeout(5)->run($command);
        } catch (Throwable) {
            return false;
        }

        return $result->successful()
            && ($contains === null || str_contains($result->output() . $result->errorOutput(), $contains));
    }

    /**
     * Get the path of the cache file.
     */
    protected static function cacheFile(): string
    {
        return storage_path('framework/laravel-shell/capabilities.json');
    }
}
