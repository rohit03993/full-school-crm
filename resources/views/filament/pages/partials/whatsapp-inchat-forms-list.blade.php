@if (($part ?? 'flows') === 'flows')
<style>
    /* ── Modern Slate + Navy + Warm Amber Flow Builder Design System ── */
    .crm-flow { display: flex; flex-direction: column; gap: 1rem; margin-bottom: 0.5rem; }

    /* Executive Hero Banner on Flow List */
    .crm-flow__hero {
        display: flex; flex-direction: column; gap: 1rem;
        padding: 1.25rem 1.35rem; border-radius: 1.1rem;
        background: linear-gradient(135deg, #0f172a 0%, #162544 55%, #0f172a 100%);
        color: #fff; box-shadow: 0 10px 28px -12px rgba(15, 23, 42, 0.35);
    }
    @media (min-width: 768px) {
        .crm-flow__hero { flex-direction: row; align-items: center; justify-content: space-between; }
    }
    .crm-flow__hero-kicker {
        margin: 0 0 0.25rem; font-size: 0.7rem; font-weight: 800; letter-spacing: 0.08em;
        text-transform: uppercase; color: #fbbf24;
    }
    .crm-flow__intro { margin: 0; font-size: 0.94rem; line-height: 1.5; color: #e2e8f0; max-width: 38rem; }

    .crm-flow__bar, .crm-flow__detail, .crm-flow__actions, .crm-flow__card-top, .crm-flow__stat {
        display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap;
    }
    .crm-flow__tools { display: flex; flex-wrap: wrap; align-items: center; gap: 0.65rem; }

    /* Segmented Filter Pills */
    .crm-flow__seg {
        display: inline-flex; padding: 0.22rem; border-radius: 0.75rem;
        border: 1px solid rgba(255, 255, 255, 0.14); background: rgba(255, 255, 255, 0.08);
    }
    .crm-flow__seg button {
        border: 0; background: transparent; border-radius: 0.55rem; cursor: pointer; font: inherit;
        padding: 0.4rem 0.8rem; font-size: 0.8rem; font-weight: 700; color: #cbd5e1; transition: all 140ms ease;
    }
    .crm-flow__seg button:hover { color: #fff; }
    .crm-flow__seg button.is-on {
        background: #ffffff; color: #0f172a; box-shadow: 0 2px 6px rgba(15, 23, 42, 0.2);
    }

    /* Flow List Grid Cards */
    .crm-flow__cards { display: grid; grid-template-columns: 1fr; gap: 1rem; }
    @media (min-width: 860px) { .crm-flow__cards { grid-template-columns: 1fr 1fr; } }
    .crm-flow__card {
        display: flex; flex-direction: column; align-items: stretch; gap: 0.9rem;
        min-height: 11.5rem; padding: 1.2rem 1.25rem 1.05rem; text-align: left;
        border: 1px solid #d5dde7; border-radius: 1.05rem; background: #fff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04); cursor: pointer; font: inherit; color: inherit;
        transition: transform 150ms ease, border-color 150ms ease, box-shadow 150ms ease;
    }
    .crm-flow__card:hover {
        border-color: #f59e0b; transform: translateY(-1px);
        box-shadow: 0 12px 26px -10px rgba(15, 23, 42, 0.12);
    }
    .crm-flow__mark {
        display: inline-flex; align-items: center; justify-content: center;
        width: 2.4rem; height: 2.4rem; border-radius: 0.75rem;
        background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
        color: #92400e; font-size: 0.8rem; font-weight: 800; letter-spacing: 0.02em;
    }
    .crm-flow__name { margin: 0; font-size: 1.08rem; font-weight: 750; color: #0f172a; letter-spacing: -0.015em; }
    .crm-flow__kicker {
        margin: 0 0 0.35rem; font-size: 0.72rem; font-weight: 750;
        text-transform: uppercase; letter-spacing: 0.06em; color: #d97706;
    }
    .crm-flow__sheet {
        border: 1px solid #d5dde7; border-radius: 1.05rem; background: #fff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04); overflow: hidden;
    }

    /* Pills & Trigger Chips */
    .crm-flow__chip, .crm-flow__pill {
        display: inline-flex; align-items: center; border-radius: 999px; padding: 0.2rem 0.65rem;
        font-size: 0.74rem; font-weight: 750;
    }
    .crm-flow__chip {
        background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.76rem;
    }
    .crm-flow__pill--live { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
    .crm-flow__pill--off, .crm-flow__pill--wait { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
    .crm-flow__pill--live::before, .crm-flow__pill--off::before {
        content: ""; width: 0.45rem; height: 0.45rem; margin-right: 0.4rem; border-radius: 50%; background: currentColor;
    }

    .crm-flow__count { font-size: 0.82rem; color: #64748b; }
    .crm-flow__count strong { color: #0f172a; font-size: 0.98rem; font-weight: 800; margin-right: 0.2rem; }
    .crm-flow__go {
        font-size: 0.8rem; font-weight: 750; color: #b45309;
        border: 1px solid #fcd34d; border-radius: 999px; background: #fffbeb; padding: 0.25rem 0.75rem;
        transition: all 140ms ease;
    }
    .crm-flow__card:hover .crm-flow__go { background: #f59e0b; border-color: #f59e0b; color: #fff; }

    /* Buttons */
    .crm-flow__btn, .crm-flow__quiet, .crm-flow__back, .crm-flow__ghost {
        border: 0; cursor: pointer; font: inherit; transition: all 140ms ease;
    }
    .crm-flow__btn {
        display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem;
        border-radius: 0.75rem; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
        color: #fff; padding: 0.55rem 1.05rem; font-size: 0.85rem; font-weight: 750;
        box-shadow: 0 2px 6px rgba(217, 119, 6, 0.28);
    }
    .crm-flow__btn:hover { filter: brightness(1.04); box-shadow: 0 4px 12px rgba(217, 119, 6, 0.34); }
    .crm-flow__btn:disabled { opacity: 0.6; cursor: default; }

    .crm-flow__back {
        display: inline-flex; align-items: center; gap: 0.4rem; align-self: flex-start;
        border: 1px solid #cbd5e1; border-radius: 999px; background: #fff; color: #334155;
        font-size: 0.8rem; font-weight: 700; padding: 0.38rem 0.85rem;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    .crm-flow__back:hover { border-color: #f59e0b; color: #0f172a; background: #fffbeb; }

    .crm-flow__ghost {
        display: inline-flex; align-items: center; justify-content: center; gap: 0.35rem;
        border: 1px solid #cbd5e1; border-radius: 0.7rem; background: #fff; color: #1e293b;
        padding: 0.46rem 0.85rem; font-size: 0.82rem; font-weight: 700;
    }
    .crm-flow__ghost:hover { border-color: #f59e0b; background: #fffbeb; color: #0f172a; }

    .crm-flow__danger {
        display: inline-flex; align-items: center; justify-content: center; gap: 0.35rem;
        border: 1px solid #fecaca; border-radius: 0.7rem; background: #fff; color: #dc2626;
        padding: 0.44rem 0.8rem; cursor: pointer; font: inherit; font-size: 0.8rem; font-weight: 700;
        transition: all 140ms ease;
    }
    .crm-flow__danger:hover { background: #fef2f2; border-color: #fca5a5; }

    /* Editor Top Action Bar & Active Path Breadcrumb */
    .crm-flow__topbar {
        display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;
        padding: 0.75rem 1rem; border: 1px solid #d5dde7; border-radius: 1rem; background: #fff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .crm-flow__topbar-left { display: flex; flex-wrap: wrap; align-items: center; gap: 0.65rem; min-width: 0; }
    .crm-flow__topbar-title { margin: 0; font-size: 0.98rem; font-weight: 800; color: #0f172a; }

    .crm-flow__crumbs {
        display: flex; flex-wrap: wrap; align-items: center; gap: 0.35rem;
        padding: 0.55rem 0.85rem; border: 1px solid #e2e8f0; border-radius: 0.85rem;
        background: #f8fafc; font-size: 0.76rem; color: #64748b;
    }
    .crm-flow__crumb-label { font-weight: 750; text-transform: uppercase; letter-spacing: 0.05em; color: #94a3b8; margin-right: 0.25rem; }
    .crm-flow__crumb-sep { color: #cbd5e1; font-weight: 700; }
    .crm-flow__crumb-btn {
        border: 0; background: #fff; border: 1px solid #e2e8f0; border-radius: 999px;
        padding: 0.16rem 0.6rem; font: inherit; font-size: 0.75rem; font-weight: 700;
        color: #334155; cursor: pointer; transition: all 130ms ease;
    }
    .crm-flow__crumb-btn:hover { border-color: #f59e0b; color: #0f172a; }
    .crm-flow__crumb-btn.is-current {
        background: #fffbeb; border-color: #fcd34d; color: #b45309; cursor: default;
    }

    /* Detail & Form Fields */
    .crm-flow__detail { padding: 1.25rem 1.35rem; gap: 1rem; align-items: flex-start; }
    .crm-flow__note { margin: 0.45rem 0 0; display: flex; flex-wrap: wrap; align-items: center; gap: 0.45rem; font-size: 0.86rem; color: #475569; }
    .crm-flow__editor { padding: 0 1.35rem 1.35rem; border-top: 1px solid #e2e8f0; }
    .crm-flow__grid { display: grid; gap: 0.9rem; grid-template-columns: 1fr; margin-top: 1rem; }
    @media (min-width: 720px) { .crm-flow__grid { grid-template-columns: 1fr 1fr; } }

    .crm-flow__label {
        display: block; margin-bottom: 0.3rem; font-size: 0.76rem; font-weight: 750; color: #475569;
    }
    .crm-flow__field {
        border: 1px solid #cbd5e1; border-radius: 0.7rem; background: #f8fafc; color: #0f172a;
        padding: 0.56rem 0.78rem; font: inherit; font-size: 0.88rem; width: 100%;
        transition: border-color 140ms ease, background-color 140ms ease, box-shadow 140ms ease;
    }
    .crm-flow__field:hover { border-color: #94a3b8; background: #fff; }
    .crm-flow__field:focus {
        outline: none; background: #fff; border-color: #d97706;
        box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.2);
    }
    .crm-flow__check {
        display: inline-flex; align-items: center; gap: 0.5rem; margin-top: 0.7rem;
        font-size: 0.84rem; font-weight: 600; color: #334155; cursor: pointer;
    }
    .crm-flow__check input { width: 1rem; height: 1rem; accent-color: #d97706; border-radius: 0.25rem; }
    .crm-flow__locked { margin: 0.5rem 0 0; font-size: 0.78rem; line-height: 1.45; color: #64748b; }
    .crm-flow__empty { margin: 0; padding: 2rem 1.25rem; text-align: center; font-size: 0.9rem; color: #64748b; }

    /* Branch Tree Preview Chips on Cards */
    .crm-flow__asks { display: block; margin-top: 0.35rem; font-size: 0.84rem; line-height: 1.45; color: #64748b; }
    .crm-flow__tree { display: flex; flex-direction: column; gap: 0.4rem; }
    .crm-flow__branch {
        display: flex; flex-wrap: wrap; align-items: baseline; gap: 0.2rem 0.5rem;
        padding: 0.48rem 0.72rem; border-radius: 0.75rem; background: #f8fafc; border: 1px solid #e2e8f0;
    }
    .crm-flow__branch-name { font-size: 0.82rem; font-weight: 750; color: #0369a1; }
    .crm-flow__branch-next { font-size: 0.78rem; line-height: 1.35; color: #475569; }
    .crm-flow__branch-next::before { content: "→ "; color: #d97706; font-weight: 800; }
    .crm-flow__card .crm-flow__stat { margin-top: auto; padding-top: 0.75rem; border-top: 1px solid #e2e8f0; }

    /* File Upload Dropboxes */
    .crm-map__files { margin-top: 0.25rem; }
    .crm-map__filebox {
        display: flex; flex-direction: column; gap: 0.45rem;
        padding: 0.7rem 0.8rem; border: 1px dashed #cbd5e1; border-radius: 0.8rem; background: #f8fafc;
        transition: border-color 140ms ease, background-color 140ms ease;
    }
    .crm-map__filebox:hover { border-color: #f59e0b; background: #fffbeb; }
    .crm-map__filebox.has-file { border-style: solid; border-color: #86efac; background: #f0fdf4; }
    .crm-map__filehead { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; }
    .crm-map__filebadge {
        display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.78rem; font-weight: 700;
        color: #166534; word-break: break-all;
    }
    .crm-map__fileinput {
        font-size: 0.78rem; color: #475569; width: 100%;
    }
    .crm-map__fileinput::file-selector-button {
        margin-right: 0.65rem; border: 1px solid #cbd5e1; border-radius: 0.55rem; background: #fff;
        padding: 0.32rem 0.65rem; font-size: 0.75rem; font-weight: 700; color: #1e293b; cursor: pointer;
        transition: all 140ms ease;
    }
    .crm-map__fileinput::file-selector-button:hover { border-color: #f59e0b; background: #fffbeb; }

    /* Two-Column Workspace (Builder Left, Sticky Realistic Phone Preview Right) */
    .crm-flow__work { display: grid; gap: 1.25rem; grid-template-columns: 1fr; align-items: start; }
    @media (min-width: 1120px) { .crm-flow__work { grid-template-columns: minmax(0, 1fr) 340px; } }
    .crm-flow__preview { position: static; }
    @media (min-width: 1120px) { .crm-flow__preview { position: sticky; top: 4.5rem; } }

    /* Step Cards & Flow Connectors */
    .crm-map { display: flex; flex-direction: column; gap: 0; }
    .crm-flow__step {
        display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 0.85rem;
        padding: 1rem 1.15rem; border: 1px solid #d5dde7; border-radius: 1rem; background: #fff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .crm-flow__step-no {
        display: inline-flex; align-items: center; justify-content: center;
        width: 1.85rem; height: 1.85rem; border-radius: 999px;
        background: #0f172a; color: #fbbf24; font-size: 0.8rem; font-weight: 800;
    }
    .crm-flow__step h3 { margin: 0 0 0.6rem; font-size: 0.95rem; font-weight: 800; color: #0f172a; }
    .crm-flow__step p { margin: 0.45rem 0 0; font-size: 0.8rem; line-height: 1.45; color: #64748b; }

    .crm-map__pair { display: grid; gap: 0.75rem; grid-template-columns: 1fr; }
    @media (min-width: 720px) { .crm-map__pair { grid-template-columns: 1fr 1fr; } }

    .crm-map__line {
        position: relative; display: flex; justify-content: center; padding: 0.65rem 0;
    }
    .crm-map__line::before {
        content: ""; position: absolute; top: 0; bottom: 0; left: 50%; width: 2px;
        background: #fcd34d; transform: translateX(-50%);
    }
    .crm-map__line span {
        position: relative; z-index: 1; padding: 0.2rem 0.75rem;
        border: 1px solid #fcd34d; border-radius: 999px;
        background: #fffbeb; color: #b45309; font-size: 0.72rem; font-weight: 800; letter-spacing: 0.02em;
    }

    /* Button Branch Accordions */
    .crm-map__paths { display: flex; flex-direction: column; gap: 0.6rem; }
    .crm-map__path {
        display: flex; flex-direction: column; gap: 0; padding: 0.75rem 0.95rem;
        border: 1px solid #d5dde7; border-radius: 0.95rem; background: #fff;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03); transition: border-color 140ms ease, box-shadow 140ms ease;
    }
    .crm-map__path:hover { border-color: #94a3b8; }
    .crm-map__path.is-on {
        border-color: #f59e0b; border-left: 4px solid #d97706;
        box-shadow: 0 6px 20px -10px rgba(217, 119, 6, 0.25), 0 0 0 3px rgba(245, 158, 11, 0.14);
    }

    /* Nested Tree Levels */
    .crm-map__nest {
        display: flex; flex-direction: column; gap: 0.5rem;
        margin-top: 0.5rem; margin-left: 0.35rem; padding-left: 0.85rem;
        border-left: 2px solid #cbd5e1;
    }
    .crm-map__nest .crm-map__path {
        padding: 0.65rem 0.8rem; border-radius: 0.85rem; background: #f8fafc; box-shadow: none;
    }
    .crm-map__nest .crm-map__path.is-on {
        background: #fff; border-color: #0284c7; border-left: 3px solid #0284c7;
        box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.12);
    }

    .crm-map__acc {
        display: flex; width: 100%; align-items: center; gap: 0.7rem;
        border: 0; background: transparent; padding: 0.15rem 0; cursor: pointer; text-align: left; font: inherit;
    }
    .crm-map__no {
        display: inline-flex; align-items: center; justify-content: center; flex: none;
        min-width: 1.65rem; height: 1.65rem; padding: 0 0.35rem; border-radius: 999px;
        background: #fffbeb; border: 1px solid #fde68a; color: #b45309;
        font-size: 0.72rem; font-weight: 800;
    }
    .crm-map__nest .crm-map__no { background: #e0f2fe; border-color: #bae6fd; color: #0369a1; }
    .crm-map__acc-copy { flex: 1; min-width: 0; }
    .crm-map__acc-top { display: flex; flex-wrap: wrap; align-items: center; gap: 0.45rem; }
    .crm-map__acc strong { font-size: 0.92rem; font-weight: 750; color: #0f172a; }
    .crm-map__acc small { display: block; margin-top: 0.2rem; color: #64748b; font-size: 0.78rem; line-height: 1.35; }
    .crm-map__acc em {
        flex: none; font-style: normal; font-size: 0.74rem; font-weight: 750; color: #b45309;
        border: 1px solid #fcd34d; border-radius: 999px; background: #fffbeb; padding: 0.22rem 0.65rem;
        transition: all 130ms ease;
    }
    .crm-map__path.is-on > .crm-map__acc em { background: #f59e0b; border-color: #f59e0b; color: #fff; }
    .crm-map__nest .crm-map__path.is-on > .crm-map__acc em { background: #0284c7; border-color: #0284c7; color: #fff; }

    /* Action Type Badges */
    .crm-map__kind {
        display: inline-flex; align-items: center; border-radius: 999px; padding: 0.12rem 0.5rem;
        font-size: 0.68rem; font-weight: 800; letter-spacing: 0.02em;
    }
    .crm-map__kind--menu { background: #e0f2fe; color: #0369a1; }
    .crm-map__kind--questions { background: #fef3c7; color: #92400e; }
    .crm-map__kind--handoff { background: #dcfce7; color: #166534; }

    .crm-map__body { display: flex; flex-direction: column; gap: 0.75rem; margin-top: 0.75rem; padding-top: 0.85rem; border-top: 1px solid #e2e8f0; }
    .crm-map__then {
        margin: 0.2rem 0 0 0.2rem; padding-left: 0.65rem; border-left: 2px solid #f59e0b;
        color: #b45309; font-size: 0.72rem; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase;
    }
    .crm-map__add { display: flex; align-items: center; flex-wrap: wrap; gap: 0.5rem; margin: 0.45rem 0 0.1rem; }
    .crm-map__limit { margin: 0.4rem 0 0.1rem; color: #64748b; font-size: 0.78rem; line-height: 1.4; }
    .crm-map__stack { display: block; margin-top: 0.35rem; }

    /* Question Cards */
    .crm-flow__question {
        padding: 0.85rem 0.95rem; border: 1px solid #cbd5e1; border-radius: 0.85rem; background: #f8fafc;
    }
    .crm-map__qhead { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.55rem; }
    .crm-map__qhead strong {
        display: inline-flex; align-items: center; gap: 0.35rem;
        font-size: 0.76rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.04em; color: #334155;
    }
    .crm-map__qtools { display: flex; flex-wrap: wrap; gap: 0.65rem; }
    .crm-flow__row {
        display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 0.5rem;
        margin-top: 0.35rem; padding-top: 0.65rem; border-top: 1px dashed #e2e8f0;
    }
    .crm-flow__mini {
        border: 0; background: transparent; color: #dc2626; cursor: pointer; font: inherit;
        font-size: 0.78rem; font-weight: 700; padding: 0.2rem 0.45rem; border-radius: 0.45rem;
    }
    .crm-flow__mini:hover { background: #fef2f2; color: #b91c1c; }
    .crm-flow__mini:disabled { opacity: 0.35; cursor: default; background: transparent; color: #94a3b8; }

    .crm-map__end {
        padding: 0.7rem 0.85rem; border-radius: 0.8rem; border: 1px solid #bbf7d0;
        background: #f0fdf4; color: #166534; font-size: 0.84rem; font-weight: 600; line-height: 1.45;
    }
    .crm-flow__savebar {
        margin-top: 0.85rem; padding: 0.85rem 1rem;
        border: 1px solid #d5dde7; border-radius: 1rem; background: #fff;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
    }

    /* Realistic WhatsApp Phone Preview */
    .crm-wa {
        border-radius: 1.5rem; overflow: hidden; background: #efeae2;
        border: 4px solid #0f172a; box-shadow: 0 18px 36px -14px rgba(15, 23, 42, 0.25);
    }
    .crm-wa__top {
        display: flex; align-items: center; gap: 0.65rem; padding: 0.75rem 0.9rem;
        background: linear-gradient(135deg, #075e54 0%, #0b7266 100%); color: #fff;
    }
    .crm-wa__dot {
        display: inline-flex; align-items: center; justify-content: center;
        width: 2.1rem; height: 2.1rem; border-radius: 999px;
        background: rgba(255, 255, 255, 0.18); color: #fff; font-size: 0.76rem; font-weight: 800; flex: none;
    }
    .crm-wa__top strong { display: block; font-size: 0.9rem; font-weight: 750; line-height: 1.2; }
    .crm-wa__top small { display: block; font-size: 0.72rem; color: #ccfbf1; }
    .crm-wa__chat {
        display: flex; flex-direction: column; gap: 0.42rem; min-height: 17.5rem; max-height: 27rem;
        overflow-y: auto; padding: 0.8rem 0.65rem;
        background-image: radial-gradient(rgba(15, 23, 42, 0.07) 0.8px, transparent 0.8px);
        background-size: 14px 14px;
    }
    .crm-wa__msg {
        max-width: 88%; margin: 0; padding: 0.5rem 0.72rem; border-radius: 0.75rem;
        font-size: 0.82rem; line-height: 1.42; white-space: pre-wrap; color: #111b21;
        box-shadow: 0 1px 1.5px rgba(15, 23, 42, 0.08);
    }
    .crm-wa__msg--parent { align-self: flex-end; background: #d9fdd3; border-bottom-right-radius: 0.2rem; }
    .crm-wa__msg--school { align-self: flex-start; background: #fff; border-bottom-left-radius: 0.2rem; }
    .crm-wa__msg--media {
        background: #f8fafc; border: 1px solid #e2e8f0; color: #0f172a; font-weight: 650; font-size: 0.78rem;
    }
    .crm-wa__block { align-self: flex-start; width: min(100%, 16.5rem); }
    .crm-wa__block .crm-wa__msg { max-width: 100%; }
    .crm-wa__taps {
        display: flex; flex-direction: column; margin-top: 0.22rem; overflow: hidden;
        border: 1px solid #e2e8f0; border-radius: 0.75rem; background: #fff;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06);
    }
    .crm-wa__taps button {
        border: 0; border-top: 1px solid #f1f5f9; background: #fff; color: #0284c7;
        cursor: pointer; font: inherit; font-size: 0.82rem; font-weight: 700;
        padding: 0.52rem 0.65rem; text-align: center; transition: background-color 120ms ease;
    }
    .crm-wa__taps button:first-child { border-top: 0; }
    .crm-wa__taps button:hover { background: #f0f9ff; }
    .crm-wa__taps button.is-on { background: #e0f2fe; color: #0369a1; }
    .crm-wa__taps--quiet button { cursor: default; color: #0284c7; }
    .crm-wa__hint {
        margin: 0; padding: 0.6rem 0.8rem 0.72rem; background: #f8fafc;
        border-top: 1px solid #e2e8f0; color: #475569; font-size: 0.75rem; font-weight: 600; line-height: 1.4;
    }

    /* Office Outcome Summary Card */
    .crm-flow__lead {
        margin-top: 0.9rem; padding: 0.95rem 1.05rem; border: 1px solid #d5dde7;
        border-radius: 1rem; background: #fff; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .crm-flow__lead h3 {
        margin: 0 0 0.4rem; font-size: 0.88rem; font-weight: 800; color: #0f172a;
        display: flex; align-items: center; gap: 0.4rem;
    }
    .crm-flow__lead p, .crm-flow__lead li { margin: 0; font-size: 0.82rem; line-height: 1.45; color: #475569; }
    .crm-flow__lead ul {
        display: flex; flex-wrap: wrap; gap: 0.35rem; list-style: none; margin: 0.45rem 0 0; padding: 0;
    }
    .crm-flow__lead li {
        padding: 0.18rem 0.55rem; border-radius: 999px; background: #ecfdf5; border: 1px solid #a7f3d0;
        color: #065f46; font-size: 0.74rem; font-weight: 700;
    }

    /* Replies & Send Helpers */
    .crm-flow__person {
        display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 0.75rem; align-items: start;
        padding: 0.9rem 1.2rem; border-top: 1px solid #e2e8f0;
    }
    .crm-flow__avatar {
        display: inline-flex; align-items: center; justify-content: center;
        width: 2.1rem; height: 2.1rem; border-radius: 50%; background: #f1f5f9; color: #334155;
        font-size: 0.78rem; font-weight: 750;
    }
    .crm-flow__when { font-size: 0.76rem; color: #64748b; white-space: nowrap; padding-top: 0.15rem; }
    .crm-flow__answers { margin: 0.28rem 0 0; font-size: 0.84rem; line-height: 1.45; color: #334155; }
    .crm-flow__link { color: #0f172a; font-weight: 700; text-decoration: none; }
    .crm-flow__link:hover { color: #d97706; }
    .crm-flow__send {
        display: flex; flex-wrap: wrap; gap: 0.65rem; align-items: center;
        padding: 0.9rem 1.2rem; border-top: 1px solid #e2e8f0; background: #f8fafc;
    }
    .crm-flow__pick {
        border: 1px solid #cbd5e1; border-radius: 0.7rem; background: #fff; color: #0f172a;
        padding: 0.5rem 0.75rem; font: inherit; font-size: 0.88rem; min-width: 14rem; flex: 1 1 14rem;
    }
    .crm-flow__search { display: block; width: min(100%, 16rem); }

    @media (max-width: 640px) {
        .crm-flow__person { grid-template-columns: auto minmax(0, 1fr); }
        .crm-flow__when { grid-column: 2; padding-top: 0; }
        .crm-flow__hero { padding: 1rem; }
        .crm-flow__step { padding: 0.85rem; gap: 0.65rem; }
        .crm-flow__field { font-size: 16px; }
        .crm-flow__topbar { padding: 0.75rem 0.85rem; }
        .crm-flow__topbar .crm-flow__actions { width: 100%; }
        .crm-flow__topbar .crm-flow__actions button { flex: 1 1 0; }
        .crm-map__nest { margin-left: 0.1rem; padding-left: 0.55rem; }
        .crm-map__path { padding: 0.65rem 0.7rem; }
        .crm-flow__savebar { flex-direction: column; align-items: stretch; }
        .crm-flow__savebar button { width: 100%; }
        .crm-wa { border-width: 3px; }
    }
</style>

@php
    $cards = $cards ?? [];
    $filter = $listFilter ?? 'all';
    $open = collect($cards)->firstWhere('key', $openKey ?? '');
    $visible = array_values(array_filter($cards, function (array $card) use ($filter): bool {
        if ($filter === 'on') {
            return (bool) ($card['on'] ?? false);
        }
        if ($filter === 'off') {
            return ! ($card['on'] ?? false);
        }

        return true;
    }));
    $pill = function (string $state): string {
        return $state === 'Live' ? 'crm-flow__pill--live' : ($state === 'Off' ? 'crm-flow__pill--off' : 'crm-flow__pill--wait');
    };
    $mark = function (string $name): string {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = mb_strtoupper(mb_substr((string) ($parts[0] ?? 'F'), 0, 1).mb_substr((string) ($parts[1] ?? ''), 0, 1));

        return $letters !== '' ? $letters : 'F';
    };
    $questions = $questions ?? [];
    $answerTypes = [
        'short_text' => 'Short answer',
        'note' => 'Longer note',
        'date' => 'A date',
        'choices' => 'They pick one',
        'course_list' => 'They pick a course',
    ];
    $pathFor = [];
    foreach ($questions as $index => $question) {
        $options = ['' => 'Ask this every time'];
        $own = trim((string) ($question['label'] ?? ''));
        foreach ($questions as $other) {
            if (($other['field_type'] ?? '') !== 'choices') {
                continue;
            }
            $otherLabel = trim((string) ($other['label'] ?? ''));
            if ($otherLabel === '' || $otherLabel === $own) {
                continue;
            }
            $lines = preg_split('/\r\n|\r|\n/', (string) ($other['choices'] ?? '')) ?: [];
            foreach ($lines as $choiceIndex => $choice) {
                $choice = trim((string) $choice);
                if ($choice === '') {
                    continue;
                }
                $options[$otherLabel.'|c'.$choiceIndex] = 'Only if '.$otherLabel.' is '.$choice;
            }
        }
        $pathFor[$index] = $options;
    }
@endphp

<div class="crm-flow">
    @if ($showChatBuilder ?? false)
        @include('filament.pages.partials.whatsapp-chat-path-builder')
    @elseif ($showBuilder ?? false)
        <div class="crm-flow__topbar">
            <div class="crm-flow__topbar-left">
                <button type="button" wire:click="builderBack" class="crm-flow__back">← Back</button>
                <h2 class="crm-flow__topbar-title">{{ trim((string) ($flowName ?? '')) !== '' ? $flowName : 'New flow' }}</h2>
                @if (trim((string) ($flowWord ?? '')) !== '')
                    <span class="crm-flow__chip">{{ $flowWord }}</span>
                @endif
            </div>
            <div class="crm-flow__actions">
                <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="crm-flow__ghost">
                    <span wire:loading.remove wire:target="save">Save here only</span>
                    <span wire:loading wire:target="save">Saving…</span>
                </button>
                <button type="button" wire:click="publish" wire:loading.attr="disabled" wire:target="publish" class="crm-flow__btn">
                    <span wire:loading.remove wire:target="publish">Put this on WhatsApp</span>
                    <span wire:loading wire:target="publish">Sending to WhatsApp…</span>
                </button>
            </div>
        </div>
        <div class="crm-flow__work">
            <div class="crm-map">
                <section class="crm-flow__step">
                    <span class="crm-flow__step-no">1</span>
                    <div>
                        <h3>The word the parent types</h3>
                        <div class="crm-map__pair">
                            <label>
                                <span class="crm-flow__label">Word</span>
                                <input type="text" wire:model.live.debounce.300ms="flowWord" maxlength="20" placeholder="admission" class="crm-flow__field" />
                            </label>
                            <label>
                                <span class="crm-flow__label">Name for your team</span>
                                <input type="text" wire:model.live.debounce.300ms="flowName" maxlength="80" placeholder="Admission enquiry" class="crm-flow__field" />
                            </label>
                        </div>
                        <p class="crm-flow__locked">One word. Visit is already used. Parents do not see the team name.</p>
                    </div>
                </section>
                <div class="crm-map__line"><span>They tap one button</span></div>
                <section class="crm-flow__step">
                    <span class="crm-flow__step-no">2</span>
                    <div>
                        <h3>The button</h3>
                        <label>
                            <span class="crm-flow__label">Text on the button, up to 20 letters</span>
                            <input type="text" wire:model.live.debounce.300ms="flowButton" maxlength="20" placeholder="Open" class="crm-flow__field" />
                        </label>
                    </div>
                </section>
                <div class="crm-map__line"><span>Then they answer</span></div>
                <div class="crm-map__paths">
                    @foreach ($questions as $index => $question)
                        <section class="crm-map__path" wire:key="q-{{ $question['key'] ?? $index }}">
                            <div class="crm-map__qhead">
                                <strong>Question {{ $index + 1 }}</strong>
                                <span class="crm-map__qtools">
                                    <button type="button" class="crm-flow__mini" wire:click="moveQuestion({{ $index }}, -1)" @disabled($index === 0)>Move up</button>
                                    <button type="button" class="crm-flow__mini" wire:click="moveQuestion({{ $index }}, 1)" @disabled($index === count($questions) - 1)>Move down</button>
                                    @if (count($questions) > 1)
                                        <button type="button" class="crm-flow__mini" wire:click="removeQuestion({{ $index }})">Remove</button>
                                    @endif
                                </span>
                            </div>
                            <div class="crm-map__pair">
                                <label>
                                    <span class="crm-flow__label">What you ask</span>
                                    <input type="text" wire:model.live.debounce.300ms="flowQuestions.{{ $index }}.label" maxlength="80" placeholder="Your name" class="crm-flow__field" />
                                </label>
                                <label>
                                    <span class="crm-flow__label">How they answer</span>
                                    <select wire:model.live="flowQuestions.{{ $index }}.field_type" class="crm-flow__field">
                                        @foreach ($answerTypes as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            </div>
                            @if (($question['field_type'] ?? '') === 'choices')
                                <label class="crm-map__stack">
                                    <span class="crm-flow__label">Options, one on each line</span>
                                    <textarea wire:model.live.debounce.300ms="flowQuestions.{{ $index }}.choices" rows="3" class="crm-flow__field" placeholder="Class 8&#10;Class 9"></textarea>
                                </label>
                            @endif
                            @if (count($pathFor[$index] ?? []) > 1)
                                <label class="crm-map__stack">
                                    <span class="crm-flow__label">When to ask it</span>
                                    <select wire:model.live="flowQuestions.{{ $index }}.show_when" class="crm-flow__field">
                                        @foreach ($pathFor[$index] as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                            <label class="crm-flow__check">
                                <input type="checkbox" wire:model.live="flowQuestions.{{ $index }}.is_required" />
                                They must answer this
                            </label>
                        </section>
                    @endforeach
                </div>
                @if (count($questions) < 8)
                    <div class="crm-map__add">
                        <button type="button" wire:click="addQuestion" class="crm-flow__ghost">Add the next question</button>
                        <span class="crm-flow__count">{{ count($questions) }} of 8</span>
                    </div>
                @else
                    <p class="crm-map__limit">A form can have 8 questions. Remove one to add another.</p>
                @endif
                <div class="crm-flow__actions crm-flow__savebar">
                    <button type="button" wire:click="publish" wire:loading.attr="disabled" wire:target="publish" class="crm-flow__btn">
                        <span wire:loading.remove wire:target="publish">Put this on WhatsApp</span>
                        <span wire:loading wire:target="publish">Sending to WhatsApp…</span>
                    </button>
                    <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="crm-flow__ghost">
                        <span wire:loading.remove wire:target="save">Save here only</span>
                        <span wire:loading wire:target="save">Saving…</span>
                    </button>
                </div>
                <p class="crm-flow__locked">Save here only keeps the flow in the CRM. The parent can open it after you put it on WhatsApp.</p>
            </div>
            <aside class="crm-flow__preview">
                <div class="crm-wa">
                    <div class="crm-wa__top">
                        <span class="crm-wa__dot">S</span>
                        <div>
                            <strong>School</strong>
                            <small>What the parent sees</small>
                        </div>
                    </div>
                    <div class="crm-wa__chat">
                        <p class="crm-wa__msg crm-wa__msg--parent">{{ trim((string) ($flowWord ?? '')) !== '' ? $flowWord : 'their word' }}</p>
                        <div class="crm-wa__block">
                            <div class="crm-wa__taps crm-wa__taps--quiet">
                                <button type="button" tabindex="-1">{{ trim((string) ($flowButton ?? '')) !== '' ? $flowButton : 'Open' }}</button>
                            </div>
                        </div>
                        @foreach ($questions as $question)
                            @php
                                $ask = trim((string) ($question['label'] ?? ''));
                                $choiceLines = [];
                                if (($question['field_type'] ?? '') === 'choices') {
                                    $choiceLines = array_values(array_filter(array_map(
                                        static fn (string $line): string => trim($line),
                                        preg_split('/\r\n|\r|\n/', (string) ($question['choices'] ?? '')) ?: [],
                                    )));
                                }
                            @endphp
                            <p class="crm-wa__msg crm-wa__msg--school">{{ $ask !== '' ? $ask : 'Question' }}</p>
                            @if ($choiceLines !== [])
                                <div class="crm-wa__block">
                                    <div class="crm-wa__taps crm-wa__taps--quiet">
                                        @foreach (array_slice($choiceLines, 0, 3) as $choice)
                                            <button type="button" tabindex="-1">{{ $choice }}</button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                    <p class="crm-wa__hint">Questions open in this order after the tap.</p>
                </div>
            </aside>
        </div>
    @elseif ($open)
        <button type="button" wire:click="backToFlows" class="crm-flow__back">← All flows</button>
        <section class="crm-flow__sheet">
            <div class="crm-flow__detail">
                <div>
                    <p class="crm-flow__kicker">Parent types {{ $open['word'] }}</p>
                    <h2 class="crm-flow__name">{{ $open['name'] }}</h2>
                    <p class="crm-flow__note">
                        <span class="crm-flow__pill {{ $pill($open['state']) }}">{{ $open['state'] }}</span>
                        <span>{{ $open['questions'] ?? 0 }} {{ ($open['questions'] ?? 0) === 1 ? 'question' : 'questions' }}</span>
                        <span>{{ $open['count'] }} {{ $open['count'] === 1 ? 'reply' : 'replies' }}</span>
                    </p>
                    @if (($open['tree'] ?? []) !== [])
                        <div class="crm-flow__tree" style="margin-top: 0.7rem;">
                            @foreach ($open['tree'] as $branch)
                                <div class="crm-flow__branch">
                                    <span class="crm-flow__branch-name">{{ $branch['title'] }}</span>
                                    @if (($branch['children'] ?? []) !== [])
                                        <span class="crm-flow__branch-next">{{ implode(' · ', $branch['children']) }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="crm-flow__asks">{{ $open['asks'] ?? '' }}</p>
                    @endif
                </div>
                <div class="crm-flow__actions">
                    @if ($open['kind'] === 'visit')
                        <button type="button" wire:click="editVisit" class="crm-flow__ghost">Edit</button>
                        @if ($open['on'])
                            <button type="button" wire:click="setVisitEnabled(false)" class="crm-flow__ghost">Turn off</button>
                        @else
                            <button type="button" wire:click="setVisitEnabled(true)" class="crm-flow__ghost">Turn on</button>
                        @endif
                    @else
                        <button type="button" wire:click="editFlow({{ (int) $open['id'] }})" class="crm-flow__ghost">Edit</button>
                        @if ($open['on'])
                            <button type="button" wire:click="setFlowEnabled({{ (int) $open['id'] }}, false)" class="crm-flow__ghost">Turn off</button>
                        @else
                            <button type="button" wire:click="setFlowEnabled({{ (int) $open['id'] }}, true)" class="crm-flow__ghost">Turn on</button>
                        @endif
                        @if ((int) $open['count'] === 0)
                            <button type="button" wire:click="deleteFlow({{ (int) $open['id'] }})" wire:confirm="Delete this flow? Its word can be used on a new flow." class="crm-flow__danger">Delete</button>
                        @else
                            <button type="button" wire:click="clearFlowReplies({{ (int) $open['id'] }})" wire:confirm="Delete all {{ (int) $open['count'] }} {{ (int) $open['count'] === 1 ? 'reply' : 'replies' }} for this flow? After clearing replies, you can delete the flow." class="crm-flow__danger">Delete replies ({{ (int) $open['count'] }})</button>
                        @endif
                    @endif
                </div>
            </div>
            @if (($editingVisit ?? false) && $open['kind'] === 'visit')
                <div id="flow-editor" class="crm-flow__editor">
                    <p class="crm-flow__note">Change the words parents see. Course and visit date stay, because a booking needs both.</p>
                    <div class="crm-flow__grid">
                        <label>
                            <span class="crm-flow__label">Course question</span>
                            <input type="text" wire:model="visitCourseLabel" maxlength="30" class="crm-flow__field" />
                        </label>
                        <label>
                            <span class="crm-flow__label">Date question</span>
                            <input type="text" wire:model="visitDateLabel" maxlength="30" class="crm-flow__field" />
                        </label>
                        <label>
                            <span class="crm-flow__label">Note question</span>
                            <input type="text" wire:model="visitNoteLabel" maxlength="30" class="crm-flow__field" />
                        </label>
                        <label>
                            <span class="crm-flow__label">Button text</span>
                            <input type="text" wire:model="visitButton" maxlength="20" class="crm-flow__field" />
                        </label>
                    </div>
                    <label class="crm-flow__check">
                        <input type="checkbox" wire:model="visitNoteRequired" />
                        Note is required
                    </label>
                    <p class="crm-flow__locked">Word stays visit. These three questions stay.</p>
                    <div class="crm-flow__actions" style="margin-top: 1rem;">
                        <button type="button" wire:click="saveVisit" wire:loading.attr="disabled" wire:target="saveVisit" class="crm-flow__btn">
                            <span wire:loading.remove wire:target="saveVisit">Save and update WhatsApp</span>
                            <span wire:loading wire:target="saveVisit">Updating…</span>
                        </button>
                        <button type="button" wire:click="closeFlowEditor" class="crm-flow__ghost">Close</button>
                    </div>
                </div>
            @endif
        </section>
    @else
        <div x-data="{ openAiPrompt: false, copied: false }">
        <div class="crm-flow__hero">
            <div>
                <p class="crm-flow__hero-kicker">WhatsApp automated chats</p>
                <p class="crm-flow__intro">A parent types a word, taps a button, and the answers fill a lead.</p>
            </div>
            <div class="crm-flow__tools">
                <div class="crm-flow__seg" role="group" aria-label="Which flows">
                    <button type="button" wire:click="$set('listFilter', 'all')" class="{{ $filter === 'all' ? 'is-on' : '' }}">All</button>
                    <button type="button" wire:click="$set('listFilter', 'on')" class="{{ $filter === 'on' ? 'is-on' : '' }}">On</button>
                    <button type="button" wire:click="$set('listFilter', 'off')" class="{{ $filter === 'off' ? 'is-on' : '' }}">Off</button>
                </div>
                <button
                    type="button"
                    @click="openAiPrompt = true; copied = false"
                    style="border:1px solid rgba(255,255,255,0.28); background:rgba(255,255,255,0.12); color:#ffffff; border-radius:0.7rem; padding:0.55rem 0.9rem; font-size:0.8rem; font-weight:700; cursor:pointer; white-space:nowrap;"
                >
                    AI Flow Prompt
                </button>
                <button type="button" wire:click="startNewFlow" class="crm-flow__btn">+ New flow</button>
            </div>
        </div>
        @if ($visible === [])
            <section class="crm-flow__sheet">
                <p class="crm-flow__empty">No flows in this view.</p>
            </section>
        @else
            <div class="crm-flow__cards">
                @foreach ($visible as $card)
                    <button type="button" wire:click="openFlow('{{ $card['key'] }}')" class="crm-flow__card">
                        <span class="crm-flow__card-top">
                            <span class="crm-flow__mark">{{ $mark($card['name']) }}</span>
                            <span class="crm-flow__pill {{ $pill($card['state']) }}">{{ $card['state'] }}</span>
                        </span>
                        <span>
                            <span class="crm-flow__name">{{ $card['name'] }}</span>
                            <span class="crm-flow__note">Parent types <span class="crm-flow__chip">{{ $card['word'] }}</span></span>
                        </span>
                        @if (($card['tree'] ?? []) !== [])
                            <span class="crm-flow__tree">
                                @foreach ($card['tree'] as $branch)
                                    <span class="crm-flow__branch">
                                        <span class="crm-flow__branch-name">{{ $branch['title'] }}</span>
                                        @if (($branch['children'] ?? []) !== [])
                                            <span class="crm-flow__branch-next">{{ implode(' · ', $branch['children']) }}</span>
                                        @endif
                                    </span>
                                @endforeach
                            </span>
                        @else
                            <span class="crm-flow__asks">{{ $card['asks'] ?? '' }}</span>
                        @endif
                        <span class="crm-flow__stat">
                            <span class="crm-flow__count"><strong>{{ $card['questions'] ?? 0 }}</strong> {{ ($card['questions'] ?? 0) === 1 ? 'question' : 'questions' }} · <strong>{{ $card['count'] }}</strong> {{ $card['count'] === 1 ? 'reply' : 'replies' }}</span>
                            <span class="crm-flow__go">Open</span>
                        </span>
                    </button>
                @endforeach
            </div>
        @endif
        <div id="flow-editor"></div>
        <template x-if="openAiPrompt">
        <div
            style="position:fixed; inset:0; z-index:9999; display:flex; align-items:center; justify-content:center; background:rgba(15,23,42,0.55); padding:16px;"
            @click.self="openAiPrompt = false"
            @keydown.escape.window="openAiPrompt = false"
        >
            <div style="width:100%; max-width:640px; overflow:hidden; border-radius:16px; border:1px solid #e2e8f0; background:#ffffff; box-shadow:0 25px 50px -12px rgba(15,23,42,0.35);">
                <div style="display:flex; align-items:center; justify-content:space-between; border-bottom:1px solid #e2e8f0; background:#f8fafc; padding:14px 20px;">
                    <div>
                        <h3 style="margin:0; font-size:15px; font-weight:700; color:#0f172a;">AI Flow Builder Prompt (.txt)</h3>
                        <p style="margin:3px 0 0; font-size:12px; color:#475569;">Paste this into ChatGPT, Gemini, or any AI — it will ask what flow you want and design it to fit this CRM.</p>
                    </div>
                    <button type="button" @click="openAiPrompt = false" style="border:0; border-radius:8px; background:#e2e8f0; padding:4px 10px; font-size:12px; font-weight:700; color:#334155; cursor:pointer;">✕</button>
                </div>
                <div style="padding:16px 20px;">
                    <textarea
                        x-ref="aiPromptBox"
                        readonly
                        rows="15"
                        style="width:100%; border-radius:10px; border:1px solid #cbd5e1; background:#f8fafc; padding:12px; font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:11.5px; line-height:1.5; color:#0f172a; resize:vertical;"
                    >You are an expert WhatsApp Flow Architect for an Indian School & Coaching Institute CRM (IIT-JEE, NEET, Foundation, Boards, and K-12 School Admissions).

FIRST STEP (IMPORTANT - ALWAYS ASK BEFORE BUILDING):
Do NOT generate the flow yet. First, ask me these 4 quick questions in plain simple language:
1. Is this flow for a School (e.g. Nursery-12th Admission, Campus Visit, Fee Structure) or a Coaching Institute (e.g. IIT-JEE, NEET, Foundation, Scholarship Test, Dropper Batch)?
2. Which classes / batches / streams should be shown as options (e.g. Class 11, Class 12, Dropper, CBSE/ICSE)?
3. What should the bot collect or send? (e.g. Student Name, Mobile, Marks %, PDF Brochure, Campus Video, Google Maps Location Pin, or Counselor Handoff)
4. Do you want any smart If/Else routing (e.g. Marks >= 90% -> Toppers Scholarship Batch), Lead Stream tag, Counselor auto-assign, or Idle Drop-off Nudge?

Once I answer, design a complete, high-converting WhatsApp flow strictly following our CRM Flow Builder framework below:

=== CRM FLOW BUILDER FRAMEWORK RULES ===
1. STEP 1 - TRIGGER (When Parent Messages)
   - Flow Name: max 80 chars (e.g. "IIT-JEE Admission 2027").
   - Trigger Word/Phrase: max 80 chars (unique short code like "jee2027" or phrase).
   - "Or contains" Keywords: comma-separated words/phrases (max 500 chars, e.g. "iit jee, jee coaching, jee fees").
   - Auto-Welcome toggle: Yes/No (sends automatically to brand-new contacts on first message, 24h cooldown).

2. STEP 2 - WELCOME & OPTIONS
   - Welcome Message: max 500 chars (warm, clear greeting).
   - Fallback Message: max 300 chars (sent if parent types instead of tapping an option).
   - Options: 1 to 10 options. EVERY button label MUST be <= 20 characters (strict WhatsApp limit - verify character count!).
   - Format is automatic: 1-3 options = Reply Buttons; 4-10 options = Interactive List.

3. STEP 3 - BUTTON ACTIONS (choose 1 per option)
   A) Ask questions and save a lead (up to 20 questions per path):
      - Question Types: Short answer | Longer note | 10-digit mobile | Date | Buttons / List (up to 10 choices) | Course list
      - Required: Yes / No
      - CRM "Saves as" field: Student name | Mobile | Parent name | Class | School | City | Preferred visit date | Chat notes
      - Optional "If / Else Rules" (up to 5 rules per question):
        Operators: Number >=, Number <=, Number >, Number <, Equals (=), Contains text, Does not contain
        Action on match: Send custom reply OR Jump to another Flow (saves lead first, then replies/jumps)
        Example: If "Last Exam %" >= 90 -> Send "Congrats! You qualify for 75% Toppers Scholarship!"
   B) Open sub-buttons (Sub-Menu):
      - Menu message (max 500 chars) + up to 10 sub-buttons (each <= 20 chars).
      - Each sub-button can ask up to 20 questions or do Office handoff.
   C) Jump to another Flow:
      - Connects directly to another flow (e.g. "IIT-JEE" button jumps to "JEE Foundation 2027" flow).
   D) Office handoff:
      - Sends one final message (e.g. "Please wait, our senior counselor will reply shortly.") and notifies staff in WhatsApp Inbox.

4. ATTACHMENTS & LOCATION PIN (optional per button/sub-button)
   - Photo (JPG/PNG, max 5 MB), Video (MP4, max 16 MB), PDF Brochure (max 12 MB), Google Maps Pin (Place name, Address, Lat, Lng).

5. STEP 4 - LEAD SETTINGS & IDLE REMINDER
   - Thank-you message (max 300 chars)
   - Tag Lead Stream (e.g. JEE, NEET, Foundation, School Admission)
   - Auto-assign Counselor (specific staff member or Unassigned queue)
   - 1-time Drop-off Nudge if parent stops mid-flow: 15 mins / 30 mins / 1 hour / 2 hours + optional custom nudge message.

OUTPUT FORMAT:
Present the final flow clearly in Step 1 -> Step 2 -> Step 3 -> Step 4 order so I can copy-paste every field directly into the CRM Flow Builder. Double-check that EVERY button and sub-button title is <= 20 characters.</textarea>
                </div>
                <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; border-top:1px solid #e2e8f0; background:#f8fafc; padding:12px 20px;">
                    <span style="font-size:11px; color:#64748b;" x-text="copied ? 'Copied to clipboard! Paste it into ChatGPT or Gemini.' : 'Shareable with any AI or marketing team member.'"></span>
                    <div style="display:flex; align-items:center; gap:8px;">
                        <button
                            type="button"
                            @click="
                                const blob = new Blob([$refs.aiPromptBox.value], { type: 'text/plain;charset=utf-8' });
                                const url = URL.createObjectURL(blob);
                                const a = document.createElement('a');
                                a.href = url;
                                a.download = 'whatsapp-flow-ai-prompt.txt';
                                a.click();
                                URL.revokeObjectURL(url);
                            "
                            style="border:1px solid #cbd5e1; border-radius:10px; background:#ffffff; padding:8px 14px; font-size:12px; font-weight:700; color:#0f172a; cursor:pointer;"
                        >
                            Download .txt
                        </button>
                        <button
                            type="button"
                            @click="navigator.clipboard.writeText($refs.aiPromptBox.value); copied = true; setTimeout(() => copied = false, 2500)"
                            style="border:0; border-radius:10px; background:#0f172a; padding:8px 16px; font-size:12px; font-weight:700; color:#ffffff; cursor:pointer;"
                            x-text="copied ? 'Copied!' : 'Copy Prompt'"
                        ></button>
                    </div>
                </div>
            </div>
        </div>
        </template>
        </div>
    @endif
</div>
@endif
