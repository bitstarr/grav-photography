/**
 * photo-picker — admin2 field for choosing photos from the `photos` flex directory.
 *
 * Blueprint usage:
 *   photos:                     # ordered list of photo keys
 *     type: photo-picker
 *     multiple: true
 *   cover:                      # single photo key
 *     type: photo-picker
 *
 * multiple: true  → "In album" strip (drag & drop / arrow buttons to reorder, × to remove)
 *                   plus a searchable library; clicking a library photo adds or removes it.
 * multiple: false → searchable library; clicking a photo selects it, clicking again clears it.
 *
 * Photos come from GET /photography/photos (photography plugin).
 */

const TAG = window.__GRAV_FIELD_TAG;

class PhotoPickerField extends HTMLElement {
    constructor() {
        super();
        this._field = null;
        this._value = [];        // selected keys, in order
        this._photos = null;     // [{ key, title, place, country, capture_date, tags, published, thumb }]
        this._byKey = new Map();
        this._error = null;
        this._query = '';
        this._hideSelected = false;
        this._dragKey = null;
        this._built = false;
    }

    // ─── Field contract ────────────────────────────────────────────────────
    set field(v) {
        this._field = v;
        if (this._built) this._renderAll();
    }
    get field() { return this._field; }

    set value(v) {
        let arr;
        if (Array.isArray(v)) arr = v;
        else if (typeof v === 'string' && v !== '') arr = this._multiple ? v.split(',') : [v];
        else arr = [];
        this._value = arr.map((x) => String(x).trim()).filter(Boolean);
        if (this._built) this._renderAll();
    }
    get value() { return this._multiple ? this._value : (this._value[0] ?? ''); }

    get _multiple() {
        const m = this._field?.multiple;
        return m === true || m === 1 || m === '1' || m === 'true';
    }

    connectedCallback() {
        if (!this._built) this._build();
        this._renderAll();
        if (!this._photos) this._fetchPhotos();
    }

    _emit() {
        const detail = this.value;
        this.dispatchEvent(new CustomEvent('change', { detail, bubbles: true }));
    }

    _setValue(keys) {
        this._value = keys;
        this._renderAll();
        this._emit();
    }

    // ─── API ───────────────────────────────────────────────────────────────
    _apiUrl(path) {
        return (window.__GRAV_API_SERVER_URL || '') + (window.__GRAV_API_PREFIX || '/api/v1') + path;
    }

    _headers() {
        const h = { Accept: 'application/json' };
        if (window.__GRAV_API_TOKEN) h['X-API-Token'] = window.__GRAV_API_TOKEN;
        return h;
    }

    async _fetchPhotos() {
        this._error = null;
        try {
            const resp = await fetch(this._apiUrl('/photography/photos'), { headers: this._headers(), credentials: 'same-origin' });
            if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
            const json = await resp.json();
            this._photos = Array.isArray(json.data) ? json.data : [];
        } catch (e) {
            this._error = e.message || String(e);
            this._photos = [];
        }
        this._byKey = new Map(this._photos.map((p) => [p.key, p]));
        this._renderAll();
    }

    // ─── Actions ───────────────────────────────────────────────────────────
    _toggle(key) {
        if (!this._multiple) {
            this._setValue(this._value[0] === key ? [] : [key]);
            return;
        }
        this._setValue(this._value.includes(key)
            ? this._value.filter((k) => k !== key)
            : [...this._value, key]);
    }

    _move(key, delta) {
        const from = this._value.indexOf(key);
        const to = from + delta;
        if (from < 0 || to < 0 || to >= this._value.length) return;
        const next = [...this._value];
        next.splice(from, 1);
        next.splice(to, 0, key);
        this._setValue(next);
        // keep keyboard focus on the moved item
        this._sel.querySelector(`[data-key="${CSS.escape(key)}"] [data-move="${delta}"]`)?.focus();
    }

    _dropBefore(dragKey, targetKey, after) {
        if (!dragKey || dragKey === targetKey) return;
        const next = this._value.filter((k) => k !== dragKey);
        let idx = targetKey ? next.indexOf(targetKey) : next.length;
        if (idx < 0) idx = next.length;
        if (after) idx += 1;
        next.splice(idx, 0, dragKey);
        this._setValue(next);
    }

    // ─── DOM ───────────────────────────────────────────────────────────────
    _build() {
        this._built = true;
        this.innerHTML = `
            ${this._styles()}
            <div class="pp">
                <div class="pp-selected-wrap">
                    <div class="pp-head">
                        <span class="pp-label pp-sel-label"></span>
                        <button type="button" class="pp-link pp-clear">Clear</button>
                    </div>
                    <ol class="pp-selected"></ol>
                </div>
                <div class="pp-library-wrap">
                    <div class="pp-head">
                        <span class="pp-label">Library</span>
                        <input type="search" class="pp-search" placeholder="Search title, place, country, tag…">
                        <label class="pp-hide"><input type="checkbox" class="pp-hide-cb"> Hide added</label>
                    </div>
                    <div class="pp-status"></div>
                    <ul class="pp-library"></ul>
                </div>
            </div>
        `;
        this._sel = this.querySelector('.pp-selected');
        this._lib = this.querySelector('.pp-library');
        this._status = this.querySelector('.pp-status');

        this.querySelector('.pp-search').addEventListener('input', (e) => {
            this._query = e.target.value.trim().toLowerCase();
            this._renderLibrary();
        });
        this.querySelector('.pp-hide-cb').addEventListener('change', (e) => {
            this._hideSelected = e.target.checked;
            this._renderLibrary();
        });
        this.querySelector('.pp-clear').addEventListener('click', () => {
            if (this._value.length && confirm('Remove all photos from the selection?')) this._setValue([]);
        });

        // Library: click toggles
        this._lib.addEventListener('click', (e) => {
            const item = e.target.closest('[data-key]');
            if (item) this._toggle(item.dataset.key);
        });

        // Selection: buttons
        this._sel.addEventListener('click', (e) => {
            const btn = e.target.closest('button');
            const item = e.target.closest('[data-key]');
            if (!btn || !item) return;
            const key = item.dataset.key;
            if (btn.dataset.move) this._move(key, parseInt(btn.dataset.move, 10));
            else if (btn.dataset.remove !== undefined) this._toggle(key);
        });

        // Selection: drag & drop reordering
        this._sel.addEventListener('dragstart', (e) => {
            const item = e.target.closest('[data-key]');
            if (!item) return;
            this._dragKey = item.dataset.key;
            item.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', this._dragKey);
        });
        this._sel.addEventListener('dragend', () => {
            this._dragKey = null;
            this._sel.querySelectorAll('.is-dragging, .drop-before, .drop-after')
                .forEach((el) => el.classList.remove('is-dragging', 'drop-before', 'drop-after'));
        });
        this._sel.addEventListener('dragover', (e) => {
            if (!this._dragKey) return;
            e.preventDefault();
            const item = e.target.closest('[data-key]');
            this._sel.querySelectorAll('.drop-before, .drop-after')
                .forEach((el) => el.classList.remove('drop-before', 'drop-after'));
            if (item && item.dataset.key !== this._dragKey) {
                item.classList.add(this._isAfter(e, item) ? 'drop-after' : 'drop-before');
            }
        });
        this._sel.addEventListener('drop', (e) => {
            if (!this._dragKey) return;
            e.preventDefault();
            const item = e.target.closest('[data-key]');
            const dragKey = this._dragKey;
            this._dragKey = null;
            this._dropBefore(dragKey, item?.dataset.key ?? null, item ? this._isAfter(e, item) : false);
        });
    }

    _isAfter(e, item) {
        const r = item.getBoundingClientRect();
        return e.clientX > r.left + r.width / 2;
    }

    _renderAll() {
        if (!this._built) return;
        const multiple = this._multiple;
        this.querySelector('.pp').classList.toggle('is-single', !multiple);
        this.querySelector('.pp-hide').hidden = !multiple;
        this._renderSelected();
        this._renderLibrary();
    }

    _renderSelected() {
        const multiple = this._multiple;
        const count = this._value.length;
        this.querySelector('.pp-sel-label').textContent = multiple
            ? `In album (${count})`
            : (count ? 'Selected' : 'Nothing selected');
        this.querySelector('.pp-clear').hidden = !multiple || !count;

        if (!count) {
            this._sel.innerHTML = multiple
                ? '<li class="pp-empty">No photos yet. Click photos in the library below to add them.</li>'
                : '';
            return;
        }

        this._sel.innerHTML = this._value.map((key, i) => {
            const p = this._byKey.get(key);
            const title = p ? p.title : key;
            const missing = this._photos && !p;
            const flags = missing ? '<span class="pp-flag">missing</span>'
                : (p && !p.published ? '<span class="pp-flag">unpublished</span>' : '');
            const controls = multiple ? `
                <span class="pp-pos">${i + 1}</span>
                <span class="pp-controls">
                    <button type="button" data-move="-1" title="Move left" ${i === 0 ? 'disabled' : ''}>‹</button>
                    <button type="button" data-move="1" title="Move right" ${i === count - 1 ? 'disabled' : ''}>›</button>
                    <button type="button" data-remove title="Remove">×</button>
                </span>` : `
                <span class="pp-controls"><button type="button" data-remove title="Clear">×</button></span>`;
            return `
                <li class="pp-card" data-key="${this._esc(key)}" draggable="${multiple}" title="${this._esc(title)}">
                    ${this._thumb(p)}
                    ${controls}
                    ${flags}
                    <span class="pp-caption">${this._esc(title)}</span>
                </li>`;
        }).join('');
    }

    _renderLibrary() {
        if (this._photos === null) {
            this._status.textContent = 'Loading photos… (thumbnails are generated on first load)';
            this._lib.innerHTML = '';
            return;
        }
        if (this._error) {
            this._status.textContent = `Failed to load photos: ${this._error}`;
            this._status.classList.add('is-error');
            return;
        }

        const q = this._query;
        const list = this._photos.filter((p) => {
            if (this._hideSelected && this._value.includes(p.key)) return false;
            if (!q) return true;
            return [p.title, p.place, p.country, p.capture_date, ...(p.tags || [])]
                .some((s) => String(s || '').toLowerCase().includes(q));
        });

        this._status.textContent = list.length ? '' : 'No photos match.';
        this._lib.innerHTML = list.map((p) => {
            const pos = this._value.indexOf(p.key);
            const selected = pos >= 0;
            const meta = [p.place, p.country].filter(Boolean).join(', ');
            return `
                <li class="pp-card ${selected ? 'is-selected' : ''}" data-key="${this._esc(p.key)}"
                    role="button" tabindex="0" aria-pressed="${selected}"
                    title="${this._esc(p.title)}${meta ? ' — ' + this._esc(meta) : ''}">
                    ${this._thumb(p)}
                    ${selected ? `<span class="pp-badge">${this._multiple ? pos + 1 : '✓'}</span>` : ''}
                    ${p.published ? '' : '<span class="pp-flag">unpublished</span>'}
                    <span class="pp-caption">${this._esc(p.title)}${meta ? `<small>${this._esc(meta)}</small>` : ''}</span>
                </li>`;
        }).join('');

        // keyboard: Enter/Space toggles
        this._lib.querySelectorAll('[data-key]').forEach((el) => {
            el.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    const key = el.dataset.key;
                    this._toggle(key);
                    this._lib.querySelector(`[data-key="${CSS.escape(key)}"]`)?.focus();
                }
            });
        });
    }

    _thumb(p) {
        return p && p.thumb
            ? `<img src="${this._esc(p.thumb)}" alt="" loading="lazy" draggable="false">`
            : '<span class="pp-nothumb"></span>';
    }

    _esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    _styles() {
        return `<style>
            ${TAG} .pp { display: flex; flex-direction: column; gap: 16px; }
            ${TAG} .pp-head { display: flex; align-items: center; gap: 12px; margin-bottom: 8px; flex-wrap: wrap; }
            ${TAG} .pp-label { font-size: 13px; font-weight: 600; color: var(--foreground, #1f2937); }
            ${TAG} .pp-link { appearance: none; border: 0; background: none; padding: 0; font: inherit; font-size: 12px;
                color: var(--muted-foreground, #6b7280); text-decoration: underline; cursor: pointer; margin-left: auto; }
            ${TAG} .pp-search { flex: 1; min-width: 180px; max-width: 360px; padding: 6px 10px; font: inherit; font-size: 13px;
                border: 1px solid var(--border, #e5e7eb); border-radius: 8px;
                background: var(--background, #fff); color: var(--foreground, #1f2937); }
            ${TAG} .pp-hide { font-size: 12px; color: var(--muted-foreground, #6b7280); display: inline-flex; gap: 6px; align-items: center; }
            ${TAG} .pp-status { font-size: 13px; color: var(--muted-foreground, #6b7280); }
            ${TAG} .pp-status:empty { display: none; }
            ${TAG} .pp-status.is-error { color: var(--destructive, #dc2626); }

            ${TAG} .pp-selected, ${TAG} .pp-library { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
            ${TAG} .pp-selected { grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
                padding: 10px; min-height: 80px; border: 1px dashed var(--border, #e5e7eb); border-radius: 10px;
                background: var(--muted, transparent); }
            ${TAG} .pp-library { grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
                max-height: 480px; overflow-y: auto; padding: 2px; }
            ${TAG} .pp.is-single .pp-selected { grid-template-columns: 160px; min-height: 0; border: 0; padding: 0; background: none; }
            ${TAG} .pp.is-single .pp-selected:empty { display: none; }
            ${TAG} .pp-empty { grid-column: 1 / -1; align-self: center; text-align: center; font-size: 13px;
                color: var(--muted-foreground, #6b7280); }

            ${TAG} .pp-card { position: relative; border-radius: 8px; overflow: hidden; aspect-ratio: 1;
                background: var(--accent, #f3f4f6); outline: 2px solid transparent; outline-offset: 1px; }
            ${TAG} .pp-library .pp-card { cursor: pointer; }
            ${TAG} .pp-selected .pp-card[draggable="true"] { cursor: grab; }
            ${TAG} .pp-card img, ${TAG} .pp-nothumb { display: block; width: 100%; height: 100%; object-fit: cover; }
            ${TAG} .pp-library .pp-card:hover, ${TAG} .pp-library .pp-card:focus-visible { outline-color: var(--muted-foreground, #6b7280); }
            ${TAG} .pp-library .pp-card.is-selected { outline-color: var(--primary, #3b82f6); }
            ${TAG} .pp-library .pp-card.is-selected img { opacity: .55; }
            ${TAG} .pp-card.is-dragging { opacity: .35; }
            ${TAG} .pp-card.drop-before { box-shadow: inset 4px 0 0 var(--primary, #3b82f6); }
            ${TAG} .pp-card.drop-after { box-shadow: inset -4px 0 0 var(--primary, #3b82f6); }

            ${TAG} .pp-caption { position: absolute; left: 0; right: 0; bottom: 0; padding: 14px 6px 4px;
                font-size: 11px; line-height: 1.25; color: #fff; background: linear-gradient(transparent, rgba(0,0,0,.7));
                white-space: nowrap; overflow: hidden; text-overflow: ellipsis; pointer-events: none; }
            ${TAG} .pp-caption small { display: block; opacity: .8; font-size: 10px; overflow: hidden; text-overflow: ellipsis; }
            ${TAG} .pp-badge, ${TAG} .pp-pos { position: absolute; top: 6px; left: 6px; min-width: 22px; height: 22px; padding: 0 6px;
                border-radius: 11px; font-size: 12px; font-weight: 600; line-height: 22px; text-align: center;
                background: var(--primary, #3b82f6); color: var(--primary-foreground, #fff); }
            ${TAG} .pp-pos { background: rgba(0,0,0,.6); color: #fff; }
            ${TAG} .pp-flag { position: absolute; top: 6px; right: 6px; padding: 1px 6px; border-radius: 4px; font-size: 10px;
                background: var(--destructive, #dc2626); color: #fff; }
            ${TAG} .pp-selected .pp-flag { top: auto; bottom: 26px; }
            ${TAG} .pp-controls { position: absolute; top: 4px; right: 4px; display: flex; gap: 2px; opacity: 0; transition: opacity .15s; }
            ${TAG} .pp-card:hover .pp-controls, ${TAG} .pp-card:focus-within .pp-controls { opacity: 1; }
            ${TAG} .pp-controls button { appearance: none; border: 0; width: 24px; height: 24px; border-radius: 6px; cursor: pointer;
                font: inherit; font-size: 15px; line-height: 1; background: rgba(0,0,0,.65); color: #fff; }
            ${TAG} .pp-controls button:disabled { opacity: .35; cursor: default; }
            ${TAG} .pp-controls button:not(:disabled):hover { background: var(--primary, #3b82f6); }
        </style>`;
    }
}

if (!customElements.get(TAG)) customElements.define(TAG, PhotoPickerField);
