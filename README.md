<p align="center">
    <a href="https://github.com/ValentinNeaga/Laravel-Shell">
        <picture>
            <source media="(prefers-color-scheme: dark)" srcset=".github/logo-dark.png">
            <img src=".github/logo-light.png" alt="Laravel-Shell" height="110">
        </picture>
    </a>
</p>

<p align="center">
    Laravel-Shell adds a terminal interface to your web application, allowing you to run shell commands directly from your browser.
</p>

<p align="center">
    <a href="https://github.com/ValentinNeaga/Laravel-Shell/releases"><img src="https://img.shields.io/github/v/release/ValentinNeaga/Laravel-Shell?style=flat-square&color=6aaef0&label=release" alt="release"></a>
    <a href="https://packagist.org/packages/jakyeru/laravel-shell"><img src="https://img.shields.io/packagist/dt/jakyeru/laravel-shell?style=flat-square&color=a3d67b" alt="downloads"></a>
    <img src="https://img.shields.io/badge/laravel-13-ef6f6c?style=flat-square" alt="Laravel 13">
    <img src="https://img.shields.io/packagist/php-v/jakyeru/laravel-shell?style=flat-square&color=c98ff2" alt="PHP">
    <img src="https://img.shields.io/badge/license-MPL--2.0-e8c77d?style=flat-square" alt="MPL-2.0">
</p>

<p align="center">
    <a href="#installation">Installation</a> ·
    <a href="#features">Features</a> ·
    <a href="#terminal-modes">Terminal Modes</a> ·
    <a href="#using-the-terminal">Shortcuts</a> ·
    <a href="#screenshots">Screenshots</a>
</p>

<p align="center">
    <picture>
        <source srcset=".github/demo.webp" type="image/webp">
        <img src=".github/screenshot-terminal.png" alt="Laravel-Shell running artisan about, answering the make:model prompts and completing migrate:status with Tab" width="100%">
    </picture>
</p>

## Installation
You can install the package via composer:

```bash
composer require jakyeru/laravel-shell
```
After installing you can navigate to `/laravel-shell` to access the terminal.

> [!IMPORTANT]
> Laravel-Shell runs each command through PHP, not over SSH. What it can do depends on your server: when the server allows it, commands get a real terminal and can read your input; otherwise they run without input, and on restricted hosts their output appears when they finish. See [Terminal Modes](#terminal-modes). It was built to help administrators on shared servers without SSH access, but anyone can use it.

## Features
- **Interactive mode.** When the server supports it, commands run in a real terminal, so `tinker`, artisan prompts, `top` and long-running commands such as `php artisan reverb:start` work.
- **Live output.** Output appears while the command runs, with full colors.
- **Tabs.** Each tab keeps its own directory and runs its own commands.
- **A real prompt.** Move through the line, jump by word, search your history with `Ctrl+R`, and keep your history between visits.
- **Tab completion** for files, directories and `artisan` commands.
- **`cd` that works like a shell.** `cd src && ls` and `cd -` work, and the directory carries over to the next command.
- **Find** in the output, with case, whole word and regular expression options.
- **Copy and paste** with the keyboard or the right-click menu, with a warning before pasting several lines.
- **Zoom**, clickable links and fast GPU rendering.
- **Stop commands** with `Ctrl+C`. Outside interactive mode, commands stop after a timeout and very large output is cut off.

## Screenshots
<p align="center">
    <img src=".github/screenshot-terminal.png" alt="Laravel-Shell running artisan commands in several tabs" width="100%">
</p>
<p align="center">
    <img src=".github/screenshot-interactive.png" alt="An artisan prompt running in interactive mode" width="100%">
</p>
<p align="center">
    <img src=".github/screenshot-completion.png" alt="Tab completion for artisan commands" width="100%">
    <img src=".github/screenshot-find.png" alt="Finding text in the output and the right-click menu" width="100%">
</p>

## Authorization
> [!CAUTION]
> Laravel-Shell executes arbitrary shell commands on your server. Only grant access to users you fully trust.

Access is controlled by the `viewLaravelShell` gate. By default, **the terminal is only available in the `local` environment**.

To allow access in other environments, define the gate in your `AppServiceProvider`:

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define('viewLaravelShell', function (User $user) {
    return in_array($user->email, [
        'admin@example.com',
    ]);
});
```

To add middleware or change the route prefix, publish the configuration:
```bash
php artisan vendor:publish --provider="Jakyeru\LaravelShell\LaravelShellServiceProvider" --tag="config"
```

To disable Laravel-Shell completely, set `LARAVEL_SHELL_ENABLED=false` in your `.env` file.

## Using the Terminal
Output appears live while a command runs. `cd` carries over to the next command, and `Tab` completes file names and `artisan` commands.

| Shortcut | Action |
|:--|:--|
| `Alt+T` / `Alt+W` | New tab / close tab |
| `Alt+1` … `Alt+9`, `Ctrl+Shift+←/→` | Switch tabs |
| `Ctrl+Shift+C` / `Ctrl+Shift+V` | Copy / paste (`Ctrl+C` copies when text is selected) |
| `Ctrl+Shift+F` | Find |
| `Ctrl+=` / `Ctrl+-` / `Ctrl+0` | Zoom in / out / reset |
| `Ctrl+R` | Search command history |
| `Ctrl+L` | Clear the screen |
| `Ctrl+C` | Stop the running command |
| `Shift+PageUp/PageDown` | Scroll |

The usual line editing keys work too, such as `Ctrl+A`, `Ctrl+E`, `Ctrl+U`, `Ctrl+K`, `Ctrl+W` and `Alt+←/→`. On macOS, use `⌘` for copy, paste, find and zoom.

Colors, font, cursor and more can be changed in the published configuration.

## Terminal Modes
When the page opens, Laravel-Shell checks what the server supports and picks one of three modes. The mode is shown in the top right corner; hover it to see why a better mode is not available. Outside interactive mode, the reason is also printed when the terminal starts. To hide it, set `showInteractiveWarning` to `false` in `config/laravel-shell.php`.

| Mode | What works | What the server needs |
|:--|:--|:--|
| **Interactive** | Commands run in a real terminal and can read your input: `tinker`, prompts, `top`, `vim`, `queue:work`, `reverb:start` | Everything in Live, plus util-linux `script` or Python 3, a PHP time limit that can be lifted, and two requests at a time |
| **Live** | Output is shown while commands run. Commands cannot read input, so long-running commands are blocked | `proc_open`, and a server that sends output right away instead of buffering it |
| **Basic** | Output is shown only once a command finishes. Commands cannot read input, so long-running commands are blocked | `proc_open` or `exec` |

In interactive mode, `Ctrl+C` interrupts the command like in a normal terminal. If it keeps running, press `Ctrl+C` again to stop it for good. Commands also stop when you close their tab or the page.

Interactive commands have no time limit by default. Your web server may still end long requests, for example through Nginx's `fastcgi_read_timeout` or PHP-FPM's `request_terminate_timeout`. Each running command also keeps one PHP worker busy.

You can turn interactive mode off or give it a time limit in your `.env` file:

```dotenv
LARAVEL_SHELL_INTERACTIVE=false
LARAVEL_SHELL_INTERACTIVE_TIMEOUT=3600
```

When using `php artisan serve`, set `PHP_CLI_SERVER_WORKERS=4` so the server can handle more than one request at a time.

## Shared Hosting
Laravel-Shell needs either the `proc_open` or the `exec` PHP function. If your host only allows `exec`, commands still run, but they cannot be stopped with `Ctrl+C`.

Outside interactive mode, commands are stopped after 60 seconds by default. You can change this with `LARAVEL_SHELL_TIMEOUT` in your `.env` file.

## Version Compatibility
> [!NOTE]
> Laravel-Shell follows [Laravel's Support Policy](https://laravel.com/docs/master/releases).

| Laravel Version | Laravel-Shell Version | PHP Version | Active Support | Security Fixes |
|:---------------:|:---------------------:|:-----------:|:--------------:|:--------------:|
|       13        |        ^4.0.0         |  8.3 - 8.5  |       ✅        |       ✅      |
|       12        |        ^3.0.0         |  8.2 - 8.5  |       ❌        |       ❌      |
|       11        |        ^2.0.0         |  8.2 - 8.4  |       ❌        |       ❌      |
|       10        |        ^1.2.0         |  8.1 - 8.2  |       ❌        |       ❌      |
|        9        |     1.0.0 - 1.1.1     |     8.0     |       ❌        |       ❌      |

## Contributing
Thank you for considering contributing to Laravel-Shell! You can read the contribution guide [here](https://github.com/ValentinNeaga/Laravel-Shell/blob/main/.github/CONTRIBUTING.md).

## Code of Conduct
In order to ensure that the community is welcoming to everyone, please review and abide by the [Code of Conduct](https://github.com/ValentinNeaga/Laravel-Shell/blob/main/.github/CODE_OF_CONDUCT.md).

## Security Vulnerabilities
If you need to report a security vulnerability please read our [Security Policy](https://github.com/ValentinNeaga/Laravel-Shell/blob/main/.github/SECURITY.md).

## License
Laravel-Shell is open-sourced software licensed under the [Mozilla Public License 2.0](https://github.com/ValentinNeaga/Laravel-Shell/blob/main/LICENSE) (MPL-2.0).

You can use Laravel-Shell in any project, open source or proprietary, without releasing your own code. If you modify Laravel-Shell's own files and distribute them, you must make those modified files available under the MPL-2.0.

Versions up to and including v4.0.0 were released under the MIT license and remain available under those terms.

If you encounter any other error(s), please open an issue on [GitHub](https://github.com/ValentinNeaga/Laravel-Shell/issues/new/choose).
