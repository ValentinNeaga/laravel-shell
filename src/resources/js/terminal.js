(() => {
    'use strict';

    const app = document.querySelector('[data-laravel-shell]');

    if (!app) {
        return;
    }

    const settings = JSON.parse(app.querySelector('[data-laravel-shell-settings]').textContent);
    const messages = settings.messages;
    const isMac = /Mac|iPhone|iPad/.test(navigator.platform);

    const STYLE = {
        reset: '\x1b[0m',
        bold: '\x1b[1m',
        dim: '\x1b[2m',
        red: '\x1b[31m',
        green: '\x1b[32m',
        yellow: '\x1b[33m',
        blue: '\x1b[34m',
    };

    const COLOR_NAMES = [
        'black', 'red', 'green', 'yellow', 'blue', 'magenta', 'cyan', 'white',
        'brightBlack', 'brightRed', 'brightGreen', 'brightYellow', 'brightBlue', 'brightMagenta', 'brightCyan', 'brightWhite',
    ];

    // Saved preferences

    const storage = {
        get(key, fallback) {
            try {
                const value = localStorage.getItem('laravel-shell.' + key);
                return value === null ? fallback : JSON.parse(value);
            } catch {
                return fallback;
            }
        },
        set(key, value) {
            try {
                localStorage.setItem('laravel-shell.' + key, JSON.stringify(value));
            } catch {
                // Storage may be full or disabled.
            }
        },
    };

    const history = {
        items: storage.get('history', []),
        add(command) {
            if (command.includes('\n')) {
                return;
            }
            this.items = [command, ...this.items.filter(item => item !== command)].slice(0, 1000);
            storage.set('history', this.items);
        },
    };

    let fontSize = storage.get('fontSize', settings.font.size);

    // Helpers

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    const stripAnsi = text => text.replace(/\x1b\[[0-9;?]*[A-Za-z]/g, '');

    const basename = path => path.replace(/\/+$/, '').split('/').pop() || '/';

    const unescape = text => text.replace(/\\(.)/g, '$1');

    const commonPrefix = items => items.reduce((prefix, item) => {
        let i = 0;
        while (i < prefix.length && prefix[i] === item[i]) i++;
        return prefix.slice(0, i);
    });

    const isWordChar = char => /[\p{L}\p{N}_]/u.test(char);

    const decode = base64 => Uint8Array.from(atob(base64), char => char.charCodeAt(0));

    const wire = () => window.Livewire.find(app.closest('[wire\\:id]').getAttribute('wire:id'));

    const copyText = async text => {
        try {
            await navigator.clipboard.writeText(text);
        } catch {
            const area = el('textarea');
            area.value = text;
            document.body.append(area);
            area.select();
            document.execCommand('copy');
            area.remove();
        }
    };

    const canReadClipboard = () => !!(navigator.clipboard && navigator.clipboard.readText);

    const theme = (() => {
        const colors = { ...settings.colors };
        colors.selectionBackground ??= '#88888888';
        colors.cursor ??= colors.foreground;
        colors.cursorAccent ??= colors.background;
        colors.scrollbarSliderBackground ??= '#ffffff22';
        colors.scrollbarSliderHoverBackground ??= '#ffffff33';
        colors.scrollbarSliderActiveBackground ??= '#ffffff44';
        colors.overviewRulerBorder ??= '#00000000';
        return colors;
    })();

    app.style.setProperty('--ls-bg', theme.background || '#16181d');
    app.style.setProperty('--ls-fg', theme.foreground || '#d4d7dd');
    app.style.setProperty('--ls-accent', theme.blue || '#6aaef0');
    app.style.setProperty('--ls-green', theme.green || '#a3d67b');
    app.style.setProperty('--ls-yellow', theme.yellow || '#e8c77d');
    app.style.setProperty('--ls-font', settings.font.family);

    // Layout

    const tabBar = el('div', 'ls-tabbar');
    const tabList = el('div', 'ls-tabs');
    const newTabButton = el('button', 'ls-new-tab', '+');
    newTabButton.title = messages.newTab + ' (Alt+T)';
    const modeBadge = el('div', 'ls-mode');
    const panes = el('div', 'ls-panes');
    tabBar.append(tabList, newTabButton, el('div', 'ls-spacer'), modeBadge);

    // What the server supports: basic, live or interactive.
    const mode = { level: 'basic', reasons: [] };
    app.append(tabBar, panes);

    // Dialogs and menus

    const confirmDialog = (title, body, confirmLabel) => new Promise(resolve => {
        const overlay = el('div', 'ls-overlay');
        const dialog = el('div', 'ls-dialog');
        const actions = el('div', 'ls-dialog-actions');
        const cancel = el('button', 'ls-button', messages.cancel);
        const confirm = el('button', 'ls-button ls-button-primary', confirmLabel);

        dialog.append(el('div', 'ls-dialog-title', title), el('div', 'ls-dialog-body', body), actions);
        actions.append(cancel, confirm);
        overlay.append(dialog);
        app.append(overlay);
        confirm.focus();

        const close = result => {
            overlay.remove();
            resolve(result);
        };

        cancel.onclick = () => close(false);
        confirm.onclick = () => close(true);
        overlay.onmousedown = event => event.target === overlay && close(false);
        overlay.onkeydown = event => {
            if (event.key === 'Escape') close(false);
            if (event.key === 'Enter' && document.activeElement !== cancel) close(true);
        };
    });

    let openMenu = null;

    const closeMenu = () => {
        openMenu?.remove();
        openMenu = null;
    };

    const showMenu = (x, y, items) => {
        closeMenu();
        const menu = el('div', 'ls-menu');

        for (const item of items) {
            if (item === '-') {
                menu.append(el('div', 'ls-menu-separator'));
                continue;
            }
            const button = el('button', 'ls-menu-item');
            button.append(el('span', '', item.label), el('span', 'ls-menu-hint', item.hint || ''));
            button.disabled = !!item.disabled;
            button.onclick = () => {
                closeMenu();
                item.action();
            };
            menu.append(button);
        }

        app.append(menu);
        const { width, height } = menu.getBoundingClientRect();
        menu.style.left = Math.min(x, window.innerWidth - width - 4) + 'px';
        menu.style.top = Math.min(y, window.innerHeight - height - 4) + 'px';
        openMenu = menu;
    };

    document.addEventListener('mousedown', event => {
        if (openMenu && !openMenu.contains(event.target)) closeMenu();
    });
    window.addEventListener('blur', closeMenu);

    // Tabs

    const tabs = [];
    let activeTab = null;

    class Tab {
        constructor(directory) {
            this.id = Math.random().toString(36).slice(2, 12);
            this.directory = directory;
            this.previous = null;
            this.buffer = '';
            this.cursor = 0;
            this.row = 0;
            this.atPrompt = false;
            this.running = false;
            this.command = '';
            this.exitCode = 0;
            this.historyIndex = -1;
            this.draft = '';
            this.killed = '';
            this.lastKey = '';
            this.search = null;
            this.cancelled = false;
            this.inTerminal = false;
            this.input = '';
            this.sending = false;
            this.interruptedAt = 0;
            this.size = '';
            this.endsWithNewline = true;

            this.pane = el('div', 'ls-pane');
            this.view = el('div', 'ls-view');
            this.pane.append(this.view);
            panes.append(this.pane);

            this.tab = el('div', 'ls-tab');
            this.tab.setAttribute('role', 'tab');
            this.indexLabel = el('span', 'ls-tab-index');
            this.titleLabel = el('span', 'ls-tab-title');
            this.status = el('span', 'ls-tab-status');
            const close = el('button', 'ls-tab-close', '×');
            close.title = messages.closeTab + ' (Alt+W)';
            close.onclick = event => {
                event.stopPropagation();
                closeTab(this);
            };
            this.tab.append(this.indexLabel, this.titleLabel, this.status, close);
            this.tab.onmousedown = event => {
                if (event.button === 1) {
                    event.preventDefault();
                    closeTab(this);
                }
            };
            this.tab.onclick = () => activate(this);
            tabList.append(this.tab);

            this.createTerminal();
            this.createFindBar();
            this.updateTitle();
        }

        createTerminal() {
            const term = this.term = new window.Terminal({
                allowProposedApi: true,
                convertEol: true,
                cursorBlink: settings.cursor.blink,
                cursorStyle: settings.cursor.style,
                cursorInactiveStyle: 'outline',
                fontFamily: settings.font.family,
                fontSize,
                fontWeight: settings.font.weight,
                fontWeightBold: settings.font.weightBold,
                lineHeight: settings.font.lineHeight,
                scrollback: settings.scrollback,
                theme,
                drawBoldTextInBrightColors: true,
                macOptionIsMeta: true,
                overviewRuler: { width: 8 },
                wordSeparator: ' ()[]{}\'"`,;:',
            });

            this.fitAddon = new window.FitAddon.FitAddon();
            this.searchAddon = new window.SearchAddon.SearchAddon();
            term.loadAddon(this.fitAddon);
            term.loadAddon(this.searchAddon);
            term.loadAddon(new window.Unicode11Addon.Unicode11Addon());
            term.unicode.activeVersion = '11';
            term.loadAddon(new window.WebLinksAddon.WebLinksAddon((event, uri) => {
                window.open(uri, '_blank', 'noopener,noreferrer');
            }));

            term.open(this.view);

            if (settings.webgl) {
                try {
                    const webgl = new window.WebglAddon.WebglAddon();
                    webgl.onContextLoss(() => webgl.dispose());
                    term.loadAddon(webgl);
                } catch {
                    // Falls back to the DOM renderer.
                }
            }

            term.onData(data => this.handleInput(data));
            term.onBell(() => this.bell());
            term.onSelectionChange(() => {
                if (settings.copyOnSelect && term.hasSelection()) {
                    copyText(term.getSelection());
                }
            });
            term.attachCustomKeyEventHandler(event => handleKeyEvent(event, this));
            term.textarea?.addEventListener('focus', () => closeMenu());

            this.view.addEventListener('contextmenu', event => {
                event.preventDefault();
                activate(this);
                showMenu(event.clientX, event.clientY, this.menuItems());
            });
        }

        createFindBar() {
            const bar = this.findBar = el('div', 'ls-find');
            const input = this.findInput = el('input', 'ls-find-input');
            input.placeholder = messages.find;
            input.spellcheck = false;
            const count = el('span', 'ls-find-count');
            const option = (label, title) => {
                const button = el('button', 'ls-find-option', label);
                button.title = title;
                button.onclick = () => {
                    button.classList.toggle('active');
                    this.find(true);
                };
                return button;
            };
            this.findCase = option('Aa', 'Match case');
            this.findWord = option('ab', 'Match whole word');
            this.findRegex = option('.*', 'Use regular expression');
            const previous = el('button', 'ls-find-button', '↑');
            const next = el('button', 'ls-find-button', '↓');
            const close = el('button', 'ls-find-button', '×');

            previous.onclick = () => this.find(false, true);
            next.onclick = () => this.find(false);
            close.onclick = () => this.closeFind();
            input.oninput = () => this.find(true);
            input.onkeydown = event => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    this.find(false, event.shiftKey);
                } else if (event.key === 'Escape') {
                    this.closeFind();
                }
            };

            this.searchAddon.onDidChangeResults(({ resultIndex, resultCount }) => {
                count.textContent = !input.value ? '' : resultCount === 0
                    ? messages.noResults
                    : `${resultIndex + 1} / ${resultCount}`;
            });

            bar.append(input, count, this.findCase, this.findWord, this.findRegex, previous, next, close);
            this.pane.append(bar);
        }

        openFind() {
            const selection = this.term.getSelection();
            if (selection && !selection.includes('\n')) {
                this.findInput.value = selection;
            }
            this.findBar.classList.add('open');
            this.findInput.focus();
            this.findInput.select();
            this.find(true);
        }

        closeFind() {
            this.findBar.classList.remove('open');
            this.searchAddon.clearDecorations();
            this.term.focus();
        }

        find(incremental, backwards = false) {
            const term = this.findInput.value;
            if (!term) {
                this.searchAddon.clearDecorations();
                this.term.clearSelection();
                return;
            }
            const options = {
                caseSensitive: this.findCase.classList.contains('active'),
                wholeWord: this.findWord.classList.contains('active'),
                regex: this.findRegex.classList.contains('active'),
                incremental: incremental && !backwards,
                decorations: {
                    matchBackground: '#5c4a12',
                    matchBorder: '#00000000',
                    matchOverviewRuler: '#a08a3c',
                    activeMatchBackground: '#c99a1a',
                    activeMatchBorder: '#ffd75f',
                    activeMatchColorOverviewRuler: '#ffd75f',
                },
            };
            try {
                backwards ? this.searchAddon.findPrevious(term, options) : this.searchAddon.findNext(term, options);
            } catch {
                // Incomplete regular expression.
            }
        }

        menuItems() {
            const mod = isMac ? '⌘' : 'Ctrl+Shift+';
            return [
                { label: messages.copy, hint: mod + 'C', disabled: !this.term.hasSelection(), action: () => this.copy() },
                { label: messages.paste, hint: mod + 'V', disabled: !canReadClipboard(), action: () => this.pasteFromClipboard() },
                { label: messages.selectAll, action: () => this.term.selectAll() },
                '-',
                { label: messages.find, hint: mod + 'F', action: () => this.openFind() },
                { label: messages.clear, hint: 'Ctrl+L', action: () => this.clear() },
                '-',
                { label: messages.newTab, hint: 'Alt+T', action: () => newTab(this.directory) },
                { label: messages.closeTab, hint: 'Alt+W', action: () => closeTab(this) },
            ];
        }

        copy() {
            if (this.term.hasSelection()) {
                copyText(this.term.getSelection());
                this.term.clearSelection();
            }
            this.term.focus();
        }

        async pasteFromClipboard() {
            try {
                this.term.paste(await navigator.clipboard.readText());
            } catch {
                // Reading the clipboard was not allowed.
            }
            this.term.focus();
        }

        bell() {
            this.pane.classList.remove('ls-shake');
            void this.pane.offsetWidth;
            this.pane.classList.add('ls-shake');
        }

        fit() {
            if (!this.pane.classList.contains('active')) {
                return;
            }
            try {
                this.fitAddon.fit();
            } catch {
                return;
            }
            if (this.atPrompt) {
                this.row = Math.floor(this.cursorOffset() / this.term.cols);
            }
            this.sendSize();
        }

        sendSize() {
            const size = this.term.cols + 'x' + this.term.rows;
            if (!this.inTerminal || size === this.size) return;
            this.size = size;
            clearTimeout(this.sizeTimer);
            this.sizeTimer = setTimeout(() => {
                wire().resizeTerminal(this.id, this.term.cols, this.term.rows).catch(() => {});
            }, 150);
        }

        // Output

        write(data) {
            if (!data.length) return;
            this.term.write(data);
            {
                const last = typeof data === 'string' ? data[data.length - 1] : String.fromCharCode(data[data.length - 1]);
                this.endsWithNewline = last === '\n';
            }
            if (this !== activeTab) {
                this.tab.classList.add('activity');
            }
        }

        writeLine(text, color = '') {
            const start = this.endsWithNewline ? '' : '\r\n';
            this.term.write(start + color + text + (color ? STYLE.reset : '') + '\r\n');
            this.endsWithNewline = true;
        }

        updateTitle() {
            const title = this.running ? this.command : basename(this.directory);
            this.titleLabel.textContent = title;
            this.tab.title = this.running ? this.command : this.directory;
            this.tab.classList.toggle('running', this.running);
            if (this === activeTab) {
                document.title = title + ' · Laravel Shell';
            }
        }

        // Line editor

        promptText() {
            const mark = this.exitCode === 0 ? STYLE.green : STYLE.red;
            return `${STYLE.bold}${STYLE.blue}${this.directory}${STYLE.reset} ${mark}${settings.prompt}${STYLE.reset}`;
        }

        width(text) {
            try {
                return this.term._core.unicodeService.getStringCellWidth(text);
            } catch {
                return [...text].length;
            }
        }

        lineParts() {
            if (this.search) {
                const match = this.search.index >= 0 ? history.items[this.search.index] : '';
                const label = this.search.failed ? 'failed reverse-i-search' : 'reverse-i-search';
                const at = Math.max(0, match.indexOf(this.search.query));
                return { prompt: `(${label})\`${this.search.query}': `, text: match, before: match.slice(0, at) };
            }
            return { prompt: this.promptText(), text: this.buffer, before: this.buffer.slice(0, this.cursor) };
        }

        cursorOffset() {
            const { prompt, before } = this.lineParts();
            return this.width(stripAnsi(prompt)) + this.width(before);
        }

        redraw() {
            const cols = this.term.cols;
            const { prompt, text } = this.lineParts();
            const total = this.width(stripAnsi(prompt)) + this.width(text);
            const target = this.cursorOffset();

            let out = this.row > 0 ? `\x1b[${this.row}A` : '';
            out += '\r' + prompt + text + '\x1b[J';

            // At the exact end of a row the cursor waits to wrap, so force it onto the next line.
            if (total > 0 && total % cols === 0) {
                out += ' \r\x1b[K';
            }

            const endRow = Math.floor(total / cols);
            const targetRow = Math.floor(target / cols);
            const targetCol = target % cols;

            if (endRow > targetRow) out += `\x1b[${endRow - targetRow}A`;
            out += '\r';
            if (targetCol > 0) out += `\x1b[${targetCol}C`;

            this.row = targetRow;
            this.term.write(out);
        }

        showPrompt(marker = true) {
            if (!this.endsWithNewline) {
                this.term.write((marker ? `${STYLE.dim}⏎${STYLE.reset}` : '') + '\r\n');
                this.endsWithNewline = true;
            }
            this.buffer = '';
            this.cursor = 0;
            this.row = 0;
            this.historyIndex = -1;
            this.search = null;
            this.atPrompt = true;
            this.redraw();
        }

        setBuffer(text, cursor = text.length) {
            this.buffer = text;
            this.cursor = Math.max(0, Math.min(cursor, text.length));
            this.redraw();
        }

        insert(text) {
            if (!text) return;
            this.setBuffer(this.buffer.slice(0, this.cursor) + text + this.buffer.slice(this.cursor), this.cursor + text.length);
        }

        wordStart(from) {
            let i = from;
            while (i > 0 && !isWordChar(this.buffer[i - 1])) i--;
            while (i > 0 && isWordChar(this.buffer[i - 1])) i--;
            return i;
        }

        wordEnd(from) {
            let i = from;
            while (i < this.buffer.length && !isWordChar(this.buffer[i])) i++;
            while (i < this.buffer.length && isWordChar(this.buffer[i])) i++;
            return i;
        }

        kill(from, to) {
            if (from === to) return;
            this.killed = this.buffer.slice(from, to);
            this.setBuffer(this.buffer.slice(0, from) + this.buffer.slice(to), from);
        }

        moveHistory(step) {
            const index = this.historyIndex + step;
            if (index < -1 || index >= history.items.length) return;
            if (this.historyIndex === -1) this.draft = this.buffer;
            this.historyIndex = index;
            this.setBuffer(index === -1 ? this.draft : history.items[index]);
        }

        handleInput(data) {
            if (this.running) {
                if (this.inTerminal) return this.sendKeys(data);
                if (data === '\x03') this.cancel();
                return;
            }

            if (!this.atPrompt) return;

            if (data.length > 1 && data[0] !== '\x1b') {
                this.paste(data);
            } else if (this.search) {
                this.handleSearchKey(data);
            } else {
                this.handleKey(data);
            }

            this.lastKey = data;
        }

        handleKey(data) {
            const { buffer, cursor } = this;

            switch (data) {
                case '\r':
                    return this.submit();
                case '\x7f':
                    return cursor > 0 && this.setBuffer(buffer.slice(0, cursor - 1) + buffer.slice(cursor), cursor - 1);
                case '\x1b[3~':
                case '\x04':
                    return cursor < buffer.length && this.setBuffer(buffer.slice(0, cursor) + buffer.slice(cursor + 1), cursor);
                case '\x1b[D':
                case '\x1bOD':
                case '\x02':
                    return cursor > 0 && this.setBuffer(buffer, cursor - 1);
                case '\x1b[C':
                case '\x1bOC':
                case '\x06':
                    return cursor < buffer.length && this.setBuffer(buffer, cursor + 1);
                case '\x1b[H':
                case '\x1bOH':
                case '\x1b[1~':
                case '\x01':
                    return this.setBuffer(buffer, 0);
                case '\x1b[F':
                case '\x1bOF':
                case '\x1b[4~':
                case '\x05':
                    return this.setBuffer(buffer, buffer.length);
                case '\x1b[A':
                case '\x1bOA':
                case '\x10':
                    return this.moveHistory(1);
                case '\x1b[B':
                case '\x1bOB':
                case '\x0e':
                    return this.moveHistory(-1);
                case '\x1b[1;5D':
                case '\x1b[1;3D':
                case '\x1bb':
                    return this.setBuffer(buffer, this.wordStart(cursor));
                case '\x1b[1;5C':
                case '\x1b[1;3C':
                case '\x1bf':
                    return this.setBuffer(buffer, this.wordEnd(cursor));
                case '\x15':
                    return this.kill(0, cursor);
                case '\x0b':
                    return this.kill(cursor, buffer.length);
                case '\x17': {
                    let i = cursor;
                    while (i > 0 && buffer[i - 1] === ' ') i--;
                    while (i > 0 && buffer[i - 1] !== ' ') i--;
                    return this.kill(i, cursor);
                }
                case '\x08':
                case '\x1b\x7f':
                    return this.kill(this.wordStart(cursor), cursor);
                case '\x1bd':
                case '\x1b[3;5~':
                    return this.kill(cursor, this.wordEnd(cursor));
                case '\x19':
                    return this.insert(this.killed);
                case '\x0c':
                    return this.clear();
                case '\x03':
                    this.cursor = buffer.length;
                    this.redraw();
                    this.term.write('^C\r\n');
                    return this.showPrompt();
                case '\x12':
                    this.search = { query: '', index: -1, failed: false, buffer, cursor };
                    return this.redraw();
                case '\t':
                    return this.complete();
            }

            if (data.length === 1 && data >= ' ') {
                this.insert(data);
            }
        }

        handleSearchKey(data) {
            const search = this.search;
            const find = from => {
                for (let i = Math.max(0, from); i < history.items.length; i++) {
                    if (history.items[i].includes(search.query)) return i;
                }
                return -1;
            };
            const lookup = from => {
                const index = search.query ? find(from) : -1;
                search.failed = !!search.query && index === -1;
                if (index !== -1 || !search.query) search.index = index;
                this.redraw();
            };
            const accept = () => {
                const match = search.index >= 0 ? history.items[search.index] : search.buffer;
                this.search = null;
                this.setBuffer(match);
            };

            switch (data) {
                case '\x12':
                    return lookup(search.index + 1);
                case '\x7f':
                    search.query = search.query.slice(0, -1);
                    return lookup(0);
                case '\x07':
                case '\x03':
                    this.search = null;
                    return this.setBuffer(search.buffer, search.cursor);
                case '\x1b':
                    return accept();
                case '\r':
                    accept();
                    return this.submit();
            }

            if (data.length === 1 && data >= ' ') {
                search.query += data;
                return lookup(search.index);
            }

            accept();
            this.handleKey(data);
        }

        async paste(text) {
            text = text.replace(/\r\n?/g, '\n').replace(/\s+$/, '');
            const lines = text.split('\n');

            if (lines.length === 1) {
                return this.insert(text.replace(/[\x00-\x1f\x7f]/g, ''));
            }

            this.atPrompt = false;
            const confirmed = await confirmDialog(
                messages.pasteTitle,
                messages.pasteBody.replace(':count', lines.length),
                messages.paste,
            );
            this.atPrompt = true;
            this.term.focus();

            if (!confirmed) return;

            const script = this.buffer.slice(0, this.cursor) + text + this.buffer.slice(this.cursor);
            const [first, ...rest] = script.split('\n');
            this.setBuffer(first);
            this.term.write(rest.map(line => `\r\n${STYLE.dim}>${STYLE.reset} ${line}`).join('') + '\r\n');
            this.atPrompt = false;
            this.execute(script);
        }

        clear() {
            // Wait for pending writes, so they are not printed after the clear.
            this.term.write('', () => {
                this.term.clear();
                if (this.atPrompt) {
                    this.row = 0;
                    this.redraw();
                }
            });
        }

        async complete() {
            const before = this.buffer.slice(0, this.cursor);
            const word = before.match(/(?:\\.|[^\s\\])*$/)[0];
            const artisan = /^\s*(?:php\s+)?artisan\s+[\w:-]*$/.test(before);

            let candidates = [];
            try {
                candidates = await wire().complete(this.directory, before);
            } catch {
                return;
            }

            if (!this.atPrompt || this.buffer.slice(0, this.cursor) !== before) return;

            if (!Array.isArray(candidates) || candidates.length === 0) {
                return this.bell();
            }

            const prefix = commonPrefix(candidates);
            const replace = replacement => this.setBuffer(
                before.slice(0, before.length - word.length) + replacement + this.buffer.slice(this.cursor),
                this.cursor - word.length + replacement.length,
            );

            if (candidates.length === 1) {
                return replace(prefix + (prefix.endsWith('/') ? '' : ' '));
            }

            if (prefix.length > word.length) {
                return replace(prefix);
            }

            this.listCompletions(candidates.map(item => artisan ? item : unescape(item.replace(/^.*\/(?=.)/, ''))));
        }

        listCompletions(names) {
            const cols = this.term.cols;
            const cursor = this.cursor;
            const shown = names.slice(0, 200);
            const columnWidth = Math.max(...shown.map(name => this.width(name))) + 2;
            const perRow = Math.max(1, Math.floor(cols / columnWidth));
            const rows = Math.ceil(shown.length / perRow);

            this.cursor = this.buffer.length;
            this.redraw();

            let out = '\r\n';
            for (let row = 0; row < rows; row++) {
                for (let col = 0; col < perRow; col++) {
                    const name = shown[col * rows + row];
                    if (name === undefined) continue;
                    const padding = ' '.repeat(columnWidth - this.width(name));
                    out += (name.endsWith('/') ? STYLE.bold + STYLE.blue + name + STYLE.reset : name) + padding;
                }
                out += '\r\n';
            }
            if (names.length > shown.length) {
                out += STYLE.dim + messages.more.replace(':count', names.length - shown.length) + STYLE.reset + '\r\n';
            }

            this.term.write(out);
            this.row = 0;
            this.cursor = cursor;
            this.redraw();
        }

        // Commands

        submit() {
            const command = this.buffer;
            this.cursor = command.length;
            this.redraw();
            this.term.write('\r\n');
            this.atPrompt = false;

            const trimmed = command.trim();

            if (!trimmed) {
                return this.showPrompt();
            }

            if (!command.startsWith(' ')) {
                history.add(trimmed);
            }

            if (trimmed === 'clear' || trimmed === 'cls') {
                return this.term.write('', () => {
                    this.term.clear();
                    this.showPrompt();
                });
            }

            if (trimmed === 'exit') {
                return closeTab(this);
            }

            this.execute(trimmed === 'cd -' && this.previous ? `cd '${this.previous.replace(/'/g, "'\\''")}'` : trimmed);
        }

        async execute(command) {
            this.running = true;
            this.command = command.split('\n')[0];
            this.cancelled = false;
            this.interruptedAt = 0;
            this.endsWithNewline = true;
            this.inTerminal = mode.level === 'interactive';
            this.size = this.term.cols + 'x' + this.term.rows;
            // A terminal sends its own line endings, and full-screen programs rely on them.
            this.term.options.convertEol = !this.inTerminal;
            this.updateTitle();

            let result;
            try {
                result = await wire().runCommand(this.id, command, {
                    directory: this.directory,
                    previous: this.previous,
                    cols: this.term.cols,
                    rows: this.term.rows,
                    mode: mode.level,
                });
            } catch {
                result = null;
            }

            const inTerminal = this.inTerminal;

            if (inTerminal) {
                this.inTerminal = false;
                this.input = '';
                this.resetModes();
            }

            if (!result || typeof result !== 'object') {
                result = { directory: this.directory, exitCode: 1, notices: [], error: messages.requestFailed };
            }

            if (result.error) {
                this.writeLine(result.error, STYLE.red);
            }

            for (const notice of result.notices || []) {
                this.writeLine(notice, STYLE.yellow);
            }

            if (result.directory && result.directory !== this.directory) {
                this.previous = this.directory;
                this.directory = result.directory;
            }

            this.exitCode = result.exitCode ?? (this.cancelled ? 130 : 1);
            this.running = false;
            this.updateTitle();
            // Full-screen programs often leave the cursor mid-line, so skip the marker for them.
            this.showPrompt(!inTerminal);

            if (this !== activeTab) {
                this.tab.classList.add('activity');
            }
        }

        sendKeys(data) {
            if (data === '\x03') {
                const now = Date.now();
                // A second Ctrl+C after the first had time to work stops the command for good.
                if (this.interruptedAt && now - this.interruptedAt > 1500) {
                    return this.cancel();
                }
                if (!this.interruptedAt) {
                    this.interruptedAt = now;
                    setTimeout(() => {
                        if (this.running && this.interruptedAt === now && this.term.buffer.active.type !== 'alternate') {
                            this.writeLine(messages.forceStop, STYLE.dim);
                        }
                    }, 2000);
                }
            }

            this.input += data;
            this.flushKeys();
        }

        async flushKeys() {
            if (this.sending) return;
            this.sending = true;
            // One request at a time, so keys arrive in the order they were typed.
            while (this.input && this.inTerminal) {
                const chunk = this.input;
                this.input = '';
                try {
                    await wire().sendInput(this.id, chunk);
                } catch {
                    break;
                }
            }
            this.sending = false;
        }

        resetModes() {
            this.term.options.convertEol = true;
            let reset = '\x1b[0m\x1b[?25h\x1b[?1l\x1b[?2004l\x1b[?1000l\x1b[?1002l\x1b[?1003l\x1b[?1006l';
            if (this.term.buffer.active.type === 'alternate') {
                reset = '\x1b[?1049l' + reset;
            }
            this.term.write(reset);
        }

        cancel() {
            if (this.cancelled) return;
            this.term.write('^C\r\n');
            this.endsWithNewline = true;

            if (!settings.canCancel) {
                return this.writeLine(messages.cannotCancel, STYLE.yellow);
            }

            this.cancelled = true;
            wire().cancelCommand(this.id);
        }

        dispose() {
            this.term.dispose();
            this.pane.remove();
            this.tab.remove();
        }
    }

    const renumber = () => tabs.forEach((tab, index) => {
        tab.indexLabel.textContent = index + 1;
    });

    const activate = tab => {
        if (!tab) return;
        activeTab = tab;
        for (const other of tabs) {
            const active = other === tab;
            other.pane.classList.toggle('active', active);
            other.tab.classList.toggle('active', active);
            other.tab.setAttribute('aria-selected', active);
        }
        tab.tab.classList.remove('activity');
        tab.tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        tab.fit();
        tab.updateTitle();
        tab.term.focus();
    };

    const newTab = (directory, prompt = true) => {
        const tab = new Tab(directory || settings.directory);
        tabs.push(tab);
        renumber();
        activate(tab);

        if (prompt) {
            tab.showPrompt();
        }

        return tab;
    };

    const closeTab = tab => {
        const index = tabs.indexOf(tab);
        if (index === -1) return;
        if (tab.running) tab.cancel();
        tabs.splice(index, 1);
        tab.dispose();

        if (tabs.length === 0) {
            newTab(tab.directory);
            return;
        }

        renumber();
        if (tab === activeTab) {
            activate(tabs[Math.min(index, tabs.length - 1)]);
        }
    };

    const cycleTab = step => {
        const index = tabs.indexOf(activeTab);
        activate(tabs[(index + step + tabs.length) % tabs.length]);
    };

    const zoom = size => {
        fontSize = Math.max(8, Math.min(40, size));
        storage.set('fontSize', fontSize);
        for (const tab of tabs) {
            tab.term.options.fontSize = fontSize;
        }
        activeTab?.fit();
    };

    newTabButton.onclick = () => newTab(activeTab?.directory);
    tabBar.ondblclick = event => {
        if (event.target === tabBar || event.target === tabList) newTab(activeTab?.directory);
    };

    // Keyboard shortcuts

    const shortcut = (event, tab) => {
        const mod = isMac ? event.metaKey : event.ctrlKey && event.shiftKey;
        const zoomMod = isMac ? event.metaKey : event.ctrlKey;
        const key = event.key.toLowerCase();

        if (event.altKey && !event.ctrlKey && !event.metaKey) {
            if (event.code === 'KeyT') return newTab(activeTab?.directory), true;
            if (event.code === 'KeyW') return closeTab(activeTab), true;
            const digit = /^Digit([1-9])$/.exec(event.code);
            if (digit) return activate(tabs[Number(digit[1]) - 1]), true;
        }

        if (event.ctrlKey && event.shiftKey && (event.key === 'ArrowLeft' || event.key === 'ArrowRight')) {
            return cycleTab(event.key === 'ArrowLeft' ? -1 : 1), true;
        }

        if (!tab) return false;

        if (mod && key === 'f') return tab.openFind(), true;
        if (mod && key === 'c') return tab.copy(), true;
        if (!isMac && event.ctrlKey && !event.shiftKey && key === 'c' && tab.term.hasSelection()) return tab.copy(), true;
        if (isMac && event.metaKey && key === 'k') return tab.clear(), true;

        if (zoomMod && !event.altKey) {
            if (event.key === '=' || event.key === '+') return zoom(fontSize + 1), true;
            if (event.key === '-' || event.key === '_') return zoom(fontSize - 1), true;
            if (event.key === '0') return zoom(settings.font.size), true;
        }

        if (event.shiftKey && !event.ctrlKey && !event.altKey) {
            if (event.key === 'PageUp') return tab.term.scrollPages(-1), true;
            if (event.key === 'PageDown') return tab.term.scrollPages(1), true;
            if (event.key === 'Home') return tab.term.scrollToTop(), true;
            if (event.key === 'End') return tab.term.scrollToBottom(), true;
        }

        if (event.ctrlKey && event.shiftKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
            return tab.term.scrollLines(event.key === 'ArrowUp' ? -1 : 1), true;
        }

        return false;
    };

    const handleKeyEvent = (event, tab) => {
        if (event.type !== 'keydown') {
            return true;
        }

        // Let the browser paste, so the text reaches the terminal through the paste event.
        const key = event.key.toLowerCase();
        if (key === 'v' && (isMac ? event.metaKey : event.ctrlKey)) {
            return false;
        }

        if (shortcut(event, tab)) {
            event.preventDefault();
            event.stopPropagation();
            return false;
        }

        return true;
    };

    document.addEventListener('keydown', event => {
        if (event.target === activeTab?.term.textarea) return;
        if (event.key === 'Escape') return closeMenu();
        if (event.target instanceof HTMLInputElement && !event.altKey) return;
        if (shortcut(event, null)) {
            event.preventDefault();
        }
    });

    // Output streamed from the server

    const streamPrefix = 'laravel-shell.';
    const probeTimes = [];

    const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

    const detectMode = async () => {
        let probeDone = false;
        let concurrent = false;
        let capabilities = null;

        try {
            const probe = wire().probe().then(result => {
                probeDone = true;
                return result;
            });
            await sleep(150);
            const ping = wire().ping().then(() => {
                concurrent = !probeDone;
            });
            capabilities = await probe;
            await ping;
        } catch {
            capabilities = null;
        }

        const streaming = probeTimes.length >= 2 && probeTimes[probeTimes.length - 1] - probeTimes[0] >= 300;
        const reasons = [];

        if (!capabilities) {
            reasons.push(messages.requestFailed);
        } else if (!capabilities.processes) {
            reasons.push(messages.reasonProcesses);
        } else if (!streaming) {
            reasons.push(messages.reasonBuffered);
        } else if (!capabilities.enabled) {
            reasons.push(messages.reasonDisabled);
        } else {
            if (!capabilities.terminal) reasons.push(messages.reasonTerminal);
            if (!capabilities.unlimited) reasons.push(messages.reasonTimeLimit);
            if (!concurrent) reasons.push(messages.reasonConcurrent);
        }

        mode.level = !capabilities?.processes || !streaming
            ? 'basic'
            : reasons.length ? 'live' : 'interactive';
        mode.reasons = reasons;

        const text = messages['mode' + mode.level[0].toUpperCase() + mode.level.slice(1)];
        modeBadge.textContent = messages.modes[mode.level];
        modeBadge.className = 'ls-mode ls-mode-' + mode.level;
        modeBadge.title = [text, ...reasons].join('\n');
    };

    const modeLine = () => {
        const color = { interactive: STYLE.green, live: STYLE.blue, basic: STYLE.yellow }[mode.level];
        const text = messages['mode' + mode.level[0].toUpperCase() + mode.level.slice(1)];
        let line = `${color}${STYLE.bold}●${STYLE.reset} ${STYLE.bold}${messages.modes[mode.level]}${STYLE.reset} ${text}\r\n`;
        for (const reason of mode.reasons) {
            line += `${STYLE.dim}  ${reason}${STYLE.reset}\r\n`;
        }
        return line;
    };

    const start = async () => {
        window.Livewire.hook('stream', payload => {
            if (payload?.name === 'laravel-shell-probe') {
                probeTimes.push(performance.now());
                return;
            }
            if (typeof payload?.name !== 'string' || !payload.name.startsWith(streamPrefix)) return;
            const tab = tabs.find(item => item.id === payload.name.slice(streamPrefix.length));
            tab?.write(decode(payload.content));
        });

        let resizeFrame = null;
        new ResizeObserver(() => {
            if (resizeFrame) return;
            resizeFrame = requestAnimationFrame(() => {
                resizeFrame = null;
                activeTab?.fit();
            });
        }).observe(panes);

        window.addEventListener('focus', () => activeTab?.term.focus());

        window.addEventListener('beforeunload', event => {
            if (tabs.some(tab => tab.running)) event.preventDefault();
        });

        const tab = newTab(settings.directory, false);

        for (const line of settings.startup) {
            tab.term.write(line.replace(/\r?\n/g, '\r\n') + '\r\n');
        }

        if (settings.showMode) {
            tab.term.write(`${STYLE.dim}${messages.modeChecking}${STYLE.reset}`);
        }

        await detectMode();

        if (settings.showMode) {
            tab.term.write('\r\x1b[2K' + modeLine() + '\r\n');
        }

        tab.showPrompt();
    };

    const ready = document.fonts ? document.fonts.ready : Promise.resolve();

    document.addEventListener('livewire:initialized', () => ready.then(start), { once: true });
})();
