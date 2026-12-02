<?php

namespace Jakyeru\LaravelShell\Http\Livewire;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Jakyeru\LaravelShell\LaravelShellServiceProvider;
use Jakyeru\LaravelShell\Rules\CommandRule;
use Jakyeru\LaravelShell\Support\ProcessTree;
use Livewire\Attributes\Async;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

class Terminal extends Component
{
    /**
     * The current directory.
     *
     * @var string
     */
    #[Locked]
    public string $currentDirectory;

    /**
     * Authorize every request.
     */
    public function boot(): void
    {
        abort_unless(Gate::allows(LaravelShellServiceProvider::GATE), 403);
    }

    /**
     * Mount the component.
     */
    #[Layout('laravel-shell::layouts.app')]
    public function mount(): void
    {
        $this->changeDirectory(base_path(), false);
    }

    /**
     * Render the component.
     */
    public function render(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View|\Illuminate\Contracts\Foundation\Application
    {
        return view('laravel-shell::livewire.terminal');
    }

    /**
     * Run a command.
     */
    public function runCommand(string $command): void
    {
        $command = trim($command);

        if (! is_dir($this->currentDirectory)) {
            $this->changeDirectory(base_path(), false);
            $this->dispatch('laravel-shell:terminal-output', [
                'output' => [__('The current directory no longer exists. Returned to the application root.')],
                'directory' => $this->currentDirectory,
            ]);
            return;
        }

        if ($command === 'cd' || Str::startsWith($command, 'cd ')) {
            $target = trim(substr($command, 2));
            $this->changeDirectory($target === '' ? base_path() : $target);
            return;
        }

        $validator = validator(['command' => $command], [
            'command' => ['required', new CommandRule],
        ]);

        if ($validator->fails()) {
            $this->dispatch('laravel-shell:terminal-output', ['output' => [$validator->errors()->first()]]);
            return;
        }

        if (! function_exists('proc_open')) {
            $this->dispatch('laravel-shell:terminal-output', ['output' => [__('Laravel Shell needs the proc_open PHP function, which is disabled on this server.')]]);
            return;
        }

        $output = '';
        $truncated = false;
        $maxOutput = (int) config('laravel-shell.max_output', 1024) * 1024;

        $timedOut = false;
        $timeout = (int) config('laravel-shell.timeout', 60);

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

        try {
            $process = Process::path($this->currentDirectory)
                ->input('')
                ->forever()
                ->start($this->shellCommand($command), $collect);

            Cache::put($this->processCacheKey(), $process->id(), now()->addDay());

            $startedAt = microtime(true);

            while ($process->running()) {
                $timedOut = $timeout > 0 && microtime(true) - $startedAt > $timeout;

                if ($timedOut || $truncated) {
                    ProcessTree::kill($process->id());
                    $process->stop(1);
                    break;
                }

                usleep(50000);
            }
        } catch (RuntimeException $e) {
            $output .= $e->getMessage();
        } finally {
            Cache::forget($this->processCacheKey());
        }

        if ($timedOut) {
            $output = rtrim($output);
            $output .= ($output === '' ? '' : "\n") . __('Command stopped after :seconds seconds.', ['seconds' => $timeout]);
        }

        if ($truncated) {
            $output = rtrim($output) . "\n" . __('Output truncated.');
        }

        $this->dispatch('laravel-shell:terminal-output', ['output' => $this->splitLines($output)]);
    }

    /**
     * Stop the running command.
     */
    #[Async]
    #[Renderless]
    public function cancelCommand(): void
    {
        if ($pid = Cache::pull($this->processCacheKey())) {
            ProcessTree::kill($pid);
        }
    }

    /**
     * Get the cache key for the running command.
     */
    protected function processCacheKey(): string
    {
        return 'laravel-shell:process:' . sha1(session()->getId() . '|' . $this->getId());
    }

    /**
     * Split the command output into lines.
     *
     * @return array<string>
     */
    protected function splitLines(string $output): array
    {
        $output = rtrim($output);

        if ($output === '') {
            return [];
        }

        return array_map('rtrim', preg_split('/\r?\n/', $output));
    }

    /**
     * Change the current directory.
     */
    protected function changeDirectory(string $directory, bool $dispatch = true): void
    {
        if (! $this->isAbsolutePath($directory) && isset($this->currentDirectory)) {
            $directory = $this->currentDirectory . '/' . $directory;
        }

        if (! is_dir($directory)) {
            $this->dispatch('laravel-shell:terminal-output', ['output' => [__('Directory does not exist.')]]);
            return;
        }

        if (PHP_OS_FAMILY !== 'Windows' && ! is_executable($directory)) {
            $this->dispatch('laravel-shell:terminal-output', ['output' => [__('Permission denied.')]]);
            return;
        }

        $this->currentDirectory = str_replace('\\', '/', realpath($directory));

        if ($dispatch) {
            $this->dispatch('laravel-shell:directory-change', ['directory' => $this->currentDirectory]);
        }
    }

    /**
     * Determine if the given path is absolute.
     */
    protected function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('#^[a-zA-Z]:[\\\\/]#', $path) === 1;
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
}