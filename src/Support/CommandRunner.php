<?php

namespace Jakyeru\LaravelShell\Support;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\RuntimeException;

class CommandRunner
{
    /**
     * Runs the command with bash when available, otherwise with sh.
     */
    protected const string LAUNCHER = 'if command -v bash >/dev/null 2>&1; then exec bash -c "$1"; else exec sh -c "$1"; fi';

    /**
     * Printed by the exec fallback when a command timed out.
     */
    protected const string TIMEOUT_MARKER = '__LARAVEL_SHELL_TIMEOUT__';

    /**
     * Create a new command runner.
     */
    public function __construct(protected string $id)
    {
        //
    }

    /**
     * Determine if commands can be run as processes.
     */
    public static function canStartProcesses(): bool
    {
        foreach (['proc_open', 'proc_get_status', 'proc_close', 'proc_terminate'] as $function) {
            if (! function_exists($function)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Determine if commands can be run with exec.
     */
    public static function canExec(): bool
    {
        return PHP_OS_FAMILY !== 'Windows' && function_exists('exec');
    }

    /**
     * Determine if running commands can be stopped.
     */
    public static function canCancel(): bool
    {
        return static::canStartProcesses();
    }

    /**
     * Run a command and return its output.
     */
    public function run(string $command, string $directory): string
    {
        $timeout = (int) config('laravel-shell.timeout', 60);
        $maxOutput = (int) config('laravel-shell.max_output', 1024) * 1024;

        if (function_exists('set_time_limit')) {
            @set_time_limit($timeout > 0 ? $timeout + 30 : 0);
        }

        if (static::canStartProcesses()) {
            return $this->runProcess($command, $directory, $timeout, $maxOutput);
        }

        if (static::canExec()) {
            return $this->runExec($command, $directory, $timeout, $maxOutput);
        }

        return __('Laravel Shell needs the proc_open or exec PHP function, which are disabled on this server.');
    }

    /**
     * Run a command as a process.
     */
    protected function runProcess(string $command, string $directory, int $timeout, int $maxOutput): string
    {
        $output = '';
        $truncated = false;
        $timedOut = false;

        $collect = function (string $type, string $buffer) use (&$output, &$truncated, $maxOutput) {
            if ($truncated) {
                return;
            }

            $output .= $buffer;

            if ($maxOutput > 0 && strlen($output) > $maxOutput) {
                $output = substr($output, 0, $maxOutput);
                $truncated = true;
            }
        };

        $token = Str::random(32);
        $finished = false;

        try {
            $process = Process::path($directory)
                ->env(['LARAVEL_SHELL_RUN' => $token])
                ->input('')
                ->forever()
                ->start($this->shellCommand($command), $collect);

            $pid = $process->id();

            $this->writeProcessFile($pid, $token);

            // Stop the command if PHP itself is stopped, e.g. by max_execution_time.
            register_shutdown_function(function () use (&$finished, $pid, $token) {
                if (! $finished) {
                    ProcessTree::kill($pid, $token);
                    $this->deleteProcessFile();
                }
            });

            $startedAt = microtime(true);

            while ($process->running()) {
                $timedOut = $timeout > 0 && microtime(true) - $startedAt > $timeout;

                if ($timedOut || $truncated) {
                    ProcessTree::kill($pid, $token);
                    $process->stop(1);
                    break;
                }

                usleep(50000);
            }
        } catch (RuntimeException $e) {
            $output .= $e->getMessage();
        } finally {
            $finished = true;
            $this->deleteProcessFile();
        }

        return $this->withNotices($output, $timedOut ? $timeout : null, $truncated);
    }

    /**
     * Run a command with exec, for servers that do not allow proc_open.
     */
    protected function runExec(string $command, string $directory, int $timeout, int $maxOutput): string
    {
        $run = implode(' ', array_map('escapeshellarg', $this->shellCommand($command)));

        if ($timeout > 0) {
            $run = "if command -v timeout >/dev/null 2>&1; then timeout -k 5 {$timeout} {$run}; else {$run}; fi";
        }

        $script = 'cd ' . escapeshellarg($directory) . " && { {$run} < /dev/null; [ \$? -eq 124 ] && echo " . self::TIMEOUT_MARKER . '; } 2>&1';

        if ($maxOutput > 0) {
            $script .= ' | head -c ' . ($maxOutput + 1);
        }

        $lines = [];

        exec($script . ' 2>&1', $lines);

        $timedOut = end($lines) === self::TIMEOUT_MARKER;

        if ($timedOut) {
            array_pop($lines);
        }

        $output = implode("\n", $lines);
        $truncated = $maxOutput > 0 && strlen($output) > $maxOutput;

        if ($truncated) {
            $output = substr($output, 0, $maxOutput);
        }

        return $this->withNotices($output, $timedOut ? $timeout : null, $truncated);
    }

    /**
     * Add timeout and truncation notices to the output.
     */
    protected function withNotices(string $output, ?int $timedOutAfter, bool $truncated): string
    {
        if ($timedOutAfter !== null) {
            $output = rtrim($output);
            $output .= ($output === '' ? '' : "\n") . __('Command stopped after :seconds seconds.', ['seconds' => $timedOutAfter]);
        }

        if ($truncated) {
            $output = rtrim($output) . "\n" . __('Output truncated.');
        }

        return $output;
    }

    /**
     * Stop the running command.
     */
    public function cancel(): void
    {
        $process = $this->readProcessFile();

        $this->deleteProcessFile();

        if (! $process || ! ProcessTree::belongsTo($process['pid'], $process['token'])) {
            return;
        }

        ProcessTree::kill($process['pid'], $process['token']);
    }

    /**
     * Create the shell command.
     *
     * @return array<string>
     */
    protected function shellCommand(string $command): array
    {
        $shell = config('laravel-shell.shell');

        if (! $shell && PHP_OS_FAMILY === 'Windows') {
            $shell = 'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
            $shell = is_file($shell) ? $shell : 'powershell.exe';
        }

        if (! $shell) {
            return ['/bin/sh', '-c', self::LAUNCHER, 'laravel-shell', "exec 2>&1\n" . $command];
        }

        return match (strtolower(pathinfo($shell, PATHINFO_FILENAME))) {
            'powershell', 'pwsh' => [$shell, '-Command', $command],
            'cmd' => [$shell, '/c', $command],
            default => [$shell, '-c', "exec 2>&1\n" . $command],
        };
    }

    /**
     * Get the path of the file holding the running process.
     */
    protected function processFile(): string
    {
        return storage_path('framework/laravel-shell/' . sha1($this->id) . '.json');
    }

    /**
     * Remember the running process.
     */
    protected function writeProcessFile(int $pid, string $token): void
    {
        $file = $this->processFile();

        if (! is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }

        @file_put_contents($file, json_encode(['pid' => $pid, 'token' => $token, 'time' => time()]), LOCK_EX);
    }

    /**
     * Get the running process.
     *
     * @return array{pid: int, token: string}|null
     */
    protected function readProcessFile(): ?array
    {
        $process = json_decode((string) @file_get_contents($this->processFile()), true);

        if (! is_array($process) || ! isset($process['pid'], $process['token'], $process['time'])) {
            return null;
        }

        $timeout = (int) config('laravel-shell.timeout', 60);

        // Ignore files left behind by a request that was stopped abruptly.
        if ($timeout > 0 && time() - $process['time'] > $timeout + 60) {
            return null;
        }

        return ['pid' => (int) $process['pid'], 'token' => (string) $process['token']];
    }

    /**
     * Forget the running process.
     */
    protected function deleteProcessFile(): void
    {
        @unlink($this->processFile());
    }
}
