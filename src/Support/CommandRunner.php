<?php

namespace Jakyeru\LaravelShell\Support;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\InputStream;

class CommandRunner
{
    /**
     * Runs the command with bash when available, otherwise with sh.
     */
    protected const string LAUNCHER = 'if command -v bash >/dev/null 2>&1; then exec bash -c "$1"; else exec sh -c "$1"; fi';

    /**
     * Printed by the exec fallback before the exit code.
     */
    protected const string EXIT_MARKER = '__LARAVEL_SHELL_EXIT__';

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
     * Determine if the shell reports the directory a command ends in.
     */
    public function tracksDirectory(): bool
    {
        return ! in_array($this->shellName(), ['powershell', 'pwsh', 'cmd'], true);
    }

    /**
     * Run a command, passing its output to the callback as it arrives.
     *
     * Options: "interactive" runs the command in a terminal that reads input,
     * "heartbeat" sends empty output while the command is quiet, so a closed
     * page is noticed, and "cols" and "rows" set the terminal size.
     *
     * @param  callable(string): void  $output
     * @param  array<string, string>  $env
     * @param  array{interactive?: bool, heartbeat?: bool, cols?: int, rows?: int}  $options
     * @return array{exitCode: int|null, directory: string|null, notices: array<string>}
     */
    public function run(string $command, string $directory, callable $output, array $env = [], array $options = []): array
    {
        $interactive = ($options['interactive'] ?? false) && Capabilities::interactive();
        $timeout = (int) config($interactive ? 'laravel-shell.interactive_timeout' : 'laravel-shell.timeout', $interactive ? 0 : 60);
        $maxOutput = $interactive ? 0 : (int) config('laravel-shell.max_output', 1024) * 1024;

        if (function_exists('set_time_limit')) {
            @set_time_limit($timeout > 0 ? $timeout + 30 : 0);
        }

        $env['LARAVEL_SHELL_PWD'] = $this->directoryFile();

        if (static::canStartProcesses()) {
            $result = $this->runProcess($command, $directory, $output, $env, $timeout, $maxOutput, [...$options, 'interactive' => $interactive]);
        } elseif (static::canExec()) {
            $result = $this->runExec($command, $directory, $output, $env, $timeout, $maxOutput);
        } else {
            return [
                'exitCode' => 1,
                'directory' => null,
                'notices' => [__('Laravel Shell needs the proc_open or exec PHP function, which are disabled on this server.')],
            ];
        }

        $result['directory'] = $this->readDirectoryFile();

        return $result;
    }

    /**
     * Run a command as a process.
     *
     * @param  callable(string): void  $output
     * @param  array<string, string>  $env
     * @param  array{interactive?: bool, heartbeat?: bool, cols?: int, rows?: int}  $options
     * @return array{exitCode: int|null, notices: array<string>}
     */
    protected function runProcess(string $command, string $directory, callable $output, array $env, int $timeout, int $maxOutput, array $options): array
    {
        $interactive = $options['interactive'] ?? false;
        $heartbeat = $options['heartbeat'] ?? false;
        $pending = '';
        $written = 0;
        $truncated = false;
        $timedOut = false;
        $exitCode = null;
        $notices = [];
        $lastOutput = microtime(true);

        $collect = function (string $type, string $buffer) use (&$pending, &$written, &$truncated, $maxOutput) {
            if ($truncated) {
                return;
            }

            if ($maxOutput > 0 && $written + strlen($buffer) > $maxOutput) {
                $buffer = substr($buffer, 0, $maxOutput - $written);
                $truncated = true;
            }

            $written += strlen($buffer);
            $pending .= $buffer;
        };

        $flush = function () use (&$pending, &$lastOutput, $output, $heartbeat) {
            if ($pending !== '' || ($heartbeat && microtime(true) - $lastOutput > 5)) {
                $output($pending);
                $pending = '';
                $lastOutput = microtime(true);
            }
        };

        $token = Str::random(32);
        $finished = false;
        $input = $interactive ? new InputStream : '';

        if ($interactive) {
            $this->startInput();
        }

        try {
            $command = $this->shellCommand($command);

            if ($interactive) {
                [$command, $extraEnv] = $this->terminalCommand($command, (int) ($options['cols'] ?? 80), (int) ($options['rows'] ?? 24));
                $env = [...$env, ...$extraEnv];
            }

            $process = Process::path($directory)
                ->env([...$env, 'LARAVEL_SHELL_RUN' => $token])
                ->input($input)
                ->forever()
                ->start($command, $collect);

            $pid = $process->id();

            $this->writeProcessFile($pid, $token);

            // Stop the command if PHP itself is stopped, e.g. by max_execution_time or a closed page.
            register_shutdown_function(function () use (&$finished, $pid, $token) {
                if (! $finished) {
                    ProcessTree::kill($pid, $token);
                    $this->deleteProcessFile();
                    $this->stopInput();
                }
            });

            $startedAt = microtime(true);
            $inputOffset = 0;
            $size = null;

            while ($process->running()) {
                $timedOut = $timeout > 0 && microtime(true) - $startedAt > $timeout;

                if ($timedOut || $truncated) {
                    ProcessTree::kill($pid, $token);
                    $process->stop(1);
                    break;
                }

                if ($interactive) {
                    $this->forwardInput($input, $inputOffset);
                    $this->applySize($pid, $size);
                }

                $flush();

                usleep($interactive ? 15000 : 30000);
            }

            if (! $timedOut && ! $truncated) {
                $exitCode = $process->wait()->exitCode();
            }
        } catch (ProcessSignaledException $e) {
            $exitCode = 128 + $e->getSignal();
        } catch (RuntimeException $e) {
            $notices[] = $e->getMessage();
        } finally {
            $finished = true;
            $this->deleteProcessFile();

            if ($interactive) {
                $input->close();
                $this->stopInput();
            }
        }

        if ($pending !== '') {
            $output($pending);
        }

        return ['exitCode' => $exitCode, 'notices' => [...$notices, ...$this->notices($timedOut ? $timeout : null, $truncated)]];
    }

    /**
     * Wrap a command so it runs in a terminal of the given size.
     *
     * @param  array<string>  $command
     * @return array{array<string>, array<string, string>}
     */
    protected function terminalCommand(array $command, int $cols, int $rows): array
    {
        $script = 'stty cols ' . max(20, min(1000, $cols)) . ' rows ' . max(5, min(1000, $rows)) . ' 2>/dev/null; exec '
            . implode(' ', array_map('escapeshellarg', $command));

        if (Capabilities::terminal() === 'script') {
            return [['script', '-qfec', $script, '/dev/null'], ['SHELL' => '/bin/sh']];
        }

        $python = 'import os, pty, sys; s = pty.spawn(sys.argv[1:]); '
            . 'sys.exit(os.waitstatus_to_exitcode(s) if hasattr(os, "waitstatus_to_exitcode") else s >> 8)';

        return [['python3', '-c', $python, '/bin/sh', '-c', $script], []];
    }

    /**
     * Send input to the running command.
     */
    public function write(string $data): void
    {
        if (is_file($this->file('in'))) {
            @file_put_contents($this->file('in'), $data, FILE_APPEND | LOCK_EX);
        }
    }

    /**
     * Resize the terminal of the running command.
     */
    public function resize(int $cols, int $rows): void
    {
        if (is_file($this->file('in'))) {
            @file_put_contents($this->file('size'), max(20, min(1000, $cols)) . ' ' . max(5, min(1000, $rows)), LOCK_EX);
        }
    }

    /**
     * Start accepting input for the command.
     */
    protected function startInput(): void
    {
        $file = $this->file('in');

        if (! is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }

        @file_put_contents($file, '');
        @unlink($this->file('size'));
    }

    /**
     * Stop accepting input for the command.
     */
    protected function stopInput(): void
    {
        @unlink($this->file('in'));
        @unlink($this->file('size'));
    }

    /**
     * Pass new input to the command.
     */
    protected function forwardInput(InputStream $input, int &$offset): void
    {
        $file = $this->file('in');

        clearstatcache(true, $file);

        if ((int) @filesize($file) <= $offset || ! $handle = @fopen($file, 'rb')) {
            return;
        }

        flock($handle, LOCK_SH);
        fseek($handle, $offset);
        $data = (string) stream_get_contents($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        if ($data !== '') {
            $offset += strlen($data);
            $input->write($data);
        }
    }

    /**
     * Apply a new terminal size, if one was requested.
     */
    protected function applySize(int $pid, ?string &$current): void
    {
        $size = @file_get_contents($this->file('size'));

        if ($size === false || $size === $current || ! preg_match('/^(\d+) (\d+)$/', $size, $matches)) {
            return;
        }

        $current = $size;

        // The terminal belongs to the helper's child process.
        $children = trim((string) @file_get_contents("/proc/{$pid}/task/{$pid}/children"));
        $child = (int) strtok($children, ' ');
        $device = $child > 0 ? @readlink("/proc/{$child}/fd/0") : false;

        if ($device && str_starts_with($device, '/dev/pts/')) {
            Process::run(['stty', '-F', $device, 'cols', $matches[1], 'rows', $matches[2]]);
        }
    }

    /**
     * Run a command with exec, for servers that do not allow proc_open.
     *
     * @param  callable(string): void  $output
     * @param  array<string, string>  $env
     * @return array{exitCode: int|null, notices: array<string>}
     */
    protected function runExec(string $command, string $directory, callable $output, array $env, int $timeout, int $maxOutput): array
    {
        $run = implode(' ', array_map('escapeshellarg', $this->shellCommand($command)));

        if ($timeout > 0) {
            $run = "if command -v timeout >/dev/null 2>&1; then timeout -k 5 {$timeout} {$run}; else {$run}; fi";
        }

        $exports = '';

        foreach ($env as $key => $value) {
            $exports .= "export {$key}=" . escapeshellarg($value) . '; ';
        }

        $script = $exports . 'cd ' . escapeshellarg($directory) . " && { {$run} < /dev/null; c=\$?; printf '\\n%s%s' " . self::EXIT_MARKER . ' "$c"; } 2>&1';

        if ($maxOutput > 0) {
            $script .= ' | head -c ' . ($maxOutput + strlen(self::EXIT_MARKER) + 8);
        }

        $lines = [];

        exec($script . ' 2>&1', $lines);

        $exitCode = null;

        if ($lines && str_starts_with(end($lines), self::EXIT_MARKER)) {
            $exitCode = (int) substr(array_pop($lines), strlen(self::EXIT_MARKER));

            if (end($lines) === '') {
                array_pop($lines);
            }
        }

        $text = implode("\n", $lines);
        $truncated = $maxOutput > 0 && (strlen($text) > $maxOutput || $exitCode === null);
        $timedOut = $timeout > 0 && $exitCode === 124;

        if ($truncated) {
            $text = substr($text, 0, $maxOutput);
        }

        if ($text !== '') {
            $output($text . "\n");
        }

        return ['exitCode' => $exitCode, 'notices' => $this->notices($timedOut ? $timeout : null, $truncated)];
    }

    /**
     * Get the timeout and truncation notices.
     *
     * @return array<string>
     */
    protected function notices(?int $timedOutAfter, bool $truncated): array
    {
        $notices = [];

        if ($timedOutAfter !== null) {
            $notices[] = __('Command stopped after :seconds seconds.', ['seconds' => $timedOutAfter]);
        }

        if ($truncated) {
            $notices[] = __('Output truncated.');
        }

        return $notices;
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
     * Get the name of the configured shell.
     */
    protected function shellName(): string
    {
        $shell = config('laravel-shell.shell');

        if (! $shell) {
            return PHP_OS_FAMILY === 'Windows' ? 'powershell' : 'sh';
        }

        return strtolower(pathinfo($shell, PATHINFO_FILENAME));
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

        // Saves the directory the command ends in, so "cd" carries over to the next command.
        $script = "exec 2>&1; {$command}\nlaravel_shell_status=\$?\npwd -P > \"\$LARAVEL_SHELL_PWD\" 2>/dev/null\nexit \$laravel_shell_status";

        if (! $shell) {
            return ['/bin/sh', '-c', self::LAUNCHER, 'laravel-shell', $script];
        }

        return match ($this->shellName()) {
            'powershell', 'pwsh' => [$shell, '-Command', $command],
            'cmd' => [$shell, '/c', $command],
            default => [$shell, '-c', $script],
        };
    }

    /**
     * Get the path of a file belonging to this runner.
     */
    protected function file(string $extension): string
    {
        return storage_path('framework/laravel-shell/' . sha1($this->id) . '.' . $extension);
    }

    /**
     * Get the path of the file holding the running process.
     */
    protected function processFile(): string
    {
        return $this->file('json');
    }

    /**
     * Get the path of the file the shell writes its final directory to.
     */
    protected function directoryFile(): string
    {
        $file = $this->file('pwd');

        if (! is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }

        @unlink($file);

        return $file;
    }

    /**
     * Get the directory the last command ended in.
     */
    protected function readDirectoryFile(): ?string
    {
        $file = $this->file('pwd');
        $directory = trim((string) @file_get_contents($file));

        @unlink($file);

        return $directory !== '' && is_dir($directory) ? str_replace('\\', '/', $directory) : null;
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
