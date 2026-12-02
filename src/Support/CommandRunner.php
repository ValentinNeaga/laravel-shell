<?php

namespace Jakyeru\LaravelShell\Support;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

class CommandRunner
{
    /**
     * Create a new command runner.
     */
    public function __construct(protected string $id)
    {
        //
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

        if ($timedOut) {
            $output = rtrim($output);
            $output .= ($output === '' ? '' : "\n") . __('Command stopped after :seconds seconds.', ['seconds' => $timeout]);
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
        $shell = config('laravel-shell.shell') ?: $this->defaultShell();

        return match (strtolower(pathinfo($shell, PATHINFO_FILENAME))) {
            'powershell', 'pwsh' => [$shell, '-Command', $command],
            'cmd' => [$shell, '/c', $command],
            default => [$shell, '-c', "exec 2>&1\n" . $command],
        };
    }

    /**
     * Get the default shell for the current operating system.
     */
    protected function defaultShell(): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $powershell = 'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';

            return is_file($powershell) ? $powershell : 'powershell.exe';
        }

        return (new ExecutableFinder)->find('bash') ?? '/bin/sh';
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
