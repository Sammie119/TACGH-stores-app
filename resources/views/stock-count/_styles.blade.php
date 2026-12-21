{{-- Shared styles for the public stock count pages (self-contained; no build step needed) --}}
<link rel="icon" type="image/png" href="{{ asset('images/tac-logo.png') }}">
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    [x-cloak] { display: none !important; }
    body {
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        background: #f1f5f9; color: #111827; min-height: 100vh; font-size: 14px;
    }

    /* Header */
    .sc-header { background: linear-gradient(135deg, #1e3a5f 0%, #2563eb 100%); }
    .sc-header-inner {
        max-width: 1240px; margin: 0 auto; padding: 14px 20px;
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
    }
    .sc-brand { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .sc-logo { width: 46px; height: 46px; object-fit: contain; background: #fff; border-radius: 10px; padding: 4px; flex-shrink: 0; }
    .sc-brand-name { font-size: 16px; font-weight: 700; color: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sc-brand-sub { font-size: 12px; color: #bfdbfe; margin-top: 1px; }
    .sc-header-link { font-size: 13px; font-weight: 500; color: #dbeafe; text-decoration: none; white-space: nowrap; }
    .sc-header-link:hover { color: #fff; }

    /* Layout */
    .sc-main { max-width: 1240px; margin: 0 auto; padding: 24px 20px 48px; }
    .sc-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; }
    .sc-card-body { padding: 24px; }
    .sc-card-foot {
        padding: 16px 24px; background: #f9fafb; border-top: 1px solid #f3f4f6;
        border-radius: 0 0 14px 14px; display: flex; align-items: center; justify-content: space-between; gap: 12px;
    }
    .sc-title { font-size: 22px; font-weight: 700; letter-spacing: -.02em; }
    .sc-muted { color: #6b7280; font-size: 14px; line-height: 1.6; }
    .sc-section-label { font-size: 11px; font-weight: 600; color: #9ca3af; text-transform: uppercase; letter-spacing: .1em; margin-bottom: 16px; }

    /* Steps */
    .sc-steps { display: flex; gap: 8px; margin: 16px 0 20px; }
    .sc-step { flex: 1; display: flex; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 10px; background: #fff; border: 1px solid #e5e7eb; }
    .sc-step-num { width: 26px; height: 26px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; background: #e5e7eb; color: #6b7280; flex-shrink: 0; }
    .sc-step.is-current { border-color: #93c5fd; background: #eff6ff; }
    .sc-step.is-current .sc-step-num { background: #2563eb; color: #fff; }
    .sc-step.is-done .sc-step-num { background: #16a34a; color: #fff; }
    .sc-step-text { font-size: 13px; font-weight: 600; color: #374151; }
    .sc-step-sub { font-size: 11px; color: #9ca3af; }

    /* Form */
    .sc-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
    .sc-field label { display: block; font-size: 13px; font-weight: 500; color: #374151; margin-bottom: 6px; }
    .sc-req { color: #ef4444; }
    .sc-input {
        width: 100%; height: 44px; padding: 0 12px; border: 1.5px solid #e5e7eb; border-radius: 10px;
        font-size: 14px; color: #111827; background: #fff; outline: none; font-family: inherit;
    }
    .sc-input:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
    .sc-input.has-error { border-color: #fca5a5; background: #fef2f2; }
    .sc-input[readonly] { background: #f9fafb; color: #374151; }
    .sc-error { font-size: 12px; color: #dc2626; margin-top: 5px; }
    .sc-hint { font-size: 12px; color: #9ca3af; margin-top: 5px; }
    .sc-choice-group { display: flex; gap: 8px; flex-wrap: wrap; }
    .sc-choice {
        flex: 1; min-width: 90px; height: 44px; border: 1.5px solid #e5e7eb; border-radius: 10px; background: #fff;
        font-size: 14px; font-weight: 500; color: #374151; cursor: pointer; font-family: inherit;
    }
    .sc-choice.is-selected { border-color: #2563eb; background: #eff6ff; color: #1d4ed8; }
    .sc-choice-group.has-error .sc-choice { border-color: #fca5a5; }

    /* Buttons */
    .sc-btn {
        display: inline-flex; align-items: center; justify-content: center; gap: 6px;
        height: 44px; padding: 0 22px; border-radius: 10px; font-size: 14px; font-weight: 600;
        cursor: pointer; border: 1.5px solid transparent; text-decoration: none; font-family: inherit;
    }
    .sc-btn-primary { background: #2563eb; color: #fff; }
    .sc-btn-primary:hover { background: #1d4ed8; }
    .sc-btn-primary:disabled { background: #93c5fd; cursor: not-allowed; }
    .sc-btn-secondary { background: #fff; color: #374151; border-color: #d1d5db; }
    .sc-btn-secondary:hover { background: #f9fafb; }
    .sc-btn-ghost { background: #fff; color: #2563eb; border: 1.5px dashed #93c5fd; width: 100%; }
    .sc-btn-ghost:hover { background: #eff6ff; }

    /* Alerts */
    .sc-alert { padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 13px; }
    .sc-alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }
    .sc-alert-info { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; }

    /* Count table */
    .sc-table { width: 100%; border-collapse: collapse; }
    .sc-table th {
        text-align: left; font-size: 11px; font-weight: 600; color: #6b7280; text-transform: uppercase;
        letter-spacing: .05em; padding: 10px 8px; border-bottom: 1px solid #e5e7eb; background: #f9fafb;
    }
    .sc-table td { padding: 10px 8px; border-bottom: 1px solid #f3f4f6; vertical-align: top; }
    .sc-row-num { color: #9ca3af; font-size: 12px; padding-top: 22px !important; width: 28px; }
    .sc-total {
        height: 44px; display: flex; align-items: center; padding: 0 12px; border-radius: 10px;
        background: #f9fafb; border: 1.5px solid #f3f4f6; font-weight: 600; font-variant-numeric: tabular-nums;
    }
    .sc-total.is-invalid { color: #dc2626; font-weight: 500; font-size: 12px; }
    .sc-remove {
        width: 44px; height: 44px; border-radius: 10px; border: 1.5px solid #fecaca; background: #fff;
        color: #ef4444; cursor: pointer; display: flex; align-items: center; justify-content: center;
    }
    .sc-remove:hover { background: #fef2f2; }
    .sc-mobile-label { display: none; }

    /* Product combobox */
    .sc-combo { position: relative; }
    .sc-combo-list {
        position: absolute; z-index: 30; left: 0; right: 0; top: 48px; background: #fff;
        border: 1px solid #e5e7eb; border-radius: 10px; box-shadow: 0 10px 25px rgba(0,0,0,.08);
        max-height: 260px; overflow-y: auto;
    }
    .sc-combo-item { padding: 10px 12px; cursor: pointer; border-bottom: 1px solid #f9fafb; }
    .sc-combo-item.is-active, .sc-combo-item:hover { background: #eff6ff; }
    .sc-combo-name { font-size: 14px; color: #111827; }
    .sc-combo-meta { font-size: 11px; color: #9ca3af; margin-top: 1px; }
    .sc-combo-empty { padding: 12px; font-size: 13px; color: #9ca3af; }
    .sc-selected {
        min-height: 44px; display: flex; align-items: center; justify-content: space-between; gap: 8px;
        padding: 6px 8px 6px 12px; border: 1.5px solid #bfdbfe; background: #eff6ff; border-radius: 10px;
    }
    .sc-selected-change { font-size: 12px; color: #2563eb; background: none; border: none; cursor: pointer; font-weight: 600; white-space: nowrap; font-family: inherit; }

    /* Summary chips on stage two */
    .sc-summary { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
    .sc-chip { padding: 6px 10px; border-radius: 8px; background: #f3f4f6; font-size: 12px; color: #374151; }
    .sc-chip b { font-weight: 600; }

    /* Layout with entry history sidebar */
    .sc-layout { display: grid; grid-template-columns: minmax(0, 1fr) 300px; grid-template-areas: "content history"; gap: 20px; margin-top: 16px; align-items: start; }
    .sc-content { grid-area: content; min-width: 0; }
    .sc-content > .sc-steps:first-child, .sc-content .sc-steps { margin-top: 0; }
    .sc-history { grid-area: history; position: sticky; top: 16px; }
    .sc-history-toggle { display: none; }
    .sc-history-panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 16px; max-height: calc(100vh - 32px); overflow-y: auto; }
    .sc-history-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; margin-bottom: 12px; }
    .sc-history-title { font-size: 14px; font-weight: 700; color: #111827; display: flex; align-items: center; gap: 6px; }
    .sc-history-sub { font-size: 12px; color: #6b7280; margin-top: 2px; }
    .sc-history-count { display: inline-flex; min-width: 22px; height: 20px; padding: 0 6px; align-items: center; justify-content: center; border-radius: 10px; background: #eff6ff; color: #1d4ed8; font-size: 11px; font-weight: 700; }
    .sc-history-search { height: 36px; font-size: 13px; margin-bottom: 10px; }
    .sc-history-empty { font-size: 13px; color: #9ca3af; padding: 10px 2px; }
    .sc-history-list { list-style: none; display: flex; flex-direction: column; gap: 8px; }
    .sc-history-item { border: 1px solid #f3f4f6; border-radius: 10px; padding: 10px 12px; background: #fff; }
    .sc-history-item.is-mine { border-color: #dbeafe; background: #f8fbff; }
    .sc-history-item.is-editing { border-color: #2563eb; box-shadow: 0 0 0 2px rgba(37,99,235,.15); }
    .sc-history-name { font-size: 13px; font-weight: 600; color: #111827; word-break: break-word; }
    .sc-history-meta { display: flex; align-items: flex-start; gap: 6px; font-size: 12px; color: #6b7280; margin-top: 4px; line-height: 1.4; }
    .sc-history-meta svg { flex-shrink: 0; margin-top: 2px; color: #9ca3af; }
    .sc-history-actions { display: flex; align-items: center; justify-content: space-between; margin-top: 8px; padding-top: 8px; border-top: 1px dashed #e5e7eb; }
    .sc-history-edit { font-size: 12px; font-weight: 600; color: #2563eb; background: #fff; border: 1px solid #bfdbfe; border-radius: 7px; padding: 4px 12px; cursor: pointer; font-family: inherit; }
    .sc-history-edit:hover { background: #eff6ff; }
    .sc-history-edit:disabled { opacity: .6; cursor: default; }
    .sc-history-note { font-size: 11px; color: #9ca3af; margin-top: 12px; line-height: 1.5; }
    .sc-badge { font-size: 10px; font-weight: 600; padding: 2px 7px; border-radius: 10px; white-space: nowrap; }
    .sc-badge-edited { background: #fef3c7; color: #92400e; }
    .sc-badge-mine { background: #dbeafe; color: #1e40af; }
    .sc-icon-btn { width: 30px; height: 30px; border-radius: 8px; border: 1px solid #e5e7eb; background: #fff; color: #6b7280; cursor: pointer; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .sc-icon-btn:hover { background: #f9fafb; color: #111827; }
    @keyframes sc-spin { to { transform: rotate(360deg); } }
    .sc-btn-small { height: 34px; padding: 0 14px; font-size: 13px; }
    .sc-btn-danger { background: #dc2626; color: #fff; }
    .sc-btn-danger:hover { background: #b91c1c; }
    .sc-alert-warn { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
    .sc-alert-edit { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }

    /* Below 900px the sidebar becomes a collapsible panel above the form */
    @media (max-width: 900px) {
        .sc-layout { grid-template-columns: 1fr; grid-template-areas: "history" "content"; gap: 14px; }
        .sc-history { position: static; }
        .sc-history-toggle {
            display: flex; width: 100%; align-items: center; justify-content: space-between; height: 46px; padding: 0 16px;
            background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; font-size: 14px; font-weight: 600; color: #111827;
            cursor: pointer; font-family: inherit;
        }
        .sc-history-toggle > span:first-child { display: flex; align-items: center; gap: 6px; }
        .sc-history-panel { display: none; max-height: 420px; margin-top: 8px; }
        .sc-history.is-open .sc-history-panel { display: block; }
        .sc-history-head .sc-history-title { display: none; }
    }

    /* Tablet */
    @media (max-width: 820px) {
        .sc-main { padding: 20px 16px 40px; }
    }

    /* Mobile: single column form, table rows become cards */
    @media (max-width: 640px) {
        .sc-grid { grid-template-columns: 1fr; }
        .sc-card-body { padding: 18px; }
        .sc-card-foot { padding: 14px 18px; }
        .sc-step-sub { display: none; }
        .sc-brand-sub { display: none; }
        .sc-logo { width: 38px; height: 38px; }
        .sc-table thead { display: none; }
        .sc-table, .sc-table tbody, .sc-table tr, .sc-table td { display: block; width: 100%; }
        .sc-table tr {
            position: relative; border: 1px solid #e5e7eb; border-radius: 12px;
            padding: 12px 12px 4px; margin-bottom: 12px;
        }
        .sc-table td { border: none; padding: 0 0 10px; }
        .sc-row-num { padding: 0 0 8px !important; font-weight: 600; }
        .sc-mobile-label { display: block; font-size: 11px; font-weight: 600; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 5px; }
        .sc-remove-cell { position: absolute; top: 6px; right: 8px; width: auto !important; padding: 0 !important; }
        .sc-remove { width: 36px; height: 36px; }
        .sc-table td.sc-qty, .sc-table td.sc-tot { display: inline-block; width: calc(50% - 5px); vertical-align: top; }
        .sc-table td.sc-qty { margin-right: 6px; }
    }
</style>
