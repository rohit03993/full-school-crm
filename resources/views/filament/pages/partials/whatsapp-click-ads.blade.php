<style>
    .crm-ctwa { display: flex; flex-direction: column; gap: 1rem; max-width: 68rem; }
    .crm-ctwa__note, .crm-ctwa__card, .crm-ctwa__composer {
        border: 1px solid #e7e5e4; border-radius: 1rem; background: #fff;
    }
    .dark .crm-ctwa__note, .dark .crm-ctwa__card, .dark .crm-ctwa__composer {
        border-color: #3f3f46; background: #18181b;
    }
    .crm-ctwa__note { display: flex; gap: 0.75rem; align-items: flex-start; padding: 0.9rem 1rem; }
    .crm-ctwa__note p, .crm-ctwa__help { margin: 0.2rem 0 0; color: #57534e; line-height: 1.45; font-size: 0.92rem; }
    .dark .crm-ctwa__note p, .dark .crm-ctwa__help { color: #a1a1aa; }
    .crm-ctwa__note strong, .crm-ctwa__card h3, .crm-ctwa__composer h3 { margin: 0; color: #1c1917; }
    .dark .crm-ctwa__note strong, .dark .crm-ctwa__card h3, .dark .crm-ctwa__composer h3 { color: #fafafa; }
    .crm-ctwa__dot { width: 0.7rem; height: 0.7rem; margin-top: 0.35rem; border-radius: 99px; background: #16a34a; flex: none; }
    .crm-ctwa__dot--wait { background: #d97706; }
    .crm-ctwa__connect { display: grid; grid-template-columns: 1fr 1fr auto; gap: 0.75rem; align-items: end; padding: 1rem; }
    .crm-ctwa__composer { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(16rem, 0.8fr); gap: 1rem; padding: 1rem; }
    .crm-ctwa__fields { display: grid; gap: 0.75rem; }
    .crm-ctwa__row { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
    .crm-ctwa__label { display: block; margin-bottom: 0.28rem; font-size: 0.78rem; font-weight: 650; color: #78716c; }
    .dark .crm-ctwa__label { color: #a1a1aa; }
    .crm-ctwa__field, .crm-ctwa__area {
        width: 100%; border: 1px solid #e7e5e4; border-radius: 0.7rem; background: #fff;
        padding: 0.55rem 0.7rem; font: inherit; color: #1c1917;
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
    .crm-ctwa__actions { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; }
    .crm-ctwa__list { display: grid; gap: 0.75rem; }
    .crm-ctwa__card { display: grid; grid-template-columns: 7.5rem minmax(0, 1fr); gap: 0.9rem; padding: 0.9rem; }
    .crm-ctwa__photo, .crm-ctwa__phone-photo {
        width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 0.8rem; background: #f5f5f4;
    }
    .crm-ctwa__meta { display: flex; flex-wrap: wrap; gap: 0.4rem; margin: 0.35rem 0; }
    .crm-ctwa__pill, .crm-ctwa__stat {
        border-radius: 99px; padding: 0.15rem 0.55rem; font-size: 0.75rem; font-weight: 650;
        background: #f5f5f4; color: #44403c;
    }
    .dark .crm-ctwa__pill, .dark .crm-ctwa__stat { background: #27272a; color: #e4e4e7; }
    .crm-ctwa__pill--active { background: #dcfce7; color: #166534; }
    .crm-ctwa__pill--error { background: #fee2e2; color: #991b1b; }
    .crm-ctwa__stats { display: flex; flex-wrap: wrap; gap: 0.4rem; margin: 0.45rem 0 0.7rem; }
    .crm-ctwa__error { margin: 0.35rem 0 0.6rem; color: #b91c1c; font-size: 0.88rem; }
    .crm-ctwa__phone {
        border: 10px solid #1c1917; border-radius: 1.6rem; padding: 0.7rem; background: #fafaf9;
    }
    .dark .crm-ctwa__phone { border-color: #09090b; background: #27272a; }
    .crm-ctwa__phone-photo { display: grid; place-items: center; color: #a8a29e; font-size: 0.8rem; }
    .crm-ctwa__phone h4 { margin: 0.55rem 0 0.2rem; font-size: 0.95rem; }
    .crm-ctwa__phone p { margin: 0; color: #57534e; font-size: 0.82rem; line-height: 1.4; }
    .crm-ctwa__wa {
        margin-top: 0.7rem; border-radius: 0.8rem; background: #dcfce7; color: #14532d;
        padding: 0.55rem 0.65rem; font-size: 0.8rem;
    }
    .crm-ctwa__empty { margin: 0; color: #78716c; }
    @media (max-width: 800px) {
        .crm-ctwa__connect, .crm-ctwa__composer, .crm-ctwa__card, .crm-ctwa__row { grid-template-columns: 1fr; }
    }
</style>

<div class="crm-ctwa">
    <section class="crm-ctwa__note">
        <span class="crm-ctwa__dot {{ $connected ? '' : 'crm-ctwa__dot--wait' }}"></span>
        <div>
            @if ($connected)
                <strong>Connected. {{ $accountName }} · {{ $pageName }}</strong>
                <p>Meta charges the {{ $currency }} ad account when people see the ad. This screen does not take the payment. A new ad stays paused until you press Start.</p>
            @else
                <strong>Connect the Meta ad account once</strong>
                <p>Use the same WhatsApp token from WhatsApp setup. The token also needs Meta’s ads permission. The Facebook Page must be linked to this WhatsApp number. The card stays in Meta Ads billing.</p>
            @endif
        </div>
    </section>

    <section class="crm-ctwa__card">
        <div class="crm-ctwa__connect">
            <label>
                <span class="crm-ctwa__label">Ad account ID</span>
                <input type="text" wire:model="adAccountId" class="crm-ctwa__field" placeholder="Numbers only" />
            </label>
            <label>
                <span class="crm-ctwa__label">Facebook Page ID</span>
                <input type="text" wire:model="pageId" class="crm-ctwa__field" placeholder="Numbers only" />
            </label>
            <button type="button" wire:click="connect" class="crm-ctwa__btn" wire:loading.attr="disabled" wire:target="connect">
                <span wire:loading.remove wire:target="connect">{{ $connected ? 'Check again' : 'Connect' }}</span>
                <span wire:loading wire:target="connect">Checking Meta…</span>
            </button>
        </div>
    </section>

    @if ($connected)
        <div class="crm-ctwa__actions">
            <button type="button" class="crm-ctwa__btn" wire:click="$set('showComposer', true)">New ad</button>
            <p class="crm-ctwa__help">One photo, one headline, a daily budget. People who message land in the WhatsApp inbox.</p>
        </div>

        @if ($showComposer)
            <section class="crm-ctwa__composer">
                <div class="crm-ctwa__fields">
                    <h3>New ad</h3>
                    <label>
                        <span class="crm-ctwa__label">Name for the office</span>
                        <input type="text" wire:model.live="name" class="crm-ctwa__field" maxlength="120" placeholder="Class 10 admission" />
                    </label>
                    <label>
                        <span class="crm-ctwa__label">Headline on the ad (40 letters)</span>
                        <input type="text" wire:model.live="headline" class="crm-ctwa__field" maxlength="40" placeholder="Admissions open" />
                    </label>
                    <label>
                        <span class="crm-ctwa__label">Text under the photo</span>
                        <textarea wire:model.live="primaryText" class="crm-ctwa__area" maxlength="1000" placeholder="Tell parents what the school is offering."></textarea>
                    </label>
                    <label>
                        <span class="crm-ctwa__label">First line the parent sends in WhatsApp</span>
                        <input type="text" wire:model.live="welcomeText" class="crm-ctwa__field" maxlength="300" />
                    </label>
                    <div class="crm-ctwa__row">
                        <label>
                            <span class="crm-ctwa__label">Daily budget ({{ $currency === 'INR' ? '₹' : $currency }})</span>
                            <input type="number" min="50" step="1" wire:model.live="dailyBudget" class="crm-ctwa__field" />
                        </label>
                        <label>
                            <span class="crm-ctwa__label">Photo, JPG or PNG</span>
                            <input type="file" wire:model="photo" accept="image/jpeg,image/png" class="crm-ctwa__field" />
                        </label>
                    </div>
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
                        <span class="crm-ctwa__label">City, or leave empty for all of India</span>
                        <input type="text" wire:model.live.debounce.400ms="cityQuery" class="crm-ctwa__field" placeholder="Type a city" />
                        @if ($cityKey !== '')
                            <button type="button" class="crm-ctwa__btn--quiet" wire:click="clearCity">Use all of India</button>
                        @endif
                        @if ($cityChoices !== [])
                            <div class="crm-ctwa__cities">
                                @foreach ($cityChoices as $choice)
                                    <button type="button" class="crm-ctwa__city" wire:click='pickCity(@js($choice["key"]), @js($choice["name"]))'>{{ $choice['name'] }}</button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div class="crm-ctwa__actions">
                        <button type="button" class="crm-ctwa__btn" wire:click="createAd" wire:loading.attr="disabled" wire:target="createAd,photo">
                            <span wire:loading.remove wire:target="createAd">Save paused ad</span>
                            <span wire:loading wire:target="createAd">Sending to Meta…</span>
                        </button>
                        <button type="button" class="crm-ctwa__btn--ghost" wire:click="$set('showComposer', false)">Cancel</button>
                    </div>
                    <p class="crm-ctwa__help">Nothing is spent until you press Start on the saved ad.</p>
                </div>
                <aside class="crm-ctwa__phone" aria-label="Ad preview">
                    @if ($photoUrl)
                        <img src="{{ $photoUrl }}" alt="" class="crm-ctwa__phone-photo" />
                    @else
                        <div class="crm-ctwa__phone-photo">Photo</div>
                    @endif
                    <h4>{{ $headline !== '' ? $headline : 'Headline' }}</h4>
                    <p>{{ $primaryText !== '' ? $primaryText : 'The text parents read under the photo.' }}</p>
                    <div class="crm-ctwa__wa">WhatsApp · {{ $welcomeText !== '' ? $welcomeText : 'First chat line' }}</div>
                </aside>
            </section>
        @endif

        <section class="crm-ctwa__list">
            @forelse ($ads as $ad)
                <article class="crm-ctwa__card">
                    @if ($ad->imageUrl())
                        <img src="{{ $ad->imageUrl() }}" alt="" class="crm-ctwa__photo" />
                    @else
                        <div class="crm-ctwa__photo"></div>
                    @endif
                    <div>
                        <h3>{{ $ad->name }}</h3>
                        <div class="crm-ctwa__meta">
                            <span @class([
                                'crm-ctwa__pill',
                                'crm-ctwa__pill--active' => $ad->status === 'active',
                                'crm-ctwa__pill--error' => $ad->status === 'error',
                            ])>{{ $ad->statusLabel() }}</span>
                            <span class="crm-ctwa__pill">{{ $ad->budgetLabel() }} / day</span>
                            <span class="crm-ctwa__pill">{{ $ad->audienceLabel() }}</span>
                        </div>
                        <p class="crm-ctwa__help">{{ $ad->headline }}</p>
                        @if ($ad->last_error)
                            <p class="crm-ctwa__error">{{ $ad->last_error }}</p>
                        @endif
                        <div class="crm-ctwa__stats">
                            <span class="crm-ctwa__stat">Spent {{ $ad->spendLabel() }}</span>
                            <span class="crm-ctwa__stat">{{ $ad->impressions ?? '—' }} seen</span>
                            <span class="crm-ctwa__stat">{{ $ad->clicks ?? '—' }} taps</span>
                            <span class="crm-ctwa__stat">{{ $ad->chats_count }} chats</span>
                        </div>
                        <div class="crm-ctwa__actions">
                            @if ($ad->status === 'error' || ! $ad->meta_ad_id)
                                <button type="button" class="crm-ctwa__btn" wire:click="retryAd({{ $ad->id }})">Try again</button>
                            @elseif ($ad->status === 'active')
                                <button type="button" class="crm-ctwa__btn--ghost" wire:click="pauseAd({{ $ad->id }})">Pause</button>
                            @else
                                <button type="button" class="crm-ctwa__btn" wire:click="startAd({{ $ad->id }})">Start</button>
                            @endif
                            @if ($ad->meta_ad_id)
                                <button type="button" class="crm-ctwa__btn--ghost" wire:click="refreshAd({{ $ad->id }})">Update numbers</button>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <p class="crm-ctwa__empty">No ads yet. Press New ad. It stays paused until you press Start.</p>
            @endforelse
        </section>
    @endif
</div>
