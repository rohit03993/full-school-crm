<style>
    /* ── Modern Slate + Navy + Warm Amber WhatsApp Ads Design System ── */
    .crm-ctwa { display: flex; flex-direction: column; gap: 1rem; width: 100%; }

    /* Executive Connection Header */
    .crm-ctwa__hero {
        display: flex; flex-direction: column; gap: 0.9rem;
        padding: 1.15rem 1.3rem; border-radius: 1.05rem;
        background: linear-gradient(135deg, #0f172a 0%, #162544 58%, #0f172a 100%);
        color: #fff; box-shadow: 0 10px 28px -14px rgba(15, 23, 42, 0.35);
    }
    @media (min-width: 900px) {
        .crm-ctwa__hero { flex-direction: row; align-items: center; justify-content: space-between; }
    }
    .crm-ctwa__hero-main { display: flex; gap: 0.8rem; align-items: flex-start; min-width: 0; }
    .crm-ctwa__hero strong { display: block; font-size: 0.98rem; font-weight: 800; color: #fff; line-height: 1.3; }
    .crm-ctwa__hero p { margin: 0.25rem 0 0; color: #cbd5e1; line-height: 1.45; font-size: 0.84rem; max-width: 44rem; }
    .crm-ctwa__hero-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; flex: none; }
    .crm-ctwa__fb-tag {
        display: inline-flex; align-items: center; gap: 0.35rem;
        padding: 0.3rem 0.65rem; border-radius: 999px;
        background: rgba(255, 255, 255, 0.1); border: 1px solid rgba(255, 255, 255, 0.16);
        color: #e2e8f0; font-size: 0.76rem; font-weight: 650;
    }
    .crm-ctwa__hero-btn {
        border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 0.65rem;
        background: rgba(255, 255, 255, 0.08); color: #fff; cursor: pointer; font: inherit;
        padding: 0.42rem 0.78rem; font-size: 0.78rem; font-weight: 700; transition: all 140ms ease;
    }
    .crm-ctwa__hero-btn:hover { background: rgba(255, 255, 255, 0.16); border-color: rgba(255, 255, 255, 0.35); }
    .crm-ctwa__hero-btn--danger { color: #fecaca; border-color: rgba(254, 202, 202, 0.28); }
    .crm-ctwa__hero-btn--danger:hover { background: rgba(239, 68, 68, 0.2); border-color: rgba(254, 202, 202, 0.5); color: #fff; }

    .crm-ctwa__dot {
        width: 0.72rem; height: 0.72rem; margin-top: 0.3rem; border-radius: 99px;
        background: #22c55e; box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.22); flex: none;
    }
    .crm-ctwa__dot--wait { background: #f59e0b; box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.25); }

    /* Surfaces */
    .crm-ctwa__panel, .crm-ctwa__card, .crm-ctwa__composer, .crm-ctwa__bar {
        border: 1px solid #d5dde7; border-radius: 1.05rem; background: #fff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .crm-ctwa__panel { display: flex; flex-direction: column; gap: 1rem; padding: 1.25rem 1.35rem; }
    .crm-ctwa__panel h3, .crm-ctwa__card h3, .crm-ctwa__composer h3 { margin: 0; color: #0f172a; font-weight: 800; }
    .crm-ctwa__help { margin: 0.2rem 0 0; color: #64748b; line-height: 1.45; font-size: 0.84rem; }

    /* Toolbar Row (New ad + explainer) */
    .crm-ctwa__bar {
        display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;
        padding: 0.85rem 1.15rem;
    }
    .crm-ctwa__bar .crm-ctwa__help { margin: 0; font-size: 0.86rem; color: #475569; }

    /* Account Picker Choices */
    .crm-ctwa__choices { display: grid; gap: 0.6rem; margin-top: 0.6rem; }
    @media (min-width: 720px) { .crm-ctwa__choices { grid-template-columns: 1fr 1fr; } }
    .crm-ctwa__choice {
        display: flex; align-items: center; justify-content: space-between; gap: 1rem;
        width: 100%; text-align: left; border: 1px solid #cbd5e1; border-radius: 0.85rem;
        background: #f8fafc; padding: 0.85rem 1rem; cursor: pointer; font: inherit; color: #0f172a;
        transition: all 140ms ease;
    }
    .crm-ctwa__choice:hover { border-color: #f59e0b; background: #fff; }
    .crm-ctwa__choice.is-on {
        border-color: #d97706; background: #fffbeb;
        box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.16);
    }
    .crm-ctwa__choice strong { display: block; font-size: 0.92rem; font-weight: 750; }
    .crm-ctwa__choice span { color: #64748b; font-size: 0.78rem; font-weight: 600; }

    .crm-ctwa__fb {
        display: inline-flex; align-items: center; justify-content: center;
        border-radius: 0.75rem; padding: 0.62rem 1.1rem; font-size: 0.86rem; font-weight: 750;
        background: #1877f2; color: #fff; text-decoration: none;
        box-shadow: 0 2px 8px rgba(24, 119, 242, 0.28); transition: filter 140ms ease;
    }
    .crm-ctwa__fb:hover { filter: brightness(1.06); }
    .crm-ctwa__uri {
        margin: 0.25rem 0 0; padding: 0.6rem 0.8rem; border-radius: 0.7rem;
        background: #f1f5f9; border: 1px solid #cbd5e1; color: #0f172a;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.78rem; word-break: break-all;
    }
    .crm-ctwa__ok {
        margin: 0; padding: 0.7rem 1rem; border-radius: 0.85rem;
        background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 0.85rem; font-weight: 650;
    }
    .crm-ctwa__error {
        margin: 0.35rem 0 0; padding: 0.65rem 0.9rem; border-radius: 0.8rem;
        background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-size: 0.83rem; font-weight: 650;
    }
    .crm-ctwa__manual { display: grid; gap: 0.8rem; padding-top: 0.5rem; border-top: 1px dashed #cbd5e1; }

    /* Two-Column Ad Composer */
    .crm-ctwa__composer {
        display: grid; grid-template-columns: minmax(0, 1fr) 21.5rem; gap: 1.5rem;
        align-items: start; padding: 1.35rem;
    }
    .crm-ctwa__composer-head {
        grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
        gap: 0.5rem; padding-bottom: 0.95rem; border-bottom: 1px solid #e2e8f0;
    }
    .crm-ctwa__composer-head h3 { font-size: 1.05rem; }
    .crm-ctwa__fields { display: flex; flex-direction: column; gap: 1rem; }

    /* Step Blocks */
    .crm-ctwa__block {
        display: flex; flex-direction: column; gap: 0.85rem; padding: 1.05rem 1.15rem;
        border: 1px solid #e2e8f0; border-radius: 0.95rem; background: #f8fafc;
    }
    .crm-ctwa__block-head { display: flex; align-items: center; gap: 0.6rem; }
    .crm-ctwa__step-no {
        display: inline-flex; align-items: center; justify-content: center; flex: none;
        width: 1.65rem; height: 1.65rem; border-radius: 999px;
        background: #0f172a; color: #fbbf24; font-size: 0.76rem; font-weight: 800;
    }
    .crm-ctwa__block h3 { font-size: 0.94rem; }

    .crm-ctwa__row { display: grid; grid-template-columns: 1fr 1fr; gap: 0.85rem; }
    .crm-ctwa__label {
        display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;
        margin-bottom: 0.32rem; font-size: 0.76rem; font-weight: 750; color: #475569;
    }
    .crm-ctwa__counter {
        font-size: 0.72rem; font-weight: 700; color: #64748b; background: #e2e8f0;
        border-radius: 999px; padding: 0.08rem 0.5rem; font-variant-numeric: tabular-nums;
    }
    .crm-ctwa__field, .crm-ctwa__area {
        width: 100%; border: 1px solid #cbd5e1; border-radius: 0.72rem; background: #fff;
        padding: 0.58rem 0.8rem; font: inherit; font-size: 0.88rem; color: #0f172a;
        transition: border-color 140ms ease, box-shadow 140ms ease;
    }
    .crm-ctwa__field:hover, .crm-ctwa__area:hover { border-color: #94a3b8; }
    .crm-ctwa__field:focus, .crm-ctwa__area:focus {
        outline: none; border-color: #d97706; box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.2);
    }
    .crm-ctwa__area { min-height: 5.2rem; resize: vertical; }

    /* Styled Photo Dropbox */
    .crm-ctwa__filebox {
        display: flex; flex-direction: column; gap: 0.4rem;
        padding: 0.75rem 0.9rem; border: 1px dashed #cbd5e1; border-radius: 0.8rem; background: #fff;
        transition: border-color 140ms ease, background-color 140ms ease;
    }
    .crm-ctwa__filebox:hover { border-color: #f59e0b; background: #fffbeb; }
    .crm-ctwa__fileinput { font-size: 0.8rem; color: #475569; width: 100%; }
    .crm-ctwa__fileinput::file-selector-button {
        margin-right: 0.7rem; border: 1px solid #cbd5e1; border-radius: 0.55rem; background: #f8fafc;
        padding: 0.38rem 0.75rem; font-size: 0.78rem; font-weight: 700; color: #0f172a; cursor: pointer;
        transition: all 140ms ease;
    }
    .crm-ctwa__fileinput::file-selector-button:hover { border-color: #f59e0b; background: #fffbeb; }

    /* City Autocomplete */
    .crm-ctwa__cities {
        display: flex; flex-direction: column; margin-top: 0.4rem;
        border: 1px solid #cbd5e1; border-radius: 0.75rem; overflow: hidden; background: #fff;
        box-shadow: 0 8px 20px -10px rgba(15, 23, 42, 0.16);
    }
    .crm-ctwa__city {
        border: 0; border-top: 1px solid #f1f5f9; font: inherit; cursor: pointer; text-align: left;
        padding: 0.58rem 0.8rem; background: #fff; color: #0f172a; font-size: 0.85rem; font-weight: 600;
    }
    .crm-ctwa__city:first-child { border-top: 0; }
    .crm-ctwa__city:hover { background: #fffbeb; color: #b45309; }
    .crm-ctwa__picked-row { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; margin-top: 0.2rem; }
    .crm-ctwa__picked {
        display: inline-flex; width: fit-content; margin: 0; padding: 0.42rem 0.78rem;
        border-radius: 999px; background: #fffbeb; border: 1px solid #fcd34d;
        color: #92400e; font-size: 0.82rem; font-weight: 750;
    }

    /* Buttons */
    .crm-ctwa__btn, .crm-ctwa__btn--ghost, .crm-ctwa__btn--quiet {
        border: 0; font: inherit; cursor: pointer; display: inline-flex; align-items: center; justify-content: center;
        gap: 0.4rem; border-radius: 0.72rem; padding: 0.54rem 1rem; font-size: 0.84rem; font-weight: 750;
        transition: all 140ms ease;
    }
    .crm-ctwa__btn {
        background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #fff;
        box-shadow: 0 2px 6px rgba(217, 119, 6, 0.28);
    }
    .crm-ctwa__btn:hover { filter: brightness(1.04); box-shadow: 0 4px 12px rgba(217, 119, 6, 0.34); }
    .crm-ctwa__btn:disabled { opacity: 0.6; cursor: default; }
    .crm-ctwa__btn--ghost { background: #fff; color: #1e293b; border: 1px solid #cbd5e1; }
    .crm-ctwa__btn--ghost:hover { border-color: #f59e0b; background: #fffbeb; color: #0f172a; }
    .crm-ctwa__btn--quiet { background: transparent; color: #475569; padding: 0.42rem 0.65rem; }
    .crm-ctwa__btn--quiet:hover { background: #f1f5f9; color: #0f172a; }
    .crm-ctwa__btn--remove { margin-left: auto; color: #dc2626; }
    .crm-ctwa__btn--remove:hover { background: #fef2f2; color: #b91c1c; }
    .crm-ctwa__actions { display: flex; flex-wrap: wrap; gap: 0.55rem; align-items: center; }

    /* Realistic Sticky Meta/WhatsApp Ad Preview */
    .crm-ctwa__preview { position: sticky; top: 4.5rem; display: flex; flex-direction: column; gap: 0.55rem; }
    .crm-ctwa__preview-kicker {
        font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; color: #64748b;
    }
    .crm-ctwa__phone {
        border: 4px solid #0f172a; border-radius: 1.45rem; overflow: hidden; background: #fff;
        box-shadow: 0 18px 36px -14px rgba(15, 23, 42, 0.26);
    }
    .crm-ctwa__phone-top {
        display: flex; align-items: center; gap: 0.6rem; padding: 0.75rem 0.85rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .crm-ctwa__phone-mark {
        display: grid; place-items: center; width: 2.15rem; height: 2.15rem; border-radius: 99px;
        background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
        color: #92400e; font-size: 0.85rem; font-weight: 800; flex: none;
    }
    .crm-ctwa__phone-top strong { display: block; font-size: 0.86rem; font-weight: 750; color: #0f172a; }
    .crm-ctwa__phone-top span { color: #64748b; font-size: 0.72rem; font-weight: 600; }
    .crm-ctwa__phone-photo {
        display: block; width: 100%; height: 14.5rem; object-fit: cover;
        background: #f1f5f9; color: #64748b; font-size: 0.82rem; font-weight: 600;
    }
    div.crm-ctwa__phone-photo { display: grid; place-items: center; border-bottom: 1px solid #e2e8f0; }
    .crm-ctwa__phone-copy { padding: 0.85rem 0.9rem 0.95rem; }
    .crm-ctwa__phone h4 { margin: 0 0 0.25rem; font-size: 0.96rem; font-weight: 800; color: #0f172a; }
    .crm-ctwa__phone p { margin: 0; color: #475569; font-size: 0.82rem; line-height: 1.42; }
    .crm-ctwa__cta {
        display: flex; align-items: center; justify-content: center; gap: 0.4rem; margin-top: 0.75rem;
        border-radius: 0.6rem; background: #25d366; color: #fff; font-size: 0.82rem; font-weight: 750;
        padding: 0.5rem 0.7rem; box-shadow: 0 2px 6px rgba(37, 211, 102, 0.25);
    }
    .crm-ctwa__wa-wrap {
        margin-top: 0.75rem; padding: 0.6rem; border-radius: 0.8rem; background: #efeae2;
        background-image: radial-gradient(rgba(15, 23, 42, 0.06) 0.7px, transparent 0.7px);
        background-size: 12px 12px;
    }
    .crm-ctwa__wa-label {
        display: block; margin-bottom: 0.3rem; font-size: 0.66rem; font-weight: 800;
        text-transform: uppercase; letter-spacing: 0.05em; color: #64748b;
    }
    .crm-ctwa__wa {
        border-radius: 0.7rem 0.7rem 0.2rem 0.7rem; background: #d9fdd3; color: #111b21;
        padding: 0.5rem 0.68rem; font-size: 0.8rem; line-height: 1.38;
        box-shadow: 0 1px 1.5px rgba(15, 23, 42, 0.08);
    }

    /* Saved Ads List */
    .crm-ctwa__list { display: grid; gap: 0.9rem; }
    .crm-ctwa__card {
        display: grid; grid-template-columns: 8.5rem minmax(0, 1fr); gap: 1.1rem;
        align-items: start; padding: 1.1rem; transition: border-color 140ms ease, box-shadow 140ms ease;
    }
    .crm-ctwa__card:hover { border-color: #94a3b8; }
    .crm-ctwa__card.is-open {
        border-color: #f59e0b; box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.14);
    }
    .crm-ctwa__photo {
        width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 0.85rem;
        background: #f1f5f9; border: 1px solid #e2e8f0;
    }
    .crm-ctwa__card .crm-ctwa__actions {
        margin-top: 0.5rem; padding-top: 0.75rem; border-top: 1px solid #e2e8f0;
    }
    .crm-ctwa__meta { display: flex; flex-wrap: wrap; gap: 0.4rem; margin: 0.45rem 0; }
    .crm-ctwa__pill, .crm-ctwa__stat {
        border-radius: 99px; padding: 0.18rem 0.6rem; font-size: 0.74rem; font-weight: 700;
        background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0;
    }
    .crm-ctwa__pill--active { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
    .crm-ctwa__pill--error { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }

    /* Expanded Ad Performance Report */
    .crm-ctwa__report {
        display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0.65rem; margin: 0.5rem 0 0.85rem;
    }
    .crm-ctwa__report div {
        display: grid; gap: 0.15rem; padding: 0.65rem 0.8rem; border-radius: 0.8rem;
        background: #f8fafc; border: 1px solid #e2e8f0; border-top: 2px solid #f59e0b;
    }
    .crm-ctwa__report strong { font-size: 1.05rem; font-weight: 800; color: #0f172a; font-variant-numeric: tabular-nums; }
    .crm-ctwa__report span { font-size: 0.7rem; font-weight: 750; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; }

    .crm-ctwa__name { border: 0; padding: 0; background: transparent; text-align: left; cursor: pointer; font: inherit; }
    .crm-ctwa__card > .crm-ctwa__name { width: 100%; }
    .crm-ctwa__name:hover h3 { color: #d97706; }
    .crm-ctwa__detail {
        grid-column: 1 / -1; display: grid; gap: 0.75rem; padding-top: 0.65rem; border-top: 1px solid #e2e8f0;
    }
    .crm-ctwa__pages { display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: center; }
    .crm-ctwa__pages button:disabled { opacity: 0.4; cursor: default; }
    .crm-ctwa__people { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.5rem; }
    .crm-ctwa__people li {
        display: flex; flex-wrap: wrap; gap: 0.35rem 0.8rem; align-items: center;
        padding: 0.55rem 0.75rem; border-radius: 0.75rem; background: #f8fafc; border: 1px solid #e2e8f0;
    }
    .crm-ctwa__people a {
        color: #b45309; font-size: 0.78rem; font-weight: 750; text-decoration: none;
        padding: 0.16rem 0.55rem; border-radius: 999px; background: #fffbeb; border: 1px solid #fcd34d;
    }
    .crm-ctwa__people a:hover { background: #f59e0b; border-color: #f59e0b; color: #fff; }
    .crm-ctwa__people span { color: #64748b; font-size: 0.78rem; }
    .crm-ctwa__empty {
        margin: 0; padding: 1.75rem 1.25rem; text-align: center; border-radius: 1rem;
        border: 1px dashed #cbd5e1; background: #fff; color: #64748b; font-size: 0.88rem;
    }

    @media (max-width: 900px) {
        .crm-ctwa__composer, .crm-ctwa__card, .crm-ctwa__row { grid-template-columns: 1fr; }
        .crm-ctwa__preview { position: static; }
        .crm-ctwa__report { grid-template-columns: 1fr 1fr; }
        .crm-ctwa__field, .crm-ctwa__area { font-size: 16px; }
        .crm-ctwa__composer { padding: 1rem; }
    }
</style>

<div class="crm-ctwa">
    <section class="crm-ctwa__hero">
        <div class="crm-ctwa__hero-main">
            <span class="crm-ctwa__dot {{ $connected ? '' : 'crm-ctwa__dot--wait' }}"></span>
            <div>
                @if ($connected && ! $changing)
                    <strong>Connected. {{ $accountName }} · {{ $pageName }}</strong>
                    <p>Meta charges the {{ $currency }} card on this ad account. Chats still open on the connected WhatsApp number.</p>
                @elseif ($whatsappName !== '' || $whatsappPhone !== '')
                    <strong>WhatsApp is already connected{{ $whatsappName !== '' ? ': '.$whatsappName : '' }}</strong>
                    <p>
                        @if ($whatsappPhone !== '')
                            Number {{ $whatsappPhone }}.
                        @endif
                        You do not type an ID. Pick the ad account and the Facebook Page that belong to this same WhatsApp. The ad is shown on the Page. The chat opens on this number.
                    </p>
                @else
                    <strong>One Facebook login connects the ads</strong>
                    <p>The WhatsApp number in setup keeps sending messages. Press Continue with Facebook once, as the person who manages the school’s Meta business. Tick every permission. This CRM never sees the Facebook password. Meta still charges the card saved on the ad account.</p>
                @endif
            </div>
        </div>

        @if ($connected && ! $changing)
            <div class="crm-ctwa__hero-tools">
                @if ($facebookConnected)
                    <span class="crm-ctwa__fb-tag">Facebook: {{ $facebookName !== '' ? $facebookName : 'connected' }}</span>
                @endif
                <button type="button" class="crm-ctwa__hero-btn" wire:click="startChange">Change ad account</button>
                @if ($facebookConnected)
                    <button type="button" class="crm-ctwa__hero-btn crm-ctwa__hero-btn--danger" wire:click="disconnectFacebook">Remove Facebook login</button>
                @endif
            </div>
        @endif
    </section>

    @if ($facebookNotice !== '')
        <p class="{{ $facebookNoticeTone === 'ok' ? 'crm-ctwa__ok' : 'crm-ctwa__error' }}">{{ $facebookNotice }}</p>
    @endif

    @if (! $facebookConnected && (! $connected || $changing))
        <section class="crm-ctwa__panel">
            <h3>Continue with Facebook</h3>
            @if ($facebookReady)
                <p class="crm-ctwa__help">Use the Facebook login that can manage this school’s ads. After it returns, pick the ad account and the Page by name.</p>
                <label>
                    <span class="crm-ctwa__label">Configuration ID</span>
                    <input type="text" wire:model="facebookConfigId" class="crm-ctwa__field" inputmode="numeric" />
                </label>
                <div class="crm-ctwa__actions">
                    <button type="button" class="crm-ctwa__btn--ghost" wire:click="saveFacebookConfig">Save configuration ID</button>
                    <a class="crm-ctwa__fb" href="{{ $facebookUrl }}">Continue with Facebook</a>
                </div>
            @else
                <p class="crm-ctwa__help">Save the Meta App ID and the App secret in <a href="{{ $setupUrl }}">WhatsApp setup</a> first. Then come back and press Continue with Facebook.</p>
            @endif
            <p class="crm-ctwa__help">In the Meta app, under Facebook Login, add this exact callback address:</p>
            <p class="crm-ctwa__uri">{{ $redirectUri }}</p>
            <div>
                <button type="button" class="crm-ctwa__btn--quiet" wire:click="$set('showManual', true)">Type the IDs instead</button>
            </div>
            @if ($showManual)
                <div class="crm-ctwa__manual">
                    <div class="crm-ctwa__row">
                        <label>
                            <span class="crm-ctwa__label">Ad account ID</span>
                            <input type="text" wire:model="adAccountId" class="crm-ctwa__field" inputmode="numeric" />
                        </label>
                        <label>
                            <span class="crm-ctwa__label">Facebook Page ID</span>
                            <input type="text" wire:model="pageId" class="crm-ctwa__field" inputmode="numeric" />
                        </label>
                    </div>
                    <div>
                        <button type="button" class="crm-ctwa__btn" wire:click="connect">Use these IDs</button>
                    </div>
                </div>
            @endif
        </section>
    @endif

    @if ($facebookConnected && (! $connected || $changing))
        <section class="crm-ctwa__panel">
            @if ($lookupMessage !== '')
                <p class="crm-ctwa__error">{{ $lookupMessage }}</p>
            @endif

            @if ($adAccountChoices !== [])
                <div>
                    <h3>Ad account</h3>
                    <p class="crm-ctwa__help">Meta charges the card saved on this account. This CRM does not take the payment.</p>
                    <div class="crm-ctwa__choices">
                        @foreach ($adAccountChoices as $account)
                            <button type="button" wire:click="chooseAccount('{{ $account['id'] }}')" @class(['crm-ctwa__choice', 'is-on' => $adAccountId === $account['id']])>
                                <strong>{{ $account['name'] }}</strong>
                                <span>{{ $account['currency'] }} · {{ $account['ready'] ? 'Card is ready' : 'Check the card on Meta' }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($pageChoices !== [])
                <div>
                    <h3>Facebook Page</h3>
                    <p class="crm-ctwa__help">People see the ad on this Page. The reply still comes to the WhatsApp number above.</p>
                    <div class="crm-ctwa__choices">
                        @foreach ($pageChoices as $page)
                            <button type="button" wire:click="choosePage('{{ $page['id'] }}')" @class(['crm-ctwa__choice', 'is-on' => $pageId === $page['id']])>
                                <strong>{{ $page['name'] }}</strong>
                                <span>{{ $page['linked'] ? 'Linked to this WhatsApp' : 'Facebook Page' }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="crm-ctwa__actions">
                @if ($adAccountChoices !== [] && $pageChoices !== [])
                    <button type="button" class="crm-ctwa__btn" wire:click="connect" wire:loading.attr="disabled" wire:target="connect">
                        <span wire:loading.remove wire:target="connect">Use this account</span>
                        <span wire:loading wire:target="connect">Checking Meta…</span>
                    </button>
                @endif
                <button type="button" class="crm-ctwa__btn--ghost" wire:click="lookup" wire:loading.attr="disabled" wire:target="lookup">
                    <span wire:loading.remove wire:target="lookup">Look again</span>
                    <span wire:loading wire:target="lookup">Looking…</span>
                </button>
                <button type="button" class="crm-ctwa__btn--quiet" wire:click="$set('showManual', true)">Type the IDs instead</button>
            </div>

            @if ($showManual)
                <div class="crm-ctwa__manual">
                    <div class="crm-ctwa__row">
                        <label>
                            <span class="crm-ctwa__label">Ad account ID</span>
                            <input type="text" wire:model="adAccountId" class="crm-ctwa__field" inputmode="numeric" />
                        </label>
                        <label>
                            <span class="crm-ctwa__label">Facebook Page ID</span>
                            <input type="text" wire:model="pageId" class="crm-ctwa__field" inputmode="numeric" />
                        </label>
                    </div>
                    <div>
                        <button type="button" class="crm-ctwa__btn" wire:click="connect">Use these IDs</button>
                    </div>
                </div>
            @endif
        </section>
    @endif

    @if ($connected)
        <div class="crm-ctwa__bar">
            <p class="crm-ctwa__help">One photo, one headline, a daily budget. People who message land in the WhatsApp inbox.</p>
            <button type="button" class="crm-ctwa__btn" wire:click="startNewAd">+ New ad</button>
        </div>

        @if ($showComposer)
            <section class="crm-ctwa__composer" x-data="{ localPhoto: '' }">
                <div class="crm-ctwa__composer-head">
                    <div>
                        <h3>{{ $editingAdId ? 'Edit this ad' : 'New ad' }}</h3>
                        <p class="crm-ctwa__help">Nothing is spent until you press Start on the saved ad.</p>
                    </div>
                    <div class="crm-ctwa__actions">
                        <button type="button" class="crm-ctwa__btn--ghost" wire:click="cancelComposer">Cancel</button>
                        <button type="button" class="crm-ctwa__btn" wire:click="createAd" wire:loading.attr="disabled" wire:target="createAd,photo">
                            <span wire:loading.remove wire:target="createAd">{{ $editingAdId ? 'Save changes' : 'Save paused ad' }}</span>
                            <span wire:loading wire:target="createAd">Sending to Meta…</span>
                        </button>
                    </div>
                </div>
                <div class="crm-ctwa__fields">
                    <div class="crm-ctwa__block">
                        <div class="crm-ctwa__block-head">
                            <span class="crm-ctwa__step-no">1</span>
                            <h3>What people see</h3>
                        </div>
                        <div class="crm-ctwa__row">
                            <label>
                                <span class="crm-ctwa__label">Name for the office</span>
                                <input type="text" wire:model.live="name" class="crm-ctwa__field" maxlength="120" placeholder="Class 10 admission" />
                            </label>
                            <label>
                                <span class="crm-ctwa__label">
                                    <span>Headline on the ad</span>
                                    <span class="crm-ctwa__counter">{{ mb_strlen($headline) }}/40</span>
                                </span>
                                <input type="text" wire:model.live="headline" class="crm-ctwa__field" maxlength="40" placeholder="Admissions open" />
                            </label>
                        </div>
                        <label>
                            <span class="crm-ctwa__label">Text under the photo</span>
                            <textarea wire:model.live="primaryText" class="crm-ctwa__area" maxlength="1000" placeholder="Tell parents what the school is offering."></textarea>
                        </label>
                        <div class="crm-ctwa__filebox">
                            <span class="crm-ctwa__label" style="margin-bottom:0;">Photo, JPG or PNG</span>
                            <input type="file" wire:model="photo" accept="image/jpeg,image/png" class="crm-ctwa__fileinput" x-on:change="localPhoto = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : ''" />
                            @if ($editingAdId)
                                <span class="crm-ctwa__help" style="margin-top:0;">Leave this empty to keep the current photo.</span>
                            @endif
                            <span class="crm-ctwa__help" style="margin-top:0;" wire:loading wire:target="photo">Photo is uploading…</span>
                        </div>
                    </div>

                    <div class="crm-ctwa__block">
                        <div class="crm-ctwa__block-head">
                            <span class="crm-ctwa__step-no">2</span>
                            <h3>What the parent sends</h3>
                        </div>
                        <label>
                            <span class="crm-ctwa__label">First line in the WhatsApp chat</span>
                            <input type="text" wire:model.live="welcomeText" class="crm-ctwa__field" maxlength="300" />
                        </label>
                    </div>

                    <div class="crm-ctwa__block">
                        <div class="crm-ctwa__block-head">
                            <span class="crm-ctwa__step-no">3</span>
                            <h3>Who should see it</h3>
                        </div>
                        <div class="crm-ctwa__row">
                            <label>
                                <span class="crm-ctwa__label">Daily budget ({{ $currency === 'INR' ? '₹' : $currency }})</span>
                                <input type="number" min="50" step="1" wire:model.live="dailyBudget" class="crm-ctwa__field" />
                            </label>
                            <div class="crm-ctwa__row">
                                <label>
                                    <span class="crm-ctwa__label">Age from</span>
                                    <input type="number" min="18" max="64" wire:model.live="ageMin" class="crm-ctwa__field" />
                                </label>
                                <label>
                                    <span class="crm-ctwa__label">Age to</span>
                                    <input type="number" min="19" max="65" wire:model.live="ageMax" class="crm-ctwa__field" />
                                </label>
                            </div>
                        </div>
                        <div>
                            <span class="crm-ctwa__label">One city, or leave empty for all of India</span>
                            @if ($cityKey !== '')
                                <div class="crm-ctwa__picked-row">
                                    <p class="crm-ctwa__picked">Selected: {{ $cityName }}. One city is enough.</p>
                                    <button type="button" class="crm-ctwa__btn--quiet" wire:click="clearCity">Choose another city</button>
                                </div>
                            @else
                                <input type="text" class="crm-ctwa__field" placeholder="Type a city, then press one name" x-on:input.debounce.400ms="$wire.searchForCity($event.target.value)" />
                                @if ($cityChoices !== [])
                                    <div class="crm-ctwa__cities">
                                        @foreach ($cityChoices as $choice)
                                            <button type="button" class="crm-ctwa__city" wire:key="city-{{ $choice['key'] }}" wire:click="pickCity('{{ $choice['key'] }}')">{{ $choice['name'] }}{{ ($choice['region'] ?? '') !== '' ? ' · '.$choice['region'] : '' }}</button>
                                        @endforeach
                                    </div>
                                @endif
                            @endif
                        </div>
                    </div>

                    <div class="crm-ctwa__actions">
                        <button type="button" class="crm-ctwa__btn" wire:click="createAd" wire:loading.attr="disabled" wire:target="createAd,photo">
                            <span wire:loading.remove wire:target="createAd">{{ $editingAdId ? 'Save changes' : 'Save paused ad' }}</span>
                            <span wire:loading wire:target="createAd">Sending to Meta…</span>
                        </button>
                        <button type="button" class="crm-ctwa__btn--ghost" wire:click="cancelComposer">Cancel</button>
                    </div>
                </div>

                <aside class="crm-ctwa__preview">
                    <span class="crm-ctwa__preview-kicker">How the ad looks</span>
                    <div class="crm-ctwa__phone" aria-label="Ad preview">
                        <div class="crm-ctwa__phone-top">
                            <span class="crm-ctwa__phone-mark">{{ mb_substr($pageName !== '' ? $pageName : 'P', 0, 1) }}</span>
                            <div>
                                <strong>{{ $pageName !== '' ? $pageName : 'Facebook Page' }}</strong>
                                <span>Sponsored</span>
                            </div>
                        </div>
                        <img x-show="localPhoto !== ''" :src="localPhoto" alt="" class="crm-ctwa__phone-photo" />
                        @if ($photoUrl)
                            <img x-show="localPhoto === ''" src="{{ $photoUrl }}" alt="" class="crm-ctwa__phone-photo" />
                        @else
                            <div x-show="localPhoto === ''" class="crm-ctwa__phone-photo">Add a photo</div>
                        @endif
                        <div class="crm-ctwa__phone-copy">
                            <h4>{{ $headline !== '' ? $headline : 'Headline' }}</h4>
                            <p>{{ $primaryText !== '' ? $primaryText : 'The text parents read under the photo.' }}</p>
                            <div class="crm-ctwa__cta">WhatsApp</div>
                            <div class="crm-ctwa__wa-wrap">
                                <span class="crm-ctwa__wa-label">Parent message preview</span>
                                <div class="crm-ctwa__wa">{{ $welcomeText !== '' ? $welcomeText : 'The first line the parent sends.' }}</div>
                            </div>
                        </div>
                    </div>
                </aside>
            </section>
        @endif

        <section class="crm-ctwa__list">
            @forelse ($ads as $ad)
                <article @class(['crm-ctwa__card', 'is-open' => $openAd && $openAd->id === $ad->id])>
                    <button type="button" class="crm-ctwa__name" wire:click="openAd({{ $ad->id }})">
                        @if ($ad->imageUrl())
                            <img src="{{ $ad->imageUrl() }}" alt="" class="crm-ctwa__photo" />
                        @else
                            <div class="crm-ctwa__photo"></div>
                        @endif
                    </button>
                    <div>
                        <button type="button" class="crm-ctwa__name" wire:click="openAd({{ $ad->id }})">
                            <h3>{{ $ad->name }}</h3>
                        </button>
                        <div class="crm-ctwa__meta">
                            <span @class([
                                'crm-ctwa__pill',
                                'crm-ctwa__pill--active' => $ad->status === 'active',
                                'crm-ctwa__pill--error' => $ad->status === 'error',
                            ])>{{ $ad->statusLabel() }}</span>
                            <span class="crm-ctwa__pill">{{ $ad->budgetLabel() }} / day</span>
                            <span class="crm-ctwa__pill">{{ $ad->audienceLabel() }}</span>
                            <span class="crm-ctwa__pill">{{ $ad->chats_count }} chats</span>
                        </div>
                        <p class="crm-ctwa__help">{{ $ad->headline }}</p>
                        @if ($ad->officeError() !== '')
                            <p class="crm-ctwa__error">{{ $ad->officeError() }}</p>
                        @endif
                        <div class="crm-ctwa__actions">
                            @if ($ad->status === 'error' || ! $ad->meta_ad_id)
                                <button type="button" class="crm-ctwa__btn" wire:click="retryAd({{ $ad->id }})">Try again</button>
                            @elseif ($ad->status === 'active')
                                <button type="button" class="crm-ctwa__btn--ghost" wire:click="pauseAd({{ $ad->id }})">Pause</button>
                            @else
                                <button type="button" class="crm-ctwa__btn" wire:click="startAd({{ $ad->id }})">Start</button>
                            @endif
                            @if ($ad->meta_ad_id)
                                <button type="button" class="crm-ctwa__btn--quiet" wire:click="refreshAd({{ $ad->id }})">Update numbers</button>
                            @endif
                            <button type="button" class="crm-ctwa__btn--quiet" wire:click="editAd({{ $ad->id }})">Edit</button>
                            <button type="button" class="crm-ctwa__btn--quiet crm-ctwa__btn--remove" wire:click="deleteAd({{ $ad->id }})" wire:confirm="Delete this ad? It leaves this screen. If Meta has it, Meta removes it too.">Delete</button>
                        </div>
                    </div>
                    @if ($openAd && $openAd->id === $ad->id && $openChats)
                        <div class="crm-ctwa__detail">
                            <div class="crm-ctwa__report">
                                <div><strong>{{ $openAd->spendLabel() }}</strong><span>Spent</span></div>
                                <div><strong>{{ $openAd->impressions === null ? '—' : $openAd->impressions }}</strong><span>Seen</span></div>
                                <div><strong>{{ $openAd->clicks === null ? '—' : $openAd->clicks }}</strong><span>Taps</span></div>
                                <div><strong>{{ $openAd->chats_count }}</strong><span>Chats</span></div>
                            </div>
                            @if ($openChats->isEmpty())
                                <p class="crm-ctwa__help">No chats from this ad yet.</p>
                            @else
                                <ul class="crm-ctwa__people">
                                    @foreach ($openChats as $chat)
                                        <li>
                                            <strong>{{ $chat->personLabel() }}</strong>
                                            @if ($chat->personLabel() !== $chat->phoneLabel())
                                                <span>{{ $chat->phoneLabel() }}</span>
                                            @endif
                                            <span>{{ $chat->created_at?->timezone(config('app.timezone'))->format('d M, g:i A') }}</span>
                                            <a href="{{ $inboxUrl }}?phone={{ urlencode((string) $chat->phone) }}">Open chat</a>
                                            @if ($chat->enquiry?->student_id)
                                                <a href="{{ \App\Filament\Pages\StudentProfilePage::getUrl(['record' => $chat->enquiry->student_id]) }}">Open lead</a>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                                @if ($openChats->lastPage() > 1)
                                    <div class="crm-ctwa__pages">
                                        <button type="button" class="crm-ctwa__btn--ghost" wire:click="setChatPage({{ $chatPage - 1 }})" @disabled($chatPage <= 1)>Previous</button>
                                        <span class="crm-ctwa__help">Page {{ $openChats->currentPage() }} of {{ $openChats->lastPage() }} · {{ $openChats->total() }} leads</span>
                                        <button type="button" class="crm-ctwa__btn--ghost" wire:click="setChatPage({{ $chatPage + 1 }})" @disabled($chatPage >= $openChats->lastPage())>Next</button>
                                    </div>
                                @endif
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <p class="crm-ctwa__empty">No ads yet. Press New ad. It stays paused until you press Start.</p>
            @endforelse
        </section>
    @endif
</div>
