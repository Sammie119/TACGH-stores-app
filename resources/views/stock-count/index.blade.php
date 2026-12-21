{{-- resources/views/stock-count/index.blade.php — public two-stage stock count portal --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Stock Count — {{ setting('app_name', 'Stores Manager') }}</title>
    @include('stock-count._styles')
    <script>
        /**
         * Quantity evaluator — mirrors App\Support\QuantityExpression (no eval()).
         * "25" → 25, "=20+15-5" → 30. Throws Error with a readable message.
         */
        function evaluateQuantity(input) {
            input = String(input ?? '').trim();
            if (input === '') throw new Error('Enter a quantity.');
            if (input[0] !== '=') {
                if (/^\d+(\.\d+)?$/.test(input)) return parseFloat(input);
                throw new Error('Enter a number, or a calculation starting with "=".');
            }
            const src = input.slice(1).replace(/\s+/g, '');
            if (src === '') throw new Error('Enter a calculation after "=".');
            let pos = 0;
            const peek = () => src[pos];
            const expression = () => {
                let v = term();
                while (peek() === '+' || peek() === '-') { const op = src[pos++]; const r = term(); v = op === '+' ? v + r : v - r; }
                return v;
            };
            const term = () => {
                let v = factor();
                while (peek() === '*' || peek() === '/') {
                    const op = src[pos++]; const r = factor();
                    if (op === '/') { if (r === 0) throw new Error('Cannot divide by zero.'); v /= r; } else { v *= r; }
                }
                return v;
            };
            const factor = () => {
                if (peek() === '-') { pos++; return -factor(); }
                if (peek() === '(') {
                    pos++; const v = expression();
                    if (peek() !== ')') throw new Error('Missing closing bracket.');
                    pos++; return v;
                }
                const m = /^\d+(\.\d+)?/.exec(src.slice(pos));
                if (!m) throw new Error('Invalid calculation.');
                pos += m[0].length; return parseFloat(m[0]);
            };
            const value = expression();
            if (pos !== src.length || !isFinite(value)) throw new Error('Invalid calculation.');
            return Math.round(value * 100) / 100;
        }

        function stockCountPortal(config) {
            let uid = 0;
            const newRow = () => ({
                uid: ++uid, product: null, query: '', results: [], open: false,
                loading: false, active: 0, quantity: '', timer: null,
            });
            const newToken = () => (window.crypto && crypto.randomUUID)
                ? crypto.randomUUID()
                : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
                    const r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
                });

            return {
                config,
                stage: 1,
                form: { officer_name: '', department: '', department_other: '', branch_id: '', stock_category: '' },
                rows: [newRow()],
                stageOneErrors: {},
                rowErrors: {},
                serverErrors: {},
                message: '',
                saving: false,
                saved: null,
                token: newToken(),

                // Entry history + editing
                history: [],
                historyLoading: false,
                historyError: '',
                historySearch: '',
                historyOpen: false,      // mobile panel
                editKeys: {},
                editing: null,           // { id, reference, officer }
                editBaseline: '',
                pendingEdit: null,       // entry awaiting "discard current entries?" answer
                openingId: null,

                init() {
                    this.editKeys = this.readKeys();
                    this.loadHistory();

                    // Once a field has been flagged, clear its message as soon as it is corrected.
                    this.$watch('form', () => {
                        const flagged = Object.keys(this.stageOneErrors);
                        if (!flagged.length) return;
                        const current = this.stageOneErrors;
                        this.validateStageOne();
                        const fresh = this.stageOneErrors;
                        this.stageOneErrors = Object.fromEntries(
                            Object.entries(fresh).filter(([k]) => k in current)
                        );
                        if (!Object.keys(this.stageOneErrors).length && this.stage === 1) this.message = '';
                    });
                },

                // ── Stage one ───────────────────────────────────────
                validateStageOne() {
                    const e = {}, f = this.form;
                    if (!f.officer_name.trim()) e.officer_name = 'Enter the officer name.';
                    if (!f.department) e.department = 'Select the department being represented.';
                    if (f.department === 'other' && !f.department_other.trim()) e.department_other = 'Enter the department name.';
                    if (!f.branch_id) e.branch_id = 'Select a location.';
                    if (!f.stock_category) e.stock_category = 'Select a stock category.';
                    this.stageOneErrors = e;
                    return Object.keys(e).length === 0;
                },
                next() {
                    this.message = '';
                    if (!this.validateStageOne()) {
                        this.message = 'Please complete the required fields.';
                        return;
                    }
                    this.stage = 2;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                },
                back() {
                    this.message = '';
                    this.stage = 1;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                },
                branchName() {
                    const b = this.config.branches.find(b => String(b.id) === String(this.form.branch_id));
                    return b ? b.name : '';
                },
                departmentName() {
                    return this.form.department === 'other'
                        ? this.form.department_other
                        : (this.config.departments[this.form.department] || '');
                },

                // ── Rows ────────────────────────────────────────────
                addRow() {
                    this.rows.push(newRow());
                    this.$nextTick(() => {
                        const inputs = this.$root.querySelectorAll('[data-product-search]');
                        inputs[inputs.length - 1]?.focus();
                    });
                },
                removeRow(row) {
                    if (this.rows.length === 1) {
                        Object.assign(row, newRow(), { uid: row.uid });
                    } else {
                        this.rows = this.rows.filter(r => r !== row);
                    }
                    delete this.rowErrors[row.uid];
                },
                total(row) {
                    if (String(row.quantity).trim() === '') return { ok: false, empty: true, text: '—' };
                    try {
                        const v = evaluateQuantity(row.quantity);
                        if (v < 0) return { ok: false, text: 'Cannot be negative' };
                        return { ok: true, value: v, text: v.toLocaleString(undefined, { maximumFractionDigits: 2 }) };
                    } catch (e) {
                        return { ok: false, text: e.message };
                    }
                },
                grandTotal() {
                    return this.rows.reduce((sum, r) => { const t = this.total(r); return t.ok ? sum + t.value : sum; }, 0)
                        .toLocaleString(undefined, { maximumFractionDigits: 2 });
                },
                filledRows() {
                    return this.rows.filter(r => r.product || String(r.quantity).trim() !== '');
                },

                // ── Product search ──────────────────────────────────
                search(row) {
                    row.product = null;
                    clearTimeout(row.timer);
                    const q = row.query.trim();
                    if (q.length < 2) { row.results = []; row.open = q.length > 0; return; }
                    row.loading = true; row.open = true;
                    row.timer = setTimeout(async () => {
                        try {
                            const res = await fetch(this.config.productsUrl + '?q=' + encodeURIComponent(q), {
                                headers: { 'Accept': 'application/json' },
                            });
                            if (!res.ok) throw new Error();
                            if (row.query.trim() === q) { row.results = await res.json(); row.active = 0; }
                        } catch (e) {
                            row.results = [];
                        } finally {
                            row.loading = false;
                        }
                    }, 250);
                },
                choose(row, product) {
                    row.product = product;
                    row.query = product.name;
                    row.open = false;
                    row.results = [];
                    if (this.rowErrors[row.uid]) delete this.rowErrors[row.uid].product;
                    this.$nextTick(() => document.getElementById('qty-' + row.uid)?.focus());
                },
                clearProduct(row) {
                    row.product = null; row.query = ''; row.results = [];
                    this.$nextTick(() => document.getElementById('search-' + row.uid)?.focus());
                },
                keyNav(row, e) {
                    if (!row.open || !row.results.length) return;
                    if (e.key === 'ArrowDown') { e.preventDefault(); row.active = (row.active + 1) % row.results.length; }
                    if (e.key === 'ArrowUp')   { e.preventDefault(); row.active = (row.active - 1 + row.results.length) % row.results.length; }
                    if (e.key === 'Enter')     { e.preventDefault(); this.choose(row, row.results[row.active]); }
                    if (e.key === 'Escape')    { row.open = false; }
                },
                isDuplicate(row) {
                    return row.product && this.rows.some(r => r !== row && r.product && r.product.id === row.product.id
                        && this.rows.indexOf(r) < this.rows.indexOf(row));
                },

                // ── Save ────────────────────────────────────────────
                validateRows() {
                    const errors = {};
                    const filled = this.filledRows();
                    if (!filled.length) {
                        this.message = 'Add at least one product with a quantity.';
                        return false;
                    }
                    filled.forEach(r => {
                        const e = {};
                        if (!r.product) e.product = 'Search and select a product.';
                        else if (this.isDuplicate(r)) e.product = 'This product is already listed. Combine the quantities on one row, e.g. =20+15.';
                        const t = this.total(r);
                        if (!t.ok) e.quantity = t.empty ? 'Enter a quantity.' : t.text;
                        if (Object.keys(e).length) errors[r.uid] = e;
                    });
                    this.rowErrors = errors;
                    if (Object.keys(errors).length) {
                        this.message = 'Please correct the highlighted rows before saving.';
                        return false;
                    }
                    return true;
                },
                async save() {
                    if (this.saving) return;               // guards double clicks
                    this.message = '';
                    if (!this.validateStageOne()) { this.stage = 1; this.message = 'Please complete the required fields.'; return; }
                    if (!this.validateRows()) return;

                    const rows = this.filledRows();
                    const payload = {
                        ...this.form,
                        stock_period_id: this.config.stockPeriodId,
                        submission_token: this.token,
                        items: rows.map(r => ({ product_id: r.product.id, quantity: String(r.quantity).trim() })),
                    };
                    const editing = this.editing;
                    const headers = {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    };
                    if (editing) headers['X-Edit-Key'] = this.editKeys[editing.id] || '';

                    this.saving = true;
                    try {
                        const res = await fetch(editing ? this.config.updateUrl.replace('__ID__', editing.id) : this.config.storeUrl, {
                            method: editing ? 'PUT' : 'POST',
                            headers,
                            body: JSON.stringify(payload),
                        });
                        const body = await res.json().catch(() => ({}));

                        if (res.ok) {
                            // Remember the edit key first, so this device can correct the entry later.
                            if (body.edit_key) this.storeKey(body.id, body.edit_key);
                            this.saved = { reference: body.reference, itemCount: body.item_count, edited: !!editing };
                            this.editing = null;
                            this.rowErrors = {};
                            this.loadHistory();
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            return;
                        }

                        if (res.status === 419) {
                            this.message = 'Your session had expired. Please press Save again — your entries are still here.';
                            await this.refreshCsrf();
                        } else if (res.status === 403) {
                            this.message = body.message || 'This entry can no longer be changed from this device.';
                        } else if (res.status === 429) {
                            this.message = 'Too many attempts. Please wait a minute and press Save again. Your entries are still here.';
                        } else {
                            this.message = body.message || 'The stock count could not be saved. Please try again.';
                            this.applyServerErrors(body.errors || {}, rows);
                        }
                    } catch (e) {
                        this.message = 'Could not reach the server. Check your connection and press Save again. Your entries are still here.';
                    } finally {
                        this.saving = false;
                    }
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                },
                applyServerErrors(errors, rows) {
                    const stageOne = {}, rowErrors = {};
                    Object.entries(errors).forEach(([key, msgs]) => {
                        const m = /^items\.(\d+)\.(product_id|quantity)$/.exec(key);
                        if (m) {
                            const row = rows[Number(m[1])];
                            if (!row) return;
                            rowErrors[row.uid] = rowErrors[row.uid] || {};
                            rowErrors[row.uid][m[2] === 'product_id' ? 'product' : 'quantity'] = msgs[0];
                        } else if (key in this.form) {
                            stageOne[key] = msgs[0];
                        }
                    });
                    this.rowErrors = rowErrors;
                    if (Object.keys(stageOne).length) { this.stageOneErrors = stageOne; this.stage = 1; }
                },
                async refreshCsrf() {
                    try {
                        const html = await (await fetch(window.location.href)).text();
                        const m = /name="csrf-token" content="([^"]+)"/.exec(html);
                        if (m) document.querySelector('meta[name=csrf-token]').content = m[1];
                    } catch (e) {}
                },
                startNew() {
                    this.saved = null;
                    this.editing = null;
                    this.message = '';
                    this.rows = [newRow()];
                    this.rowErrors = {};
                    this.token = newToken();
                    this.stage = 2;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                },
                snapshot() {
                    return JSON.stringify([this.form, this.rows.map(r => [r.product?.id ?? null, String(r.quantity).trim()])]);
                },
                hasUnsaved() {
                    if (this.saved) return false;
                    return this.editing ? this.snapshot() !== this.editBaseline : this.filledRows().length > 0;
                },

                // ── Entry history ───────────────────────────────────
                readKeys() {
                    try { return JSON.parse(localStorage.getItem('stockCountEditKeys') || '{}') || {}; } catch (e) { return {}; }
                },
                storeKey(id, key) {
                    this.editKeys = { ...this.readKeys(), [id]: key };
                    try { localStorage.setItem('stockCountEditKeys', JSON.stringify(this.editKeys)); } catch (e) {}
                },
                async loadHistory() {
                    this.historyLoading = true;
                    this.historyError = '';
                    try {
                        const res = await fetch(this.config.entriesUrl, { headers: { 'Accept': 'application/json' } });
                        if (!res.ok) throw new Error();
                        this.history = await res.json();
                    } catch (e) {
                        this.historyError = 'Could not load the entry history.';
                    } finally {
                        this.historyLoading = false;
                    }
                },
                filteredHistory() {
                    const q = this.historySearch.trim().toLowerCase();
                    if (!q) return this.history;
                    return this.history.filter(e => (e.officer_name + ' ' + (e.branch || '') + ' ' + (e.reference || '')).toLowerCase().includes(q));
                },
                canEdit(entry) {
                    return !!this.editKeys[entry.id];
                },
                formatDate(iso) {
                    if (!iso) return '';
                    return new Date(iso).toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });
                },
                requestEdit(entry) {
                    if (this.editing && this.editing.id === entry.id) { this.historyOpen = false; return; }
                    if (this.hasUnsaved()) { this.pendingEdit = entry; return; }
                    this.startEdit(entry);
                },
                async startEdit(entry) {
                    this.pendingEdit = null;
                    this.openingId = entry.id;
                    this.message = '';
                    try {
                        const res = await fetch(this.config.entryUrl.replace('__ID__', entry.id), {
                            headers: { 'Accept': 'application/json', 'X-Edit-Key': this.editKeys[entry.id] || '' },
                        });
                        const body = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            this.message = body.message || 'This entry could not be opened.';
                            this.saved = null;
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            return;
                        }
                        this.form = {
                            officer_name: body.officer_name, department: body.department,
                            department_other: body.department_other || '', branch_id: String(body.branch_id),
                            stock_category: body.stock_category,
                        };
                        this.rows = body.items.map(i => Object.assign(newRow(), {
                            product: i.product, query: i.product?.name || '', quantity: i.quantity,
                        }));
                        if (!this.rows.length) this.rows = [newRow()];
                        this.stageOneErrors = {};
                        this.rowErrors = {};
                        this.saved = null;
                        this.editing = { id: body.id, reference: body.reference, officer: body.officer_name };
                        this.editBaseline = this.snapshot();
                        this.stage = 2;
                        this.historyOpen = false;
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    } catch (e) {
                        this.message = 'Could not reach the server to open this entry. Please try again.';
                    } finally {
                        this.openingId = null;
                    }
                },
                cancelEditing() {
                    this.editing = null;
                    this.form = { officer_name: '', department: '', department_other: '', branch_id: '', stock_category: '' };
                    this.rows = [newRow()];
                    this.rowErrors = {};
                    this.stageOneErrors = {};
                    this.message = '';
                    this.token = newToken();
                    this.stage = 1;
                },
            };
        }
    </script>
    @vite(['resources/js/app.js'])
</head>
<body>
@include('stock-count._header')

<main class="sc-main"
      x-data="stockCountPortal(@js([
          'stockPeriodId' => $stockPeriod->id,
          'branches'      => $branches,
          'departments'   => $departments,
          'categories'    => $categories,
          'productsUrl'   => route('stock-count.products'),
          'storeUrl'      => route('stock-count.store'),
          'entriesUrl'    => route('stock-count.entries'),
          'entryUrl'      => route('stock-count.entry', ['stockCount' => '__ID__']),
          'updateUrl'     => route('stock-count.update', ['stockCount' => '__ID__']),
      ]))"
      @beforeunload.window="if (hasUnsaved()) { $event.preventDefault(); $event.returnValue = ''; }"
      x-cloak>

    <div>
        <h1 class="sc-title">Stock Count</h1>
        <p class="sc-muted" style="margin-top:4px">
            Active stock period: <strong style="color:#166534">{{ $stockPeriod->name }}</strong>
            <span style="color:#9ca3af">· {{ $stockPeriod->label }}</span>
        </p>
    </div>

    <div class="sc-layout">

    {{-- ── Entry history sidebar (right on desktop, collapsible panel on small screens) ── --}}
    <aside class="sc-history" :class="historyOpen && 'is-open'" aria-label="Entry history">
        <button type="button" class="sc-history-toggle" @click="historyOpen = !historyOpen" :aria-expanded="historyOpen">
            <span>Entry history <span class="sc-history-count" x-text="history.length"></span></span>
            <span x-text="historyOpen ? '▲' : '▼'" style="font-size:10px;opacity:.6"></span>
        </button>
        <div class="sc-history-panel">
            <div class="sc-history-head">
                <div style="min-width:0">
                    <p class="sc-history-title">Entry history <span class="sc-history-count" x-text="history.length"></span></p>
                    <p class="sc-history-sub">{{ $stockPeriod->name }}</p>
                </div>
                <button type="button" class="sc-icon-btn" @click="loadHistory()" title="Refresh" aria-label="Refresh entry history"
                        :disabled="historyLoading">
                    <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" :style="historyLoading && 'animation:sc-spin 1s linear infinite'"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                </button>
            </div>
            <input type="search" class="sc-input sc-history-search" x-model="historySearch"
                   placeholder="Search name or location" x-show="history.length > 5">

            <p class="sc-history-empty" x-show="historyError" x-text="historyError" style="color:#dc2626"></p>
            <p class="sc-history-empty" x-show="!historyError && !historyLoading && !history.length">No entries yet for this period.</p>
            <p class="sc-history-empty" x-show="history.length && !filteredHistory().length">No entries match your search.</p>

            <ul class="sc-history-list">
                <template x-for="entry in filteredHistory()" :key="entry.id">
                    <li class="sc-history-item" :class="{ 'is-mine': canEdit(entry), 'is-editing': editing && editing.id === entry.id }">
                        <div style="display:flex;justify-content:space-between;gap:8px;align-items:flex-start">
                            <p class="sc-history-name" x-text="entry.officer_name"></p>
                            <span class="sc-badge sc-badge-edited" x-show="entry.edited_at" :title="'Edited ' + formatDate(entry.edited_at)">Edited</span>
                        </div>
                        <p class="sc-history-meta">
                            <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <span x-text="formatDate(entry.created_at)"></span>
                        </p>
                        <p class="sc-history-meta">
                            <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <span x-text="entry.branch"></span>
                        </p>
                        <div class="sc-history-actions" x-show="canEdit(entry)">
                            <span class="sc-badge sc-badge-mine">Your entry</span>
                            <button type="button" class="sc-history-edit" @click="requestEdit(entry)" :disabled="openingId === entry.id"
                                    x-text="editing && editing.id === entry.id ? 'Editing…' : (openingId === entry.id ? 'Opening…' : 'Edit')"></button>
                        </div>
                    </li>
                </template>
            </ul>
            <p class="sc-history-note">Entries can be edited only on the device that saved them, while this stock period is active.</p>
        </div>
    </aside>

    <div class="sc-content">

    {{-- Discard current entries before opening another? --}}
    <div class="sc-alert sc-alert-warn" x-show="pendingEdit" role="alertdialog">
        <p>You have unsaved entries. Discard them and edit <strong x-text="pendingEdit?.reference"></strong>?</p>
        <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap">
            <button type="button" class="sc-btn sc-btn-small sc-btn-danger" @click="startEdit(pendingEdit)">Discard and edit</button>
            <button type="button" class="sc-btn sc-btn-small sc-btn-secondary" @click="pendingEdit = null">Keep my entries</button>
        </div>
    </div>

    {{-- Editing banner --}}
    <div class="sc-alert sc-alert-edit" x-show="editing && !saved">
        <div>
            Editing <strong x-text="editing?.reference"></strong> — saved entry by <strong x-text="editing?.officer"></strong>.
            Saving replaces the saved quantities; the previous version is kept on record.
        </div>
        <button type="button" class="sc-btn sc-btn-small sc-btn-secondary" @click="cancelEditing()" :disabled="saving">Cancel editing</button>
    </div>

    {{-- Step indicator --}}
    <div class="sc-steps" x-show="!saved">
        <div class="sc-step" :class="stage === 1 ? 'is-current' : 'is-done'">
            <div class="sc-step-num">
                <span x-show="stage === 1">1</span>
                <svg x-show="stage !== 1" width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
            </div>
            <div><p class="sc-step-text">Count information</p><p class="sc-step-sub">Officer, location and category</p></div>
        </div>
        <div class="sc-step" :class="stage === 2 ? 'is-current' : ''">
            <div class="sc-step-num">2</div>
            <div><p class="sc-step-text">Count entry</p><p class="sc-step-sub">Products and quantities</p></div>
        </div>
    </div>

    {{-- Messages --}}
    <div class="sc-alert sc-alert-error" x-show="message && !saved" x-text="message" role="alert"></div>

    {{-- ── Confirmation ── --}}
    <div class="sc-card" x-show="saved" style="margin-top:16px">
        <div class="sc-card-body" style="text-align:center;padding:40px 24px">
            <div style="width:56px;height:56px;border-radius:50%;background:#dcfce7;display:flex;
                        align-items:center;justify-content:center;margin:0 auto 16px">
                <svg width="28" height="28" fill="none" stroke="#16a34a" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
            </div>
            <h2 class="sc-title" style="font-size:20px" x-text="saved?.edited ? 'Changes saved' : 'Stock count saved'"></h2>
            <p class="sc-muted" style="margin-top:8px">
                <span x-text="saved?.itemCount"></span> product(s) recorded for
                <strong x-text="branchName()"></strong>.
            </p>
            <p style="margin-top:14px;font-size:13px;color:#374151">
                Reference: <strong style="font-family:monospace;font-size:15px" x-text="saved?.reference"></strong>
            </p>
            <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:24px">
                <button type="button" class="sc-btn sc-btn-primary" @click="startNew()">Start a new count</button>
                <a href="{{ route('login') }}" class="sc-btn sc-btn-secondary">Done</a>
            </div>
        </div>
    </div>

    {{-- ── Stage one: count information ── --}}
    <form class="sc-card" x-show="!saved && stage === 1" @submit.prevent="next()" novalidate>
        <div class="sc-card-body">
            <p class="sc-section-label">Stock count information</p>
            <div class="sc-grid">

                <div class="sc-field">
                    <label for="officer_name">Officer name <span class="sc-req">*</span></label>
                    <input id="officer_name" type="text" class="sc-input" maxlength="255" autocomplete="name"
                           x-model="form.officer_name" :class="stageOneErrors.officer_name && 'has-error'"
                           placeholder="Full name of the counting officer">
                    <p class="sc-error" x-show="stageOneErrors.officer_name" x-text="stageOneErrors.officer_name"></p>
                </div>

                <div class="sc-field">
                    <label>Stock period</label>
                    <input type="text" class="sc-input" readonly
                           value="{{ $stockPeriod->name }} ({{ $stockPeriod->label }})">
                    <p class="sc-hint">Set automatically to the active stock period.</p>
                </div>

                <div class="sc-field" style="grid-column:1 / -1">
                    <label>Department being represented <span class="sc-req">*</span></label>
                    <div class="sc-choice-group" :class="stageOneErrors.department && 'has-error'">
                        <template x-for="(label, key) in config.departments" :key="key">
                            <button type="button" class="sc-choice" :class="form.department === key && 'is-selected'"
                                    @click="form.department = key; delete stageOneErrors.department"
                                    :aria-pressed="form.department === key" x-text="label"></button>
                        </template>
                    </div>
                    <p class="sc-error" x-show="stageOneErrors.department" x-text="stageOneErrors.department"></p>
                </div>

                <div class="sc-field" style="grid-column:1 / -1" x-show="form.department === 'other'">
                    <label for="department_other">Department name <span class="sc-req">*</span></label>
                    <input id="department_other" type="text" class="sc-input" maxlength="255"
                           x-model="form.department_other" :class="stageOneErrors.department_other && 'has-error'"
                           placeholder="Enter the department name">
                    <p class="sc-error" x-show="stageOneErrors.department_other" x-text="stageOneErrors.department_other"></p>
                </div>

                <div class="sc-field">
                    <label for="branch_id">Location <span class="sc-req">*</span></label>
                    <select id="branch_id" class="sc-input" x-model="form.branch_id"
                            :class="stageOneErrors.branch_id && 'has-error'">
                        <option value="">Select a location</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                    <p class="sc-error" x-show="stageOneErrors.branch_id" x-text="stageOneErrors.branch_id"></p>
                </div>

                <div class="sc-field">
                    <label for="stock_category">Stock category <span class="sc-req">*</span></label>
                    <select id="stock_category" class="sc-input" x-model="form.stock_category"
                            :class="stageOneErrors.stock_category && 'has-error'">
                        <option value="">Select a category</option>
                        @foreach($categories as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="sc-error" x-show="stageOneErrors.stock_category" x-text="stageOneErrors.stock_category"></p>
                </div>

            </div>
        </div>
        <div class="sc-card-foot">
            <span class="sc-hint" style="margin:0"><span class="sc-req">*</span> Required</span>
            <button type="submit" class="sc-btn sc-btn-primary">
                Next
                <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </button>
        </div>
    </form>

    {{-- ── Stage two: count entry ── --}}
    <div class="sc-card" x-show="!saved && stage === 2">
        <div class="sc-card-body">
            <div class="sc-summary">
                <span class="sc-chip">Officer: <b x-text="form.officer_name"></b></span>
                <span class="sc-chip">Department: <b x-text="departmentName()"></b></span>
                <span class="sc-chip">Location: <b x-text="branchName()"></b></span>
                <span class="sc-chip">Category: <b x-text="config.categories[form.stock_category]"></b></span>
            </div>

            <p class="sc-hint" style="margin:0 0 14px">
                Type a number, or a calculation starting with <b>=</b> (for example <b>=20+15-5</b>).
                You can use + − × (*) ÷ (/) and brackets.
            </p>

            <table class="sc-table">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Product</th>
                    <th style="width:22%">Quantity</th>
                    <th style="width:18%">Total quantity</th>
                    <th style="width:56px"><span class="sr-only" style="position:absolute;left:-9999px">Action</span></th>
                </tr>
                </thead>
                <tbody>
                <template x-for="(row, index) in rows" :key="row.uid">
                    <tr>
                        <td class="sc-row-num" x-text="index + 1"></td>

                        {{-- Product --}}
                        <td>
                            <span class="sc-mobile-label">Product</span>
                            <div class="sc-combo" @click.outside="row.open = false">
                                <div class="sc-selected" x-show="row.product">
                                    <div style="min-width:0">
                                        <p class="sc-combo-name" x-text="row.product?.name"></p>
                                        <p class="sc-combo-meta" x-text="[row.product?.sku, row.product?.unit].filter(Boolean).join(' · ')"></p>
                                    </div>
                                    <button type="button" class="sc-selected-change" @click="clearProduct(row)">Change</button>
                                </div>
                                <input type="text" class="sc-input" x-show="!row.product" data-product-search
                                       :id="'search-' + row.uid" x-model="row.query" autocomplete="off"
                                       placeholder="Search product name or SKU"
                                       :class="rowErrors[row.uid]?.product && 'has-error'"
                                       @input="search(row)" @focus="row.query.trim().length >= 2 && (row.open = true)"
                                       @keydown="keyNav(row, $event)">
                                <div class="sc-combo-list" x-show="row.open && !row.product">
                                    <div class="sc-combo-empty" x-show="row.loading">Searching…</div>
                                    <div class="sc-combo-empty" x-show="!row.loading && row.query.trim().length < 2">Type at least 2 characters.</div>
                                    <div class="sc-combo-empty" x-show="!row.loading && row.query.trim().length >= 2 && !row.results.length">No products found.</div>
                                    <template x-for="(p, i) in row.results" :key="p.id">
                                        <div class="sc-combo-item" :class="i === row.active && 'is-active'"
                                             @mousedown.prevent="choose(row, p)" @mouseenter="row.active = i">
                                            <p class="sc-combo-name" x-text="p.name"></p>
                                            <p class="sc-combo-meta" x-text="[p.sku, p.unit].filter(Boolean).join(' · ')"></p>
                                        </div>
                                    </template>
                                </div>
                            </div>
                            <p class="sc-error" x-show="rowErrors[row.uid]?.product" x-text="rowErrors[row.uid]?.product"></p>
                            <p class="sc-error" x-show="!rowErrors[row.uid]?.product && isDuplicate(row)">This product is already listed above.</p>
                        </td>

                        {{-- Quantity --}}
                        <td class="sc-qty">
                            <span class="sc-mobile-label">Quantity</span>
                            <input type="text" class="sc-input" inputmode="text" autocomplete="off"
                                   :id="'qty-' + row.uid" x-model="row.quantity" placeholder="e.g. 25 or =20+15"
                                   :class="rowErrors[row.uid]?.quantity && 'has-error'"
                                   @input="rowErrors[row.uid] && delete rowErrors[row.uid].quantity"
                                   @keydown.enter.prevent="index === rows.length - 1 ? addRow() : null">
                            <p class="sc-error" x-show="rowErrors[row.uid]?.quantity" x-text="rowErrors[row.uid]?.quantity"></p>
                        </td>

                        {{-- Total --}}
                        <td class="sc-tot">
                            <span class="sc-mobile-label">Total quantity</span>
                            <div class="sc-total" :class="!total(row).ok && !total(row).empty && 'is-invalid'"
                                 x-text="total(row).text" aria-live="polite"></div>
                        </td>

                        {{-- Remove --}}
                        <td class="sc-remove-cell">
                            <button type="button" class="sc-remove" @click="removeRow(row)" title="Remove row" aria-label="Remove row">
                                <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </td>
                    </tr>
                </template>
                </tbody>
            </table>

            <button type="button" class="sc-btn sc-btn-ghost" style="margin-top:12px" @click="addRow()">
                <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Add new row
            </button>

            <p style="text-align:right;margin-top:14px;font-size:13px;color:#6b7280">
                <span x-text="filledRows().length"></span> row(s) ·
                Grand total: <strong style="color:#111827" x-text="grandTotal()"></strong>
            </p>
        </div>
        <div class="sc-card-foot">
            <button type="button" class="sc-btn sc-btn-secondary" @click="back()" :disabled="saving">
                <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Back
            </button>
            <button type="button" class="sc-btn sc-btn-primary" @click="save()" :disabled="saving">
                <span x-text="saving ? 'Saving…' : (editing ? 'Save changes' : 'Save')"></span>
            </button>
        </div>
    </div>

    </div>{{-- /.sc-content --}}
    </div>{{-- /.sc-layout --}}
</main>
</body>
</html>
