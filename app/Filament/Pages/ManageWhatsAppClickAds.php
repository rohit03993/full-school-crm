<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Filament\Concerns\RequiresCrmPermission;
use App\Models\Setting;
use App\Models\WhatsAppClickAd;
use App\Services\AuditService;
use App\Services\WhatsAppAdsFacebookLoginService;
use App\Services\WhatsAppClickAdService;
use App\Support\CrmNavigation;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use UnitEnum;

class ManageWhatsAppClickAds extends Page
{
    use RequiresCrmPermission;
    use WithFileUploads;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $slug = 'whatsapp-ads';

    protected static ?string $title = 'WhatsApp ads';

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_META_WHATSAPP;

    public string $adAccountId = '';

    public string $pageId = '';

    public string $lookupMessage = '';

    public string $whatsappName = '';

    public string $whatsappPhone = '';

    /** @var list<array{id: string, name: string, currency: string, ready: bool}> */
    public array $adAccountChoices = [];

    /** @var list<array{id: string, name: string, linked: bool}> */
    public array $pageChoices = [];

    public bool $showManual = false;

    public bool $changing = false;

    public bool $showComposer = false;

    public ?int $editingAdId = null;

    public ?int $openAdId = null;

    public int $chatPage = 1;

    public string $name = '';

    public string $headline = '';

    public string $primaryText = '';

    public string $welcomeText = 'Hi! I want to know about admission.';

    public string $dailyBudget = '200';

    public int $ageMin = 18;

    public int $ageMax = 65;

    public string $cityQuery = '';

    public string $cityKey = '';

    public string $cityName = '';

    /** @var list<array{key: string, name: string}> */
    public array $cityChoices = [];

    public $photo = null;

    protected static function requiredCrmPermission(): CrmPermission
    {
        return CrmPermission::MetaWhatsappSettings;
    }

    protected static function requiredLicenseFeature(): ?LicenseFeature
    {
        return LicenseFeature::WhatsApp;
    }

    public function getSubheading(): ?string
    {
        return 'Facebook and Instagram ads that open a WhatsApp chat. Meta charges the card saved on Meta.';
    }

    public string $facebookNotice = '';

    public string $facebookNoticeTone = '';

    public string $facebookConfigId = '';

    public function mount(WhatsAppClickAdService $ads, WhatsAppAdsFacebookLoginService $facebook): void
    {
        $this->adAccountId = (string) Setting::getValue('meta_whatsapp.ad_account_id', '');
        $this->pageId = (string) Setting::getValue('meta_whatsapp.page_id', '');
        $this->facebookConfigId = $facebook->loginConfigId();

        if ($success = session('whatsapp_ads_facebook_success')) {
            $this->facebookNotice = (string) $success;
            $this->facebookNoticeTone = 'ok';
        }

        if ($error = session('whatsapp_ads_facebook_error')) {
            $this->facebookNotice = (string) $error;
            $this->facebookNoticeTone = 'bad';
        }

        if (! $ads->isConnected() && $facebook->hasLogin()) {
            $this->lookup($ads);
        }
    }

    public function lookup(WhatsAppClickAdService $ads): void
    {
        $found = $ads->discover();
        $this->lookupMessage = $found['message'];
        $this->whatsappName = $found['whatsapp_name'];
        $this->whatsappPhone = $found['phone'];
        $this->adAccountChoices = $found['ad_accounts'];
        $this->pageChoices = $found['pages'];
        $this->preselect();
    }

    public function startChange(WhatsAppClickAdService $ads): void
    {
        $this->changing = true;
        $this->lookup($ads);
    }

    public function saveFacebookConfig(): void
    {
        $id = preg_replace('/\D+/', '', $this->facebookConfigId) ?? '';
        Setting::setValue('meta_whatsapp.ads_login_config_id', $id, 'meta_whatsapp');
        $this->facebookConfigId = $id;
        Notification::make()->title('Configuration ID saved. Press Continue with Facebook.')->success()->send();
    }

    public function disconnectFacebook(WhatsAppAdsFacebookLoginService $facebook, AuditService $audit): void
    {
        $facebook->disconnect();
        $this->adAccountChoices = [];
        $this->pageChoices = [];
        $this->lookupMessage = '';
        $this->whatsappName = '';
        $this->whatsappPhone = '';
        $audit->log(
            action: 'WhatsApp ads Facebook disconnected',
            user: Auth::user(),
        );
        Notification::make()->title('Facebook login removed. The WhatsApp message connection is unchanged.')->success()->send();
    }

    public function chooseAccount(string $id): void
    {
        $this->adAccountId = preg_replace('/\D+/', '', $id) ?? '';
    }

    public function choosePage(string $id): void
    {
        $this->pageId = preg_replace('/\D+/', '', $id) ?? '';
    }

    public function connect(WhatsAppClickAdService $ads): void
    {
        $result = $ads->connect($this->adAccountId, $this->pageId);
        $notice = Notification::make()->title($result['message']);

        if ($result['ok']) {
            $this->adAccountId = $ads->adAccountId();
            $this->pageId = $ads->pageId();
            $this->changing = false;
            $this->showManual = false;
            $notice->success();
        } else {
            $notice->danger();
        }

        $notice->send();
    }

    public function updatedCityQuery(WhatsAppClickAdService $ads): void
    {
        if ($this->cityKey !== '') {
            $this->cityChoices = [];

            return;
        }

        $this->cityChoices = $ads->searchCities($this->cityQuery);
    }

    public function searchForCity(string $typed, WhatsAppClickAdService $ads): void
    {
        if ($this->cityKey !== '') {
            return;
        }

        $this->cityQuery = trim($typed);
        $this->cityChoices = $ads->searchCities($this->cityQuery);
    }

    public function pickCity(string $key, string $name = ''): void
    {
        $key = trim($key);

        if ($name === '') {
            foreach ($this->cityChoices as $choice) {
                if ((string) ($choice['key'] ?? '') === $key) {
                    $name = (string) ($choice['name'] ?? '');
                    break;
                }
            }
        }

        if ($key === '' || $name === '') {
            return;
        }

        $this->cityKey = $key;
        $this->cityName = $name;
        $this->cityQuery = '';
        $this->cityChoices = [];
    }

    public function clearCity(): void
    {
        $this->cityKey = '';
        $this->cityName = '';
        $this->cityQuery = '';
        $this->cityChoices = [];
    }

    public function startNewAd(): void
    {
        $this->photo = null;
        $this->resetComposer();
        $this->showComposer = true;
    }

    public function editAd(int $adId): void
    {
        $ad = $this->findAd($adId);

        if (! $ad) {
            return;
        }

        $major = $ad->daily_budget_minor / $ad->currencyOffset();

        $this->editingAdId = $ad->id;
        $this->photo = null;
        $this->name = $ad->name;
        $this->headline = $ad->headline;
        $this->primaryText = $ad->primary_text;
        $this->welcomeText = $ad->welcome_text;
        $this->dailyBudget = rtrim(rtrim(number_format($major, 2, '.', ''), '0'), '.');
        $this->ageMin = (int) $ad->age_min;
        $this->ageMax = (int) $ad->age_max;
        $this->cityKey = (string) ($ad->city_key ?? '');
        $this->cityName = (string) ($ad->city_name ?? '');
        $this->cityQuery = '';
        $this->cityChoices = [];
        $this->showComposer = true;
    }

    public function cancelComposer(): void
    {
        $this->showComposer = false;
        $this->photo = null;
        $this->resetComposer();
    }

    public function deleteAd(int $adId, WhatsAppClickAdService $ads): void
    {
        $ad = $this->findAd($adId);

        if (! $ad) {
            return;
        }

        if (! $ads->deleteFromMeta($ad)) {
            $this->warn((string) ($ad->fresh()->last_error ?: 'Meta did not delete this ad.'));

            return;
        }

        if ($ad->image_path !== '') {
            Storage::disk('public')->delete($ad->image_path);
        }

        $ad->delete();

        if ($this->openAdId === $adId) {
            $this->openAdId = null;
            $this->chatPage = 1;
        }

        if ($this->editingAdId === $adId) {
            $this->showComposer = false;
            $this->photo = null;
            $this->resetComposer();
        }

        Notification::make()->title('Ad deleted')->body('It is off this screen. Chats already saved stay in the inbox.')->success()->send();
    }

    public function createAd(WhatsAppClickAdService $ads): void
    {
        $name = trim($this->name);
        $headline = trim($this->headline);
        $primary = trim($this->primaryText);
        $welcome = trim($this->welcomeText);
        $budget = (float) $this->dailyBudget;

        if ($name === '' || $headline === '' || $primary === '' || $welcome === '') {
            $this->warn('Fill the name, headline, text, and the first chat line.');

            return;
        }

        if (mb_strlen($headline) > 40) {
            $this->warn('The headline can be 40 letters. Meta stops a longer headline.');

            return;
        }

        if (mb_strlen($welcome) > 300 || mb_strlen($primary) > 1000) {
            $this->warn('Shorten the ad text or the first chat line.');

            return;
        }

        if ($budget < 50) {
            $this->warn('The daily budget must be at least 50.');

            return;
        }

        if ($this->ageMin < 18 || $this->ageMax > 65 || $this->ageMin >= $this->ageMax) {
            $this->warn('Age must start at 18 or more, end at 65 or less, and the start must be lower than the end.');

            return;
        }

        if (trim($this->cityQuery) !== '' && $this->cityKey === '') {
            $this->warn('Pick a city from the list, or clear the city to show the ad in all of India.');

            return;
        }

        $existing = $this->editingAdId ? $this->findAd($this->editingAdId) : null;
        $photoChanged = $this->photo instanceof TemporaryUploadedFile;

        if (! $photoChanged && ! $existing) {
            $this->warn('Choose a photo. JPG or PNG.');

            return;
        }

        if ($photoChanged) {
            $mime = (string) $this->photo->getMimeType();

            if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
                $this->warn('Use a JPG or PNG photo.');

                return;
            }
        }

        $path = $photoChanged
            ? $this->photo->store('whatsapp-ads', 'public')
            : (string) $existing->image_path;

        $fields = [
            'name' => mb_substr($name, 0, 255),
            'headline' => $headline,
            'primary_text' => $primary,
            'welcome_text' => $welcome,
            'image_path' => $path,
            'daily_budget_minor' => (int) round($budget * $ads->currencyOffset()),
            'currency' => $ads->currency(),
            'age_min' => $this->ageMin,
            'age_max' => $this->ageMax,
            'country' => 'IN',
            'city_key' => $this->cityKey !== '' ? $this->cityKey : null,
            'city_name' => $this->cityName !== '' ? $this->cityName : null,
            'status' => 'paused',
        ];

        if ($existing) {
            $wordsChanged = $existing->name !== $fields['name']
                || $existing->headline !== $headline
                || $existing->primary_text !== $primary
                || $existing->welcome_text !== $welcome;

            if ($photoChanged && $existing->image_path !== '' && $existing->image_path !== $path) {
                Storage::disk('public')->delete($existing->image_path);
                $existing->image_hash = null;
            }

            if ($photoChanged || $wordsChanged) {
                $existing->meta_creative_id = null;
            }

            $existing->fill($fields);
            $existing->save();
            $ad = $existing;
        } else {
            $ad = WhatsAppClickAd::query()->create([
                ...$fields,
                'created_by_user_id' => Auth::id(),
            ]);
        }

        $ad = $ads->sendToMeta($ad);
        $this->showComposer = false;
        $this->photo = null;
        $this->editingAdId = null;

        if ($ad->status === 'error') {
            Notification::make()->title('Meta did not take this ad')->body((string) $ad->last_error)->danger()->send();

            return;
        }

        $this->resetComposer();
        Notification::make()->title('Ad saved on Meta, still paused')->body('Nothing is spent until you press Start.')->success()->send();
    }

    public function retryAd(int $adId, WhatsAppClickAdService $ads): void
    {
        $ad = $this->findAd($adId);

        if (! $ad) {
            return;
        }

        $ad = $ads->sendToMeta($ad);
        $this->notifyAd($ad, 'Ad saved on Meta, still paused.');
    }

    public function startAd(int $adId, WhatsAppClickAdService $ads): void
    {
        $ad = $this->findAd($adId);

        if (! $ad) {
            return;
        }

        $ad = $ads->setRunning($ad, true);
        $this->notifyAd($ad, 'The ad is running. Meta will charge the saved card when people see it.');
    }

    public function pauseAd(int $adId, WhatsAppClickAdService $ads): void
    {
        $ad = $this->findAd($adId);

        if (! $ad) {
            return;
        }

        $ad = $ads->setRunning($ad, false);
        $this->notifyAd($ad, 'The ad is paused. Meta stops spending on it.');
    }

    public function refreshAd(int $adId, WhatsAppClickAdService $ads): void
    {
        $ad = $this->findAd($adId);

        if (! $ad) {
            return;
        }

        $ad = $ads->refreshInsights($ad);
        $this->notifyAd($ad, 'Numbers updated from Meta.');
    }

    public function openAd(int $adId): void
    {
        if ($this->openAdId === $adId) {
            $this->openAdId = null;
            $this->chatPage = 1;

            return;
        }

        $this->openAdId = $adId;
        $this->chatPage = 1;
    }

    public function setChatPage(int $page): void
    {
        $this->chatPage = max(1, $page);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.whatsapp-click-ads')
                ->columnSpanFull()
                ->viewData(fn (): array => [
                    'connected' => app(WhatsAppClickAdService::class)->isConnected(),
                    'accountName' => (string) Setting::getValue('meta_whatsapp.ad_account_name', ''),
                    'pageName' => (string) Setting::getValue('meta_whatsapp.ad_page_name', ''),
                    'currency' => app(WhatsAppClickAdService::class)->currency(),
                    'ads' => WhatsAppClickAd::query()->withCount('chats')->latest('id')->get(),
                    ...$this->openedAd(),
                    'chatPage' => $this->chatPage,
                    'inboxUrl' => WhatsAppInboxPage::getUrl(),
                    'photoUrl' => $this->composerPhotoUrl(),
                    'editingAdId' => $this->editingAdId,
                    'showComposer' => $this->showComposer,
                    'name' => $this->name,
                    'headline' => $this->headline,
                    'primaryText' => $this->primaryText,
                    'welcomeText' => $this->welcomeText,
                    'cityKey' => $this->cityKey,
                    'cityName' => $this->cityName,
                    'cityChoices' => $this->cityChoices,
                    'lookupMessage' => $this->lookupMessage,
                    'whatsappName' => $this->whatsappName,
                    'whatsappPhone' => $this->whatsappPhone,
                    'adAccountChoices' => $this->adAccountChoices,
                    'pageChoices' => $this->pageChoices,
                    'adAccountId' => $this->adAccountId,
                    'pageId' => $this->pageId,
                    'showManual' => $this->showManual,
                    'changing' => $this->changing,
                    'setupUrl' => ManageMetaWhatsAppSettings::getUrl(),
                    'facebookReady' => app(WhatsAppAdsFacebookLoginService::class)->canStart(),
                    'facebookConnected' => app(WhatsAppAdsFacebookLoginService::class)->hasLogin(),
                    'facebookName' => app(WhatsAppAdsFacebookLoginService::class)->accountName(),
                    'facebookUrl' => route('admin.whatsapp-ads.facebook.redirect'),
                    'redirectUri' => app(WhatsAppAdsFacebookLoginService::class)->redirectUri(),
                    'facebookNotice' => $this->facebookNotice,
                    'facebookNoticeTone' => $this->facebookNoticeTone,
                    'facebookConfigId' => $this->facebookConfigId,
                ]),
        ]);
    }

    protected function preselect(): void
    {
        if ($this->adAccountId === '') {
            $ready = array_values(array_filter($this->adAccountChoices, fn (array $row): bool => $row['ready']));
            $pool = $ready !== [] ? $ready : $this->adAccountChoices;

            if (count($pool) === 1) {
                $this->adAccountId = $pool[0]['id'];
            }
        }

        if ($this->pageId === '') {
            $linked = array_values(array_filter($this->pageChoices, fn (array $row): bool => $row['linked']));
            $pool = $linked !== [] ? $linked : $this->pageChoices;

            if (count($pool) === 1) {
                $this->pageId = $pool[0]['id'];
            }
        }
    }

    protected function openedAd(): array
    {
        if ($this->openAdId === null) {
            return ['openAd' => null, 'openChats' => null];
        }

        $ad = WhatsAppClickAd::query()->withCount('chats')->find($this->openAdId);

        if (! $ad) {
            return ['openAd' => null, 'openChats' => null];
        }

        $last = max(1, (int) ceil(((int) $ad->chats_count) / 10));
        $this->chatPage = min(max(1, $this->chatPage), $last);

        return [
            'openAd' => $ad,
            'openChats' => $ad->chats()->latest('id')->with('enquiry.student')->paginate(10, ['*'], 'chatPage', $this->chatPage),
        ];
    }

    protected function composerPhotoUrl(): ?string
    {
        if ($this->photo instanceof TemporaryUploadedFile) {
            return $this->photo->temporaryUrl();
        }

        if ($this->editingAdId) {
            return $this->findAd($this->editingAdId)?->imageUrl();
        }

        return null;
    }

    protected function findAd(int $adId): ?WhatsAppClickAd
    {
        return WhatsAppClickAd::query()->find($adId);
    }

    protected function notifyAd(WhatsAppClickAd $ad, string $success): void
    {
        if ($ad->status === 'error') {
            Notification::make()->title('Meta did not do that')->body((string) $ad->last_error)->danger()->send();

            return;
        }

        Notification::make()->title($success)->success()->send();
    }

    protected function warn(string $message): void
    {
        Notification::make()->title($message)->warning()->send();
    }

    protected function resetComposer(): void
    {
        $this->editingAdId = null;
        $this->name = '';
        $this->headline = '';
        $this->primaryText = '';
        $this->welcomeText = 'Hi! I want to know about admission.';
        $this->dailyBudget = '200';
        $this->ageMin = 18;
        $this->ageMax = 65;
        $this->clearCity();
    }
}
