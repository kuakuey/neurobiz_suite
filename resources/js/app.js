import './bootstrap';

/**
 * Notificaciones de escritorio (permiso del navegador + preferencia local).
 */
window.neurobizDesktopNotifier = (options = {}) => ({
    appName: options.appName || 'NeuroBiz Suite',
    icon: options.icon || '/brand/mark.svg',
    prefKey: 'neurobiz:desktop-notifications',
    seenKey: 'neurobiz:desktop-seen',

    isEnabled() {
        return typeof Notification !== 'undefined'
            && Notification.permission === 'granted'
            && localStorage.getItem(this.prefKey) === '1';
    },

    enablePreference() {
        localStorage.setItem(this.prefKey, '1');
    },

    disablePreference() {
        localStorage.setItem(this.prefKey, '0');
    },

    preferenceOn() {
        return localStorage.getItem(this.prefKey) === '1';
    },

    readSeen() {
        try {
            return JSON.parse(localStorage.getItem(this.seenKey) || '{}');
        } catch {
            return {};
        }
    },

    writeSeen(seen) {
        const cutoff = Date.now() - (3 * 24 * 60 * 60 * 1000);
        const pruned = {};
        Object.entries(seen || {}).forEach(([key, ts]) => {
            if (Number(ts) >= cutoff) {
                pruned[key] = ts;
            }
        });
        localStorage.setItem(this.seenKey, JSON.stringify(pruned));
    },

    show(alert) {
        if (! this.isEnabled() || ! alert?.key) {
            return;
        }

        const note = new Notification(alert.title || this.appName, {
            body: alert.body || '',
            icon: this.icon,
            tag: alert.key,
        });

        note.onclick = () => {
            window.focus();
            if (alert.url) {
                window.Livewire?.navigate
                    ? window.Livewire.navigate(alert.url)
                    : (window.location.href = alert.url);
            }
            note.close();
        };
    },

    handleAlerts(alerts) {
        if (! this.isEnabled() || ! Array.isArray(alerts) || alerts.length === 0) {
            return;
        }

        const seen = this.readSeen();
        let changed = false;

        alerts.forEach((alert) => {
            if (! alert?.key || seen[alert.key]) {
                return;
            }
            seen[alert.key] = Date.now();
            changed = true;
            this.show(alert);
        });

        if (changed) {
            this.writeSeen(seen);
        }
    },
});

/**
 * Capa AJAX global.
 *
 * - La navegación va por `wire:navigate` (sin recargar la página).
 * - Formularios y acciones se envían con Livewire (peticiones AJAX).
 * - Aquí: indicador global de actividad y aviso si se pierde la conexión.
 */
document.addEventListener('livewire:init', () => {
    let inFlight = 0;
    const root = document.documentElement;

    Livewire.hook('request', ({ respond, fail }) => {
        let done = false;
        const finish = () => {
            if (done) return;
            done = true;
            inFlight = Math.max(0, inFlight - 1);
            root.classList.toggle('is-busy', inFlight > 0);
        };

        inFlight++;
        root.classList.add('is-busy');

        respond(finish);

        fail(({ content }) => {
            finish();

            // Sin contenido = la petición ni siquiera llegó al servidor.
            if (content === null) {
                window.dispatchEvent(new CustomEvent('toast', {
                    detail: { message: 'Sin conexión con el servidor. Inténtalo de nuevo.', type: 'error' },
                }));
            }
        });
    });
});

/**
 * Kanban del pipeline: la tarjeta sigue el cursor y cambia de columna al soltar.
 */
window.neurobizPipelineBoard = () => ({
    dealId: null,
    fromStage: null,
    overStage: null,
    pending: null,
    ghost: null,
    origin: null,
    offsetX: 0,
    offsetY: 0,
    suppressClick: false,

    onDown(event, dealId, stageId) {
        if (event.pointerType === 'mouse' && event.button !== 0) {
            return;
        }
        if (event.target.closest('a, button, select, input, textarea')) {
            return;
        }

        this.pending = {
            dealId,
            stageId,
            x: event.clientX,
            y: event.clientY,
            card: event.currentTarget,
        };
    },

    onMove(event) {
        if (this.dealId) {
            event.preventDefault();
            this.follow(event);
            return;
        }

        if (! this.pending) {
            return;
        }

        if (Math.hypot(event.clientX - this.pending.x, event.clientY - this.pending.y) < 8) {
            return;
        }

        event.preventDefault();
        this.begin(event);
    },

    onUp() {
        if (this.dealId) {
            this.drop();
            return;
        }

        this.pending = null;
    },

    blockClick(event) {
        if (! this.suppressClick) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        this.suppressClick = false;
    },

    begin(event) {
        const { dealId, stageId, card } = this.pending;
        this.pending = null;
        this.dealId = dealId;
        this.fromStage = stageId;
        this.overStage = stageId;
        this.origin = {
            parent: card.parentElement,
            next: card.nextElementSibling,
        };

        const rect = card.getBoundingClientRect();
        this.offsetX = event.clientX - rect.left;
        this.offsetY = event.clientY - rect.top;

        card.dataset.dragging = '1';
        card.classList.add('opacity-40');
        document.documentElement.classList.add('cursor-grabbing');

        this.ghost = card.cloneNode(true);
        this.ghost.removeAttribute('wire:key');
        this.ghost.querySelectorAll('[href], [wire\\:click], [x-on\\:change]').forEach((el) => {
            el.removeAttribute('href');
        });
        Object.assign(this.ghost.style, {
            position: 'fixed',
            left: `${rect.left}px`,
            top: `${rect.top}px`,
            width: `${rect.width}px`,
            zIndex: '80',
            margin: '0',
            pointerEvents: 'none',
            boxShadow: '0 18px 40px rgba(15, 23, 42, 0.18)',
            transform: 'rotate(2deg)',
        });
        this.ghost.classList.remove('opacity-40');
        document.body.appendChild(this.ghost);
        this.follow(event);
    },

    follow(event) {
        if (this.ghost) {
            this.ghost.style.left = `${event.clientX - this.offsetX}px`;
            this.ghost.style.top = `${event.clientY - this.offsetY}px`;
        }

        const board = this.$refs.board;
        if (board) {
            const box = board.getBoundingClientRect();
            const edge = 56;
            if (event.clientX < box.left + edge) {
                board.scrollLeft -= 18;
            } else if (event.clientX > box.right - edge) {
                board.scrollLeft += 18;
            }
        }

        const hit = [...this.$el.querySelectorAll('[data-stage]')].find((column) => {
            const box = column.getBoundingClientRect();

            return event.clientX >= box.left
                && event.clientX <= box.right
                && event.clientY >= box.top
                && event.clientY <= box.bottom;
        });

        const stageId = hit ? Number(hit.dataset.stage) : null;
        if (stageId === this.overStage) {
            return;
        }

        this.overStage = stageId;
        const card = this.$el.querySelector(`[data-deal="${this.dealId}"]`);
        const list = hit?.querySelector('[data-stage-list]');
        if (card && list && card.parentElement !== list) {
            list.append(card);
            this.syncEmpty();
        }
    },

    syncEmpty() {
        this.$el.querySelectorAll('[data-stage-list]').forEach((list) => {
            list.querySelector('[data-empty]')?.classList.toggle('hidden', Boolean(list.querySelector('[data-deal]')));
        });
    },

    drop() {
        const dealId = this.dealId;
        const to = this.overStage;
        const from = this.fromStage;
        this.suppressClick = true;
        this.cleanup();

        if (dealId && to && to !== from) {
            this.$wire.move(dealId, to);
        }
    },

    cleanup() {
        this.ghost?.remove();
        this.ghost = null;
        this.pending = null;
        this.dealId = null;
        this.fromStage = null;
        this.overStage = null;
        this.origin = null;
        document.documentElement.classList.remove('cursor-grabbing');
        this.$el.querySelectorAll('[data-dragging]').forEach((card) => {
            card.classList.remove('opacity-40');
            delete card.dataset.dragging;
        });
    },
});
