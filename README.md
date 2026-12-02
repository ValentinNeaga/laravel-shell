<p align="center">
    <a href="https://github.com/JakyeRU/Laravel-Shell" target="_blank">
        <img src="https://raw.githubusercontent.com/JakyeRU/Laravel-Shell/main/.github/Laravel-Shell-transparent.png" height=200>
    </a>
</p>

<p align="center">
    <img src="https://img.shields.io/github/v/release/jakyeru/laravel-shell?logo=github&color=blue&style=for-the-badge" alt="release">
    <img src="https://img.shields.io/packagist/dt/jakyeru/laravel-shell?logo=packagist&style=for-the-badge" alt="downloads">
</p>

# About Laravel Shell
> [!IMPORTANT]
> Laravel-Shell is not a full-fledged terminal interface and its functionality is limited to running shell commands via the PHP exec function. As a result, it may not be suitable for running interactive shell processes. However, this package was designed specifically to aid administrators on shared servers that do not have SSH access, but it can be utilized by anyone. Keep this in mind when deciding if this package meets your needs.

Laravel-Shell is a package for Laravel applications that adds a terminal interface to your web application. This allows you to run shell commands directly from your browser. With "Laravel-Shell", you can access the terminal from anywhere, at any time, and execute commands on the fly.

The package integrates seamlessly into Laravel, and the terminal interface is intuitive and user-friendly. You can run a wide range of commands, including those related to database management, file management, and more.

# Installation
You can install the package via composer:

```bash
composer require jakyeru/laravel-shell
```
After installing you can navigate to `/laravel-shell` to access the terminal.

# Authorization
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

# Using the Terminal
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

# Shared Hosting
Laravel-Shell needs either the `proc_open` or the `exec` PHP function. If your host only allows `exec`, commands still run, but they cannot be stopped with `Ctrl+C`.

Commands are stopped after 60 seconds by default. You can change this with `LARAVEL_SHELL_TIMEOUT` in your `.env` file.

# Version Compatibility
> [!NOTE]
> Laravel-Shell follows [Laravel's Support Policy](https://laravel.com/docs/master/releases).

| Laravel Version | Laravel-Shell Version | PHP Version | Active Support | Security Fixes |
|:---------------:|:---------------------:|:-----------:|:--------------:|:--------------:|
|       13        |        ^4.0.0         |  8.3 - 8.5  |       ✅        |       ✅      |
|       12        |        ^3.0.0         |  8.2 - 8.5  |       ❌        |       ❌      |
|       11        |        ^2.0.0         |  8.2 - 8.4  |       ❌        |       ❌      |
|       10        |        ^1.2.0         |  8.1 - 8.2  |       ❌        |       ❌      |
|        9        |     1.0.0 - 1.1.1     |     8.0     |       ❌        |       ❌      |

# Screenshots
<p align="center">
    <img src="https://raw.githubusercontent.com/JakyeRU/Laravel-Shell/main/.github/Screenshot_2023-02-05_192731.png" height=200><br>
    <img src="https://raw.githubusercontent.com/JakyeRU/Laravel-Shell/main/.github/Screenshot_2023-02-05_193258.png" height=200>
</p>


# Contributing
Thank you for considering contributing to Laravel-Shell! You can read the contribution guide [here](https://github.com/JakyeRU/Laravel-Shell/blob/main/.github/CONTRIBUTING.md).

# Code of Conduct
In order to ensure that the community is welcoming to everyone, please review and abide by the [Code of Conduct](https://github.com/JakyeRU/Laravel-Shell/blob/main/.github/CODE_OF_CONDUCT.md).

# Security Vulnerabilities
If you need to report a security vulnerability please read our [Security Policy](https://github.com/JakyeRU/Laravel-Shell/blob/main/.github/SECURITY.md).

# License
Laravel-Shell is open-sourced software licensed under the [Mozilla Public License 2.0](https://github.com/JakyeRU/Laravel-Shell/blob/main/LICENSE) (MPL-2.0).

You can use Laravel-Shell in any project, open source or proprietary, without releasing your own code. If you modify Laravel-Shell's own files and distribute them, you must make those modified files available under the MPL-2.0.

Versions up to and including v4.0.0 were released under the MIT license and remain available under those terms.

If you encounter any other error(s), please open an issue on [GitHub](https://github.com/JakyeRU/Laravel-Shell/issues/new/choose).
