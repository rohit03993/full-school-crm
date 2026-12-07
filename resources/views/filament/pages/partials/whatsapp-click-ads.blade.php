<style>
    .crm-ctwa { display: flex; flex-direction: column; gap: 1rem; width: 100%; max-width: 68rem; }
    .crm-ctwa__note, .crm-ctwa__panel, .crm-ctwa__card, .crm-ctwa__composer {
        border: 1px solid #e7e5e4; border-radius: 1rem; background: #fff;
        box-shadow: 0 1px 2px rgba(28, 25, 23, 0.04);
    }
    .dark .crm-ctwa__note, .dark .crm-ctwa__panel, .dark .crm-ctwa__card, .dark .crm-ctwa__composer {
        border-color: #3f3f46; background: #18181b;
    }
    .crm-ctwa__note { display: flex; gap: 0.75rem; align-items: flex-start; padding: 0.9rem 1rem; }
    .crm-ctwa__note p, .crm-ctwa__help { margin: 0.2rem 0 0; color: #57534e; line-height: 1.45; font-size: 0.92rem; }
    .dark .crm-ctwa__note p, .dark .crm-ctwa__help { color: #a1a1aa; }
    .crm-ctwa__note strong, .crm-ctwa__panel h3, .crm-ctwa__card h3, .crm-ctwa__composer h3 { margin: 0; color: #1c1917; }
    .dark .crm-ctwa__note strong, .dark .crm-ctwa__panel h3, .dark .crm-ctwa__card h3, .dark .crm-ctwa__composer h3 { color: #fafafa; }
    .crm-ctwa__dot { width: 0.7rem; height: 0.7rem; margin-top: 0.35rem; border-radius: 99px; background: #16a34a; flex: none; }
    .crm-ctwa__dot--wait { background: #d97706; }
    .crm-ctwa__panel { display: flex; flex-direction: column; gap: 1rem; padding: 1.1rem 1.15rem; }
    .crm-ctwa__choices { display: grid; gap: 0.55rem; margin-top: 0.55rem; }
    .crm-ctwa__choice {
        display: flex; align-items: center; justify-content: space-between; gap: 1rem;
        width: 100%; text-align: left; border: 1px solid #e7e5e4; border-radius: 0.85rem;
        background: #fff; padding: 0.85rem 1rem; cursor: pointer; font: inherit; color: #1c1917;
    }
    .dark .crm-ctwa__choice { border-color: #3f3f46; background: #09090b; color: #fafafa; }
    .crm-ctwa__choice.is-on { border-color: #ea580c; background: #fff7ed; }
    .dark .crm-ctwa__choice.is-on { background: #431407; }
    .crm-ctwa__choice strong { display: block; font-size: 0.98rem; }
    .crm-ctwa__choice span { color: #78716c; font-size: 0.82rem; }
    .dark .crm-ctwa__choice span { color: #a1a1aa; }
    .crm-ctwa__fb {
        display: inline-flex; align-items: center; justify-content: center;
        border-radius: 0.7rem; padding: 0.7rem 1rem; font-weight: 700;
        background: #1877f2; color: #fff; text-decoration: none;
    }
    .crm-ctwa__uri {
        margin: 0.35rem 0 0; padding: 0.55rem 0.7rem; border-radius: 0.7rem;
        background: #f5f5f4; color: #44403c; font-size: 0.82rem; word-break: break-all;
    }
    .dark .crm-ctwa__uri { background: #27272a; color: #e4e4e7; }
    .crm-ctwa__ok { margin: 0; color: #166534; }
    .crm-ctwa__manual { display: grid; gap: 0.75rem; }
    .crm-ctwa__composer {
        display: grid; grid-template-columns: minmax(0, 1fr) 19rem; gap: 1.25rem;
        align-items: start; padding: 1.1rem;
    }
    .crm-ctwa__fields { display: grid; gap: 0.85rem; align-content: start; }
    .crm-ctwa__block {
        display: grid; gap: 0.75rem; padding: 0.9rem; border-radius: 0.9rem; background: #fafaf9;
    }
    .dark .crm-ctwa__block { background: #09090b; }
    .crm-ctwa__block h3 { font-size: 0.95rem; }
    .crm-ctwa__row { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
    .crm-ctwa__label { display: block; margin-bottom: 0.28rem; font-size: 0.78rem; font-weight: 650; color: #78716c; }
    .dark .crm-ctwa__label { color: #a1a1aa; }
    .crm-ctwa__field, .crm-ctwa__area {
        width: 100%; border: 1px solid #e7e5e4; border-radius: 0.7rem; background: #fff;
        padding: 0.62rem 0.75rem; font: inherit; color: #1c1917;
    }
    .crm-ctwa__field:focus, .crm-ctwa__area:focus {
        outline: 2px solid #fdba74; border-color: #ea580c;
    }
    .dark .crm-ctwa__field, .dark .crm-ctwa__area { border-color: #3f3f46; background: #09090b; color: #fafafa; }
    .crm-ctwa__area { min-height: 5.2rem; resize: vertical; }
    .crm-ctwa__cities { display: flex; flex-direction: column; margin-top: 0.35rem; border: 1px solid #e7e5e4; border-radius: 0.7rem; overflow: hidden; }
    .dark .crm-ctwa__cities { border-color: #3f3f46; }
    .crm-ctwa__city, .crm-ctwa__btn, .crm-ctwa__btn--ghost, .crm-ctwa__btn--quiet {
        border: 0; font: inherit; cursor: pointer;
    }
    .crm-ctwa__city { text-align: left; padding: 0.5rem 0.7rem; background: #fff; color: #1c1917; }
    .dark .crm-ctwa__city { background: #09090b; color: #fafafa; }
    .crm-ctwa__city:hover { background: #fff7ed; }
    .crm-ctwa__btn, .crm-ctwa__btn--ghost, .crm-ctwa__btn--quiet {
        border-radius: 0.7rem; padding: 0.55rem 0.9rem; font-weight: 650;
    }
    .crm-ctwa__btn { background: var(--primary-600, #ea580c); color: #fff; }
    .crm-ctwa__btn--ghost { background: #fff; color: #1c1917; border: 1px solid #e7e5e4; }
    .dark .crm-ctwa__btn--ghost { background: #09090b; color: #fafafa; border-color: #3f3f46; }
    .crm-ctwa__btn--quiet { background: transparent; color: #57534e; padding-left: 0; }
    .crm-ctwa__btn--remove { margin-left: auto; color: #b91c1c; }
    .crm-ctwa__actions { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; }
    .crm-ctwa__bar, .crm-ctwa__tools {
        display: flex; flex-wrap: wrap; align-items: center; gap: 0.45rem 0.9rem;
    }
    .crm-ctwa__bar { justify-content: space-between; }
    .crm-ctwa__bar .crm-ctwa__help, .crm-ctwa__tools .crm-ctwa__help { margin: 0; }
    .crm-ctwa__picked {
        display: inline-flex; width: fit-content; margin: 0; padding: 0.45rem 0.7rem;
        border-radius: 0.7rem; background: #fff7ed; color: #9a3412; font-weight: 650;
    }
    .dark .crm-ctwa__picked { background: #431407; color: #fdba74; }
    .crm-ctwa__composer-head { grid-column: 1 / -1; display: grid; gap: 0.2rem; }
    .crm-ctwa__list { display: grid; gap: 0.75rem; }
    .crm-ctwa__card {
        display: grid; grid-template-columns: 8.5rem minmax(0, 1fr); gap: 1rem;
        align-items: start; padding: 1rem;
    }
    .crm-ctwa__photo {
        width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 0.85rem; background: #f5f5f4;
    }
    .crm-ctwa__card .crm-ctwa__actions {
        margin-top: 0.15rem; padding-top: 0.7rem; border-top: 1px solid #e7e5e4;
    }
    .dark .crm-ctwa__card .crm-ctwa__actions { border-top-color: #3f3f46; }
    .crm-ctwa__meta { display: flex; flex-wrap: wrap; gap: 0.4rem; margin: 0.35rem 0; }
    .crm-ctwa__pill, .crm-ctwa__stat {
        border-radius: 99px; padding: 0.15rem 0.55rem; font-size: 0.75rem; font-weight: 650;
        background: #f5f5f4; color: #44403c;
    }
    .dark .crm-ctwa__pill, .dark .crm-ctwa__stat { background: #27272a; color: #e4e4e7; }
    .crm-ctwa__pill--active { background: #dcfce7; color: #166534; }
    .crm-ctwa__pill--error { background: #fee2e2; color: #991b1b; }
    .crm-ctwa__stats { display: flex; flex-wrap: wrap; gap: 0.4rem; margin: 0.45rem 0 0.7rem; }
    .crm-ctwa__report {
        display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0.45rem; margin: 0.55rem 0 0.75rem;
    }
    .crm-ctwa__report div {
        display: grid; gap: 0.12rem; padding: 0.5rem 0.55rem; border-radius: 0.75rem; background: #f5f5f4;
    }
    .dark .crm-ctwa__report div { background: #27272a; }
    .crm-ctwa__report strong { font-size: 0.98rem; color: #1c1917; }
    .dark .crm-ctwa__report strong { color: #fafafa; }
    .crm-ctwa__report span { font-size: 0.72rem; font-weight: 650; color: #78716c; }
    .dark .crm-ctwa__report span { color: #a1a1aa; }
    .crm-ctwa__name {
        border: 0; padding: 0; background: transparent; text-align: left; cursor: pointer; font: inherit;
    }
    .crm-ctwa__card > .crm-ctwa__name { width: 100%; }
    .crm-ctwa__name:hover h3 { color: #c2410c; }
    .crm-ctwa__card.is-open { border-color: #fdba74; }
    .crm-ctwa__detail {
        grid-column: 1 / -1; display: grid; gap: 0.7rem; padding-top: 0.2rem;
    }
    .crm-ctwa__pages { display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: center; }
    .crm-ctwa__pages button:disabled { opacity: 0.4; cursor: default; }
    .crm-ctwa__people { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.45rem; }
    .crm-ctwa__people li { display: flex; flex-wrap: wrap; gap: 0.25rem 0.75rem; align-items: baseline; }
    .crm-ctwa__people a { color: #c2410c; font-weight: 650; text-decoration: none; }
    .crm-ctwa__people span { color: #78716c; font-size: 0.78rem; }
    .dark .crm-ctwa__people span { color: #a1a1aa; }
    .crm-ctwa__preview { position: sticky; top: 1rem; display: grid; gap: 0.45rem; }
    .crm-ctwa__phone {
        border: 1px solid #e7e5e4; border-radius: 1.15rem; overflow: hidden; background: #fff;
        box-shadow: 0 10px 24px rgba(28, 25, 23, 0.08);
    }
    .dark .crm-ctwa__phone { border-color: #3f3f46; background: #18181b; }
    .crm-ctwa__phone-top {
        display: flex; align-items: center; gap: 0.55rem; padding: 0.7rem 0.75rem 0.35rem;
    }
    .crm-ctwa__phone-mark {
        display: grid; place-items: center; width: 2rem; height: 2rem; border-radius: 99px;
        background: #ffedd5; color: #c2410c; font-size: 0.85rem; font-weight: 700; flex: none;
    }
    .crm-ctwa__phone-top strong { display: block; font-size: 0.84rem; }
    .crm-ctwa__phone-top span { color: #a8a29e; font-size: 0.72rem; }
    .crm-ctwa__phone-photo {
        display: block; width: 100%; height: 14rem; object-fit: cover;
        background: #f5f5f4; color: #a8a29e; font-size: 0.8rem;
    }
    div.crm-ctwa__phone-photo { display: grid; place-items: center; }
    .crm-ctwa__phone-copy { padding: 0.7rem 0.8rem 0.85rem; }
    .crm-ctwa__phone h4 { margin: 0 0 0.25rem; font-size: 0.98rem; }
    .crm-ctwa__phone p { margin: 0; color: #57534e; font-size: 0.82rem; line-height: 1.4; }
    .crm-ctwa__cta {
        display: flex; align-items: center; justify-content: center; margin-top: 0.7rem;
        border-radius: 0.55rem; background: #25d366; color: #fff; font-size: 0.8rem; font-weight: 700;
        padding: 0.45rem 0.6rem;
    }
    .crm-ctwa__wa {
        margin-top: 0.65rem; border-radius: 0.8rem; background: #dcfce7; color: #14532d;
        padding: 0.55rem 0.65rem; font-size: 0.8rem; line-height: 1.35;
    }
    .crm-ctwa__empty { margin: 0; color: #78716c; }
    @media (max-width: 800px) {
        .crm-ctwa__connect, .crm-ctwa__composer, .crm-ctwa__card, .crm-ctwa__row { grid-template-columns: 1fr; }
        .crm-ctwa__report { grid-template-columns: 1fr 1fr; }
    }
</style>

<div class="crm-ctwa">
    <section class="crm-ctwa__note">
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
            <button type="button" class="crm-ctwa__btn--quiet" wire:click="$set('showManual', true)">Type the IDs instead</button>
            @if ($showManual)
                <div class="crm-ctwa__manual">
                    <label>
                        <span class="crm-ctwa__label">Ad account ID</span>
                        <input type="text" wire:model="adAccountId" class="crm-ctwa__field" inputmode="numeric" />
                    </label>
                    <label>
                        <span class="crm-ctwa__label">Facebook Page ID</span>
                        <input type="text" wire:model="pageId" class="crm-ctwa__field" inputmode="numeric" />
                    </label>
                    <button type="button" class="crm-ctwa__btn" wire:click="connect">Use these IDs</button>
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
                    <label>
                        <span class="crm-ctwa__label">Ad account ID</span>
                        <input type="text" wire:model="adAccountId" class="crm-ctwa__field" inputmode="numeric" />
                    </label>
                    <label>
                        <span class="crm-ctwa__label">Facebook Page ID</span>
                        <input type="text" wire:model="pageId" class="crm-ctwa__field" inputmode="numeric" />
                    </label>
                    <button type="button" class="crm-ctwa__btn" wire:click="connect">Use these IDs</button>
                </div>
            @endif
        </section>
    @else
        <div class="crm-ctwa__tools">
            <button type="button" class="crm-ctwa__btn--ghost" wire:click="startChange">Change ad account</button>
            @if ($facebookConnected)
                <span class="crm-ctwa__help">Facebook: {{ $facebookName !== '' ? $facebookName : 'connected' }}</span>
                <button type="button" class="crm-ctwa__btn--quiet" wire:click="disconnectFacebook">Remove Facebook login</button>
            @endif
        </div>
    @endif

    @if ($connected)
        <div class="crm-ctwa__bar">
            <button type="button" class="crm-ctwa__btn" wire:click="startNewAd">New ad</button>
            <p class="crm-ctwa__help">One photo, one headline, a daily budget. People who message land in the WhatsApp inbox.</p>
        </div>

        @if ($showComposer)
            <section class="crm-ctwa__composer" x-data="{ localPhoto: '' }">
                <div class="crm-ctwa__composer-head">
                    <h3>{{ $editingAdId ? 'Edit this ad' : 'New ad' }}</h3>
                    <p class="crm-ctwa__help">Nothing is spent until you press Start on the saved ad.</p>
                </div>
                <div class="crm-ctwa__fields">
                    <div class="crm-ctwa__block">
                        <h3>What people see</h3>
                    <label>
                        <span class="crm-ctwa__label">Name for the office</span>
                        <input type="text" wire:model.live="name" class="crm-ctwa__field" maxlength="120" placeholder="Class 10 admission" />
                    </label>
                    <label>
                        <span class="crm-ctwa__label">Headline on the ad · {{ mb_strlen($headline) }}/40</span>
                        <input type="text" wire:model.live="headline" class="crm-ctwa__field" maxlength="40" placeholder="Admissions open" />
                    </label>
                    <label>
                        <span class="crm-ctwa__label">Text under the photo</span>
                        <textarea wire:model.live="primaryText" class="crm-ctwa__area" maxlength="1000" placeholder="Tell parents what the school is offering."></textarea>
                    </label>
                    <label>
                        <span class="crm-ctwa__label">Photo, JPG or PNG</span>
                        <input type="file" wire:model="photo" accept="image/jpeg,image/png" class="crm-ctwa__field" x-on:change="localPhoto = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : ''" />
                        @if ($editingAdId)
                            <span class="crm-ctwa__help">Leave this empty to keep the current photo.</span>
                        @endif
                        <span class="crm-ctwa__help" wire:loading wire:target="photo">Photo is uploading…</span>
                    </label>
                    </div>
                    <div class="crm-ctwa__block">
                        <h3>What the parent sends</h3>
                        <label>
                            <span class="crm-ctwa__label">First line in the WhatsApp chat</span>
                            <input type="text" wire:model.live="welcomeText" class="crm-ctwa__field" maxlength="300" />
                        </label>
                    </div>
                    <div class="crm-ctwa__block">
                        <h3>Who should see it</h3>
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
                        <div>
                            <span class="crm-ctwa__label">One city, or leave empty for all of India</span>
                            @if ($cityKey !== '')
                                <p class="crm-ctwa__picked">Selected: {{ $cityName }}. One city is enough.</p>
                                <button type="button" class="crm-ctwa__btn--quiet" wire:click="clearCity">Choose another city</button>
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
                    <span class="crm-ctwa__label">How the ad looks</span>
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
                            <div class="crm-ctwa__wa">{{ $welcomeText !== '' ? $welcomeText : 'The first line the parent sends.' }}</div>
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
