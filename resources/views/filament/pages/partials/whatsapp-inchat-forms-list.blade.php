@if (($part ?? 'flows') === 'flows')
<style>
    .crm-flow { display: flex; flex-direction: column; gap: 0.9rem; margin-bottom: 0.25rem; }
    .crm-flow__bar, .crm-flow__detail, .crm-flow__actions, .crm-flow__card-top, .crm-flow__stat {
        display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;
    }
    .crm-flow__bar { align-items: flex-end; }
    .crm-flow__lead { margin: 0; max-width: 36rem; font-size: 0.92rem; line-height: 1.45; color: #57534e; }
    .dark .crm-flow__lead { color: #d6d3d1; }
    .crm-flow__tools { display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem; }
    .crm-flow__seg { display: inline-flex; padding: 0.2rem; border: 1px solid #e7e5e4; border-radius: 0.7rem; background: #fff; }
    .dark .crm-flow__seg { border-color: rgba(255,255,255,.12); background: transparent; }
    .crm-flow__seg button {
        border: 0; background: transparent; border-radius: 0.5rem; cursor: pointer; font: inherit;
        padding: 0.35rem 0.7rem; font-size: 0.82rem; font-weight: 650; color: #57534e;
    }
    .crm-flow__seg button.is-on { background: #1c1917; color: #fff; }
    .dark .crm-flow__seg button.is-on { background: #fafaf9; color: #1c1917; }
    .crm-flow__cards { display: grid; grid-template-columns: 1fr; gap: 0.85rem; }
    @media (min-width: 860px) { .crm-flow__cards { grid-template-columns: 1fr 1fr; } }
    .crm-flow__card {
        display: flex; flex-direction: column; align-items: stretch; gap: 0.85rem;
        min-height: 10.5rem; padding: 1.05rem 1.1rem 0.95rem; text-align: left;
        border: 1px solid #e7e5e4; border-radius: 0.95rem; background: #fff;
        cursor: pointer; font: inherit; color: inherit;
    }
    .dark .crm-flow__card { border-color: rgba(255,255,255,.1); background: transparent; }
    .crm-flow__card:hover { border-color: #fdba74; box-shadow: 0 10px 24px rgb(28 25 23 / 0.06); }
    .crm-flow__mark {
        display: inline-flex; align-items: center; justify-content: center;
        width: 2.25rem; height: 2.25rem; border-radius: 0.7rem;
        background: #fff7ed; color: #c2410c; font-size: 0.78rem; font-weight: 750; letter-spacing: 0.02em;
    }
    .dark .crm-flow__mark { background: rgba(234,88,12,.15); color: #fdba74; }
    .crm-flow__name { margin: 0; font-size: 1.05rem; font-weight: 680; color: #1c1917; letter-spacing: -0.01em; }
    .dark .crm-flow__name { color: #fafaf9; }
    .crm-flow__kicker { margin: 0 0 0.35rem; font-size: 0.75rem; font-weight: 650; color: #a8a29e; }
    .crm-flow__sheet { border: 1px solid #e7e5e4; border-radius: 0.95rem; background: #fff; overflow: hidden; }
    .dark .crm-flow__sheet { border-color: rgba(255,255,255,.1); background: transparent; }
    .crm-flow__chip, .crm-flow__pill {
        display: inline-flex; align-items: center; border-radius: 999px; padding: 0.16rem 0.55rem;
        font-size: 0.75rem; font-weight: 680;
    }
    .crm-flow__chip { background: #f5f5f4; color: #44403c; }
    .dark .crm-flow__chip { background: rgba(255,255,255,.08); color: #e7e5e4; }
    .crm-flow__pill--live { background: #ecfdf3; color: #067647; }
    .crm-flow__pill--off, .crm-flow__pill--wait { background: #f5f5f4; color: #57534e; }
    .crm-flow__pill--live::before, .crm-flow__pill--off::before {
        content: ""; width: 0.4rem; height: 0.4rem; margin-right: 0.35rem; border-radius: 50%; background: currentColor;
    }
    .crm-flow__count { font-size: 0.84rem; color: #78716c; }
    .crm-flow__count strong { color: #1c1917; font-size: 1.05rem; font-weight: 720; margin-right: 0.2rem; }
    .dark .crm-flow__count strong { color: #fafaf9; }
    .crm-flow__go { font-size: 0.84rem; font-weight: 680; color: #c2410c; }
    .dark .crm-flow__go { color: #fdba74; }
    .crm-flow__btn, .crm-flow__quiet, .crm-flow__back, .crm-flow__ghost {
        border: 0; cursor: pointer; font: inherit;
    }
    .crm-flow__btn {
        border-radius: 0.65rem; background: var(--primary-600, #ea580c); color: #fff;
        padding: 0.5rem 0.9rem; font-size: 0.875rem; font-weight: 680;
    }
    .crm-flow__btn:hover { background: var(--primary-500, #f97316); }
    .crm-flow__btn:disabled { opacity: 0.6; cursor: default; }
    .crm-flow__back { background: transparent; color: #78716c; font-size: 0.85rem; font-weight: 650; padding: 0; }
    .crm-flow__back:hover { color: #1c1917; }
    .crm-flow__ghost {
        border: 1px solid #e7e5e4; border-radius: 0.65rem; background: #fff; color: #1c1917;
        padding: 0.42rem 0.75rem; font-size: 0.84rem; font-weight: 650;
    }
    .dark .crm-flow__ghost { border-color: rgba(255,255,255,.14); background: transparent; color: #fafaf9; }
    .crm-flow__ghost:hover { border-color: #fdba74; }
    .crm-flow__danger {
        border: 1px solid #fecaca; border-radius: 0.65rem; background: #fff; color: #b91c1c;
        padding: 0.42rem 0.75rem; cursor: pointer; font: inherit; font-size: 0.84rem; font-weight: 650;
    }
    .crm-flow__danger:hover { background: #fef2f2; }
    .crm-flow__detail { padding: 1rem 1.15rem; gap: 1rem; }
    .crm-flow__note { margin: 0.4rem 0 0; display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem; font-size: 0.88rem; color: #57534e; }
    .dark .crm-flow__note { color: #d6d3d1; }
    .crm-flow__editor { padding: 0 1.15rem 1.15rem; border-top: 1px solid #f5f5f4; }
    .dark .crm-flow__editor { border-top-color: rgba(255,255,255,.08); }
    .crm-flow__grid { display: grid; gap: 0.8rem; grid-template-columns: 1fr; margin-top: 0.9rem; }
    @media (min-width: 720px) { .crm-flow__grid { grid-template-columns: 1fr 1fr; } }
    .crm-flow__label { display: block; margin-bottom: 0.25rem; font-size: 0.78rem; font-weight: 650; color: #78716c; }
    .dark .crm-flow__label { color: #d6d3d1; }
    .crm-flow__field {
        border: 1px solid #e7e5e4; border-radius: 0.65rem; background: #fff; color: #1c1917;
        padding: 0.48rem 0.7rem; font: inherit; font-size: 0.9rem; width: 100%;
    }
    .dark .crm-flow__field { border-color: rgba(255,255,255,.12); background: transparent; color: #fafaf9; }
    .crm-flow__check { display: flex; align-items: center; gap: 0.45rem; margin-top: 0.8rem; font-size: 0.9rem; color: #44403c; }
    .crm-flow__locked { margin: 0.7rem 0 0; font-size: 0.84rem; color: #78716c; }
    .crm-flow__empty { margin: 0; padding: 1.4rem 1.15rem; font-size: 0.9rem; color: #78716c; }
    .crm-flow__person {
        display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 0.75rem; align-items: start;
        padding: 0.85rem 1.15rem; border-top: 1px solid #f5f5f4;
    }
    .dark .crm-flow__person { border-top-color: rgba(255,255,255,.08); }
    .crm-flow__avatar {
        display: inline-flex; align-items: center; justify-content: center;
        width: 2rem; height: 2rem; border-radius: 50%; background: #f5f5f4; color: #44403c;
        font-size: 0.78rem; font-weight: 720;
    }
    .crm-flow__when { font-size: 0.78rem; color: #a8a29e; white-space: nowrap; padding-top: 0.15rem; }
    .crm-flow__answers { margin: 0.28rem 0 0; font-size: 0.84rem; line-height: 1.45; color: #44403c; }
    .dark .crm-flow__answers { color: #e7e5e4; }
    .crm-flow__link { color: #1c1917; font-weight: 680; text-decoration: none; }
    .crm-flow__link:hover { color: #c2410c; }
    .dark .crm-flow__link { color: #fafaf9; }
    .crm-flow__send {
        display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: center;
        padding: 0.85rem 1.15rem; border-top: 1px solid #f5f5f4; background: #fafaf9;
    }
    .dark .crm-flow__send { border-top-color: rgba(255,255,255,.08); background: transparent; }
    .crm-flow__pick {
        border: 1px solid #e7e5e4; border-radius: 0.65rem; background: #fff; color: #1c1917;
        padding: 0.48rem 0.7rem; font: inherit; font-size: 0.9rem; min-width: 14rem; flex: 1 1 14rem;
    }
    .dark .crm-flow__pick { border-color: rgba(255,255,255,.12); background: transparent; color: #fafaf9; }
    .crm-flow__search { display: block; width: min(100%, 16rem); }
    @media (max-width: 640px) {
        .crm-flow__person { grid-template-columns: auto minmax(0, 1fr); }
        .crm-flow__when { grid-column: 2; padding-top: 0; }
    }
    .crm-flow__how { display: grid; grid-template-columns: 1fr; gap: 0.55rem; margin: 0; padding: 0; list-style: none; }
    @media (min-width: 800px) { .crm-flow__how { grid-template-columns: repeat(3, 1fr); } }
    .crm-flow__how li {
        margin: 0; padding: 0.75rem 0.85rem; border: 1px solid #e7e5e4; border-radius: 0.85rem; background: #fff;
        font-size: 0.86rem; line-height: 1.4; color: #57534e;
    }
    .dark .crm-flow__how li { border-color: rgba(255,255,255,.1); background: transparent; color: #d6d3d1; }
    .crm-flow__how strong { display: block; margin-bottom: 0.15rem; color: #1c1917; font-size: 0.84rem; }
    .dark .crm-flow__how strong { color: #fafaf9; }
    .crm-flow__asks { display: block; margin-top: 0.35rem; font-size: 0.84rem; line-height: 1.4; color: #78716c; }
    .crm-flow__tree { display: flex; flex-direction: column; gap: 0.35rem; }
    .crm-flow__branch {
        display: flex; flex-wrap: wrap; align-items: baseline; gap: 0.2rem 0.45rem;
        padding: 0.42rem 0.6rem; border-radius: 0.7rem; background: #f7f6f4;
    }
    .dark .crm-flow__branch { background: rgba(255,255,255,.05); }
    .crm-flow__branch-name { font-size: 0.84rem; font-weight: 720; color: #027eb5; }
    .crm-flow__branch-next { font-size: 0.78rem; line-height: 1.35; color: #57534e; }
    .crm-flow__branch-next::before { content: "→ "; color: #ea580c; font-weight: 750; }
    .dark .crm-flow__branch-next { color: #d6d3d1; }
    .crm-flow__card .crm-flow__stat { margin-top: 0.15rem; padding-top: 0.7rem; border-top: 1px solid #f5f5f4; }
    .dark .crm-flow__card .crm-flow__stat { border-top-color: rgba(255,255,255,.08); }
    .crm-flow__card .crm-flow__go {
        border: 1px solid #fed7aa; border-radius: 999px; background: #fff7ed; padding: 0.22rem 0.7rem;
    }
    .crm-map__files > div {
        padding: 0.55rem 0.65rem; border: 1px dashed #e7e5e4; border-radius: 0.75rem; background: #fafaf9;
    }
    .dark .crm-map__files > div { border-color: rgba(255,255,255,.14); background: transparent; }
    .crm-map__files .crm-flow__field { margin-top: 0.35rem; padding: 0.35rem 0.4rem; font-size: 0.75rem; background: #fff; }
    .crm-flow__work { display: grid; gap: 1rem; grid-template-columns: 1fr; align-items: start; }
    @media (min-width: 1100px) { .crm-flow__work { grid-template-columns: minmax(0, 1fr) 300px; } }
    .crm-flow__preview { position: static; }
    @media (min-width: 1100px) { .crm-flow__preview { position: sticky; top: 1rem; } }
    .crm-flow__question {
        margin-top: 0.75rem; padding: 0.75rem; border: 1px solid #f5f5f4; border-radius: 0.75rem; background: #fafaf9;
    }
    .dark .crm-flow__question { border-color: rgba(255,255,255,.08); background: transparent; }
    .crm-flow__savebar {
        margin-top: 0.25rem; padding: 0.75rem;
        border: 1px solid #e7e5e4; border-radius: 0.9rem; background: #fff;
    }
    .crm-flow__intro { margin: 0; font-size: 0.95rem; line-height: 1.45; color: #44403c; }
    .dark .crm-flow__intro { color: #d6d3d1; }
    .dark .crm-flow__savebar { border-color: rgba(255,255,255,.12); background: #1c1917; }
    .crm-flow__phone {
        border: 1px solid #e7e5e4; border-radius: 1.4rem; background: #fafaf9; padding: 0.85rem;
    }
    .dark .crm-flow__phone { border-color: rgba(255,255,255,.12); background: transparent; }
    .crm-flow__phone-title { margin: 0 0 0.7rem; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #a8a29e; }
    .crm-flow__bubble {
        margin: 0 0 0.45rem; padding: 0.55rem 0.7rem; border-radius: 0.85rem; font-size: 0.84rem; line-height: 1.4;
    }
    .crm-flow__bubble--them { margin-left: 1.4rem; background: #fff; border: 1px solid #e7e5e4; color: #1c1917; }
    .crm-flow__bubble--us { margin-right: 1.4rem; background: #fff7ed; color: #9a3412; }
    .dark .crm-flow__bubble--them { background: transparent; border-color: rgba(255,255,255,.12); color: #fafaf9; }
    .dark .crm-flow__bubble--us { background: rgba(234,88,12,.15); color: #fdba74; }
    .crm-flow__bubble small { display: block; margin-top: 0.2rem; color: #78716c; }
    .crm-flow__lead {
        margin-top: 0.85rem; padding: 0.85rem; border: 1px solid #e7e5e4; border-radius: 0.9rem; background: #fff;
    }
    .dark .crm-flow__lead { border-color: rgba(255,255,255,.1); background: transparent; }
    .crm-flow__lead h3 { margin: 0 0 0.35rem; font-size: 0.95rem; font-weight: 700; color: #1c1917; }
    .dark .crm-flow__lead h3 { color: #fafaf9; }
    .crm-flow__lead p, .crm-flow__lead li { margin: 0; font-size: 0.84rem; line-height: 1.45; color: #57534e; }
    .crm-flow__lead ul { margin: 0.35rem 0 0; padding-left: 1.1rem; }
    .crm-flow__step {
        display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 0.75rem;
        padding: 0.95rem 1rem; border: 1px solid #e7e5e4; border-radius: 0.9rem; background: #fff;
    }
    .dark .crm-flow__step { border-color: rgba(255,255,255,.1); background: transparent; }
    .crm-flow__step-no {
        display: inline-flex; align-items: center; justify-content: center;
        width: 1.7rem; height: 1.7rem; border-radius: 999px; background: #fff7ed; color: #c2410c;
        font-size: 0.78rem; font-weight: 750;
    }
    .crm-flow__step h3 { margin: 0 0 0.55rem; font-size: 0.95rem; font-weight: 700; color: #1c1917; }
    .dark .crm-flow__step h3 { color: #fafaf9; }
    .crm-flow__step p { margin: 0 0 0.55rem; font-size: 0.84rem; line-height: 1.4; color: #78716c; }
    .crm-flow__row { display: flex; flex-wrap: wrap; gap: 0.45rem; margin-top: 0.65rem; }
    .crm-flow__mini { border: 0; background: transparent; color: #78716c; cursor: pointer; font: inherit; font-size: 0.8rem; font-weight: 650; padding: 0; }
    .crm-flow__mini:hover { color: #c2410c; }
    .crm-flow__mini:disabled { opacity: 0.4; cursor: default; }
    .crm-flow__button-card {
        margin-top: 0.75rem; padding: 0.8rem; border: 1px solid #f5f5f4; border-radius: 0.8rem; background: #fafaf9;
    }
    .crm-flow__button-card.is-on { border-color: #fdba74; background: #fff; }
    .dark .crm-flow__button-card { border-color: rgba(255,255,255,.08); background: transparent; }
    .crm-flow__button-card h4 { margin: 0 0 0.55rem; font-size: 0.84rem; font-weight: 720; color: #1c1917; }
    .dark .crm-flow__button-card h4 { color: #fafaf9; }
    .crm-wa { border-radius: 1.35rem; overflow: hidden; background: #efeae2; box-shadow: 0 12px 28px rgb(28 25 23 / 0.08); }
    .crm-wa__top { display: flex; align-items: center; gap: 0.6rem; padding: 0.7rem 0.8rem; background: #075e54; color: #fff; }
    .crm-wa__dot { width: 1.9rem; height: 1.9rem; border-radius: 999px; background: #128c7e; flex: none; }
    .crm-wa__top strong { display: block; font-size: 0.88rem; line-height: 1.2; }
    .crm-wa__top small { display: block; font-size: 0.7rem; opacity: 0.8; }
    .crm-wa__chat {
        display: flex; flex-direction: column; gap: 0.35rem; min-height: 16rem; padding: 0.7rem 0.55rem;
        background-image: radial-gradient(rgb(17 27 33 / 0.06) 0.7px, transparent 0.7px);
        background-size: 13px 13px;
    }
    .crm-wa__msg { max-width: 88%; margin: 0; padding: 0.45rem 0.65rem; border-radius: 0.7rem; font-size: 0.82rem; line-height: 1.4; white-space: pre-wrap; color: #111b21; }
    .crm-wa__msg--parent { align-self: flex-end; background: #d9fdd3; border-bottom-right-radius: 0.2rem; }
    .crm-wa__msg--school { align-self: flex-start; background: #fff; border-bottom-left-radius: 0.2rem; }
    .crm-wa__block { align-self: flex-start; width: min(100%, 15.5rem); }
    .crm-wa__block .crm-wa__msg { max-width: 100%; }
    .crm-wa__taps { display: flex; flex-direction: column; margin-top: 0.15rem; overflow: hidden; border: 1px solid #e9edef; border-radius: 0.7rem; background: #fff; }
    .crm-wa__taps button { border: 0; border-top: 1px solid #f0f2f5; background: #fff; color: #027eb5; cursor: pointer; font: inherit; font-size: 0.82rem; font-weight: 650; padding: 0.48rem 0.55rem; text-align: center; }
    .crm-wa__taps button:first-child { border-top: 0; }
    .crm-wa__taps button.is-on { background: #e7f6ff; }
    .crm-wa__taps--quiet button { cursor: default; color: #027eb5; }
    .crm-wa__hint { margin: 0; padding: 0.55rem 0.75rem 0.7rem; background: #fafaf9; color: #78716c; font-size: 0.75rem; line-height: 1.4; }
    .crm-map { display: flex; flex-direction: column; gap: 0; }
    .crm-map .crm-flow__step { gap: 0.55rem; padding: 0.65rem 0.75rem; }
    .crm-map .crm-flow__step h3 { margin-bottom: 0.35rem; font-size: 0.9rem; }
    .crm-map .crm-flow__step p, .crm-map .crm-flow__locked { margin-bottom: 0; margin-top: 0.35rem; font-size: 0.78rem; }
    .crm-map .crm-flow__savebar { margin-top: 0.45rem; padding: 0.55rem 0.65rem; }
    .crm-map__pair { display: grid; gap: 0.55rem; grid-template-columns: 1fr; }
    @media (min-width: 720px) { .crm-map__pair { grid-template-columns: 1fr 1fr; } }
    .crm-map__line { display: flex; justify-content: center; padding: 0.2rem 0; }
    .crm-map__line span {
        position: relative; padding: 0.15rem 0.6rem; border: 1px solid #fed7aa; border-radius: 999px;
        background: #fff7ed; color: #c2410c; font-size: 0.72rem; font-weight: 750;
    }
    .crm-map__line span::before, .crm-map__line span::after {
        content: ""; position: absolute; left: 50%; width: 2px; height: 0.35rem; background: #fdba74; transform: translateX(-50%);
    }
    .crm-map__line span::before { bottom: 100%; }
    .crm-map__line span::after { top: 100%; }
    .crm-map__paths { display: grid; gap: 0.4rem; grid-template-columns: 1fr; }
    .crm-map__nest { display: flex; flex-direction: column; gap: 0.35rem; margin-top: 0.4rem; margin-left: 0.2rem; padding-left: 0.55rem; border-left: 2px solid #fdba74; }
    .crm-map__nest .crm-map__path { padding: 0.4rem 0.55rem; border-radius: 0.65rem; background: #fafaf9; box-shadow: none; }
    .crm-map__nest .crm-map__path.is-on { background: #fff; box-shadow: none; }
    .dark .crm-map__nest .crm-map__path { background: transparent; }
    .crm-map__add { display: flex; align-items: center; flex-wrap: wrap; gap: 0.55rem; margin: 0.35rem 0 0.1rem; }
    .crm-map__limit { margin: 0.35rem 0 0.1rem; color: #78716c; font-size: 0.78rem; line-height: 1.4; }
    .crm-map__stack { display: block; margin-top: 0.45rem; }
    .crm-map__qhead { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.35rem; }
    .crm-map__qhead strong { font-size: 0.78rem; font-weight: 750; color: #78716c; }
    .crm-map__qtools { display: flex; flex-wrap: wrap; gap: 0.55rem; }
    .crm-map .crm-flow__question { margin-top: 0; padding: 0.55rem 0.65rem; border-color: #e7e5e4; background: #fafaf9; }
    .crm-map .crm-flow__check { margin-top: 0.4rem; font-size: 0.82rem; }
    .dark .crm-map .crm-flow__question { border-color: rgba(255,255,255,.1); background: transparent; }
    .crm-map__acc {
        display: flex; width: 100%; align-items: center; gap: 0.6rem;
        border: 0; background: transparent; padding: 0.1rem 0; cursor: pointer; text-align: left; font: inherit;
    }
    .crm-map__no {
        display: inline-flex; align-items: center; justify-content: center; flex: none;
        width: 1.4rem; height: 1.4rem; border-radius: 999px; background: #fff7ed; color: #c2410c;
        font-size: 0.72rem; font-weight: 750;
    }
    .dark .crm-map__no { background: rgba(234,88,12,.15); color: #fdba74; }
    .crm-map__acc-copy { flex: 1; min-width: 0; }
    .crm-map__acc strong { display: block; font-size: 0.9rem; color: #1c1917; }
    .dark .crm-map__acc strong { color: #fafaf9; }
    .crm-map__acc small { display: block; margin-top: 0.1rem; color: #78716c; font-size: 0.78rem; line-height: 1.35; }
    .crm-map__acc em {
        flex: none; font-style: normal; font-size: 0.72rem; font-weight: 750; color: #c2410c;
        border: 1px solid #fed7aa; border-radius: 999px; background: #fff7ed; padding: 0.12rem 0.5rem;
    }
    @media (min-width: 860px) {
        .crm-map__acc-copy { display: flex; align-items: baseline; flex-wrap: wrap; gap: 0.15rem 0.65rem; }
        .crm-map__acc small { margin-top: 0; }
    }
    .crm-map__body { display: flex; flex-direction: column; gap: 0.45rem; padding-top: 0.7rem; border-top: 1px solid #f5f5f4; }
    .crm-map__path {
        display: flex; flex-direction: column; gap: 0; padding: 0.5rem 0.7rem;
        border: 1px solid #e7e5e4; border-radius: 0.75rem; background: #fff;
    }
    .dark .crm-map__path { border-color: rgba(255,255,255,.12); background: transparent; }
    .crm-map__path.is-on { border-color: #fb923c; box-shadow: 0 0 0 3px #ffedd5; }
    .dark .crm-map__path.is-on { box-shadow: 0 0 0 3px rgba(234,88,12,.25); }
    .crm-map__then {
        margin: 0 0 0 0.35rem; padding-left: 0.65rem; border-left: 2px solid #fdba74;
        color: #c2410c; font-size: 0.72rem; font-weight: 750; letter-spacing: 0.03em; text-transform: uppercase;
    }
    .crm-map__end {
        padding: 0.65rem 0.7rem; border-radius: 0.75rem; background: #f0fdf4; color: #166534; font-size: 0.84rem; line-height: 1.4;
    }
    .dark .crm-map__end { background: rgba(22,101,52,.2); color: #bbf7d0; }
    @media (min-width: 1100px) { .crm-flow__work { grid-template-columns: minmax(0, 1fr) 320px; } }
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
        <button type="button" wire:click="builderBack" class="crm-flow__back">← Back</button>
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
                        <span class="crm-wa__dot"></span>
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
        <div class="crm-flow__bar">
            <p class="crm-flow__intro">A parent types a word, taps a button, and the answers fill a lead.</p>
            <div class="crm-flow__tools">
                <div class="crm-flow__seg" role="group" aria-label="Which flows">
                    <button type="button" wire:click="$set('listFilter', 'all')" class="{{ $filter === 'all' ? 'is-on' : '' }}">All</button>
                    <button type="button" wire:click="$set('listFilter', 'on')" class="{{ $filter === 'on' ? 'is-on' : '' }}">On</button>
                    <button type="button" wire:click="$set('listFilter', 'off')" class="{{ $filter === 'off' ? 'is-on' : '' }}">Off</button>
                </div>
                <button type="button" wire:click="startNewFlow" class="crm-flow__btn">New flow</button>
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
    @endif
</div>
@endif
