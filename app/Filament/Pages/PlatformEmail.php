<?php

namespace App\Filament\Pages;

use App\Models\PlatformSettings;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Mail;

/**
 * master-admin control of the platform email sender.
 *
 * Applies to platform mail (signups, admin notices) that does not set its
 * own From. Tenant mail continues to use each tenant's configured sender.
 */
class PlatformEmail extends Page implements HasForms
{
    use \App\Support\UsesAdminNav;
    use \App\Support\GatedByAdminArea;
    protected static string $adminArea = 'config';

    use InteractsWithForms;

    protected static ?string $navigationIcon  = 'heroicon-o-at-symbol';
    protected static ?string $navigationLabel = 'Platform email';
    protected static ?string $navigationGroup = 'Billing';
    protected static ?int    $navigationSort  = 50;

    protected static string $view = 'filament.pages.platform-email';

    public ?array $data = [];

    public function mount(): void
    {
        $settings = PlatformSettings::current();

        $this->form->fill([
            'mail_from_address' => $settings->mail_from_address,
            'outreach_from_address' => $settings->outreach_from_address, // MARKER-OUTREACH-SENDER
            'outreach_from_name'    => $settings->outreach_from_name,
            // MARKER-VNW-CHANNEL
            'vnw_from_name'      => $settings->vnw_from_name,
            'vnw_from_address'   => $settings->vnw_from_address,
            'vnw_logo_url'       => $settings->vnw_logo_url,
            'vnw_postal_address' => $settings->vnw_postal_address,
            'vnw_footer_links'   => $settings->vnw_footer_links,
            'vnw_footer_note'    => $settings->vnw_footer_note,
            'vnw_accent'         => $settings->vnw_accent,
            'vnw_highlight'      => $settings->vnw_highlight,
            'vnw_rule'           => $settings->vnw_rule,
            'support_email'      => $settings->support_email,
            'mail_from_name'    => $settings->mail_from_name,
            'email_broadcast_stream' => $settings->email_broadcast_stream,
            // MARKER-PROSPECT-STREAM
            'platform_broadcast_stream' => $settings->platform_broadcast_stream,
            'platform_outreach_stream'  => $settings->platform_outreach_stream, // MARKER-PERSONAL-DELIVERY
            'platform_postal_address'   => $settings->platform_postal_address,
            'email_rate'             => $settings->email_rate !== null ? (string) $settings->email_rate : '0.002',
            'email_rate_marketing'   => $settings->email_rate_marketing !== null ? (string) $settings->email_rate_marketing : '0.0035',
            'email_free_monthly'     => (string) ($settings->email_free_monthly ?? 0),
            // one row per tier, so a plan can include
            // more than the next one down.
            'email_free_by_tier'     => collect(\App\Services\EmailLedger::tiers())
                ->map(fn ($t) => [
                    'tier'  => $t,
                    'count' => (string) (($settings->email_free_by_tier[$t] ?? null) ?? ($settings->email_free_monthly ?? 0)),
                ])->values()->all(),
            'charging_enabled'               => (bool) ($settings->charging_enabled ?? false),
            'charge_threshold_default_cents' => number_format((($settings->charge_threshold_default_cents ?? 2500) / 100), 2, '.', ''),
            'test_recipient'    => auth()->user()?->email,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Platform sender')
                    ->description('Used for signup and platform emails that do not set their own sender. Tenant email keeps using each tenant\'s own configured sender.')
                    ->schema([
                        TextInput::make('mail_from_address')
                            ->label('From address')
                            ->email()
                            ->placeholder(\App\Models\PlatformSettings::fromAddress())
                            ->helperText('Must be a verified sender signature (or on a verified domain) in Postmark, or delivery will fail.')
                            ->autocomplete('off'),

                        // shown to shops on error pages,
                        // the locked page, the help page, and the add-on "ask us"
                        // button. Blank uses the sending address above.
                        TextInput::make('support_email')
                            ->label('Support address')
                            ->email()
                            ->helperText('Where shops are told to write when something breaks. Leave blank to use the sending address.'),
                        TextInput::make('mail_from_name')
                            ->label('From name')
                            ->placeholder('Intake')
                            ->maxLength(120)
                            ->autocomplete('off'),
                    ]),

                // MARKER-OUTREACH-SENDER
                Section::make('Outreach sender')
                    ->description('Who emails from Sales › Email outreach and a Prospects card come from, tests included. A person\'s name reads like a note rather than a newsletter. Replies still come back into the Platform inbox. Blank uses the platform sender above. Receipts, signups and campaigns are not affected.')
                    ->schema([
                        TextInput::make('outreach_from_name')
                            ->label('From name')
                            ->placeholder(fn () => \App\Models\PlatformSettings::fromName() ?: 'Intake')
                            ->maxLength(120)
                            ->autocomplete('off'),
                        TextInput::make('outreach_from_address')
                            ->label('From address')
                            ->email()
                            ->placeholder(fn () => \App\Models\PlatformSettings::fromAddress())
                            ->helperText('Any address on a domain verified in Postmark (intake.works is), or a verified sender signature.')
                            ->autocomplete('off'),
                    ]),

                // MARKER-VNW-CHANNEL
                Section::make('Velo Northwest channel')
                    ->description('The Velo Northwest theme and sender for Communication › Campaigns. Pick "Velo Northwest" under Sends in. Intake mail is not affected.')
                    ->collapsible()
                    ->schema([
                        TextInput::make('vnw_from_name')->label('From name')->maxLength(120)->placeholder('Velo Northwest')->autocomplete('off'),
                        TextInput::make('vnw_from_address')->label('From address')->email()
                            ->helperText('velonw.com must be a verified domain in Postmark, or Postmark refuses the send.')->autocomplete('off'),
                        TextInput::make('vnw_logo_url')->label('Header logo URL')->url()->maxLength(500),
                        TextInput::make('vnw_postal_address')->label('Postal address (footer)')->maxLength(300),
                        \Filament\Forms\Components\Textarea::make('vnw_footer_links')->label('Footer links')->rows(4)
                            ->helperText('One per line: Label | https://…'),
                        TextInput::make('vnw_footer_note')->label('Why they get it (footer)')->maxLength(300),
                        \Filament\Forms\Components\ColorPicker::make('vnw_accent')->label('Buttons'),
                        \Filament\Forms\Components\ColorPicker::make('vnw_highlight')->label('Labels and callout bar'),
                        \Filament\Forms\Components\ColorPicker::make('vnw_rule')->label('Header rule'),
                    ])->columns(2),

                // the campaign sending switch + rate.
                Section::make('Marketing email')
                    ->description('Campaign sending for every tenant hinges on the stream below. Empty: campaign sending is OFF platform-wide — shops can draft and queue, nothing goes out, transactional mail is unaffected. Set: the worker drains queues onto that Postmark stream within a minute.')
                    ->schema([
                        TextInput::make('email_broadcast_stream')
                            ->label('Postmark broadcast stream ID')
                            ->placeholder('broadcast')
                            ->maxLength(64)
                            ->helperText('Create a Broadcasts-type stream in Postmark first, then put its ID here. Marketing must never ride the transactional stream — one spam complaint there can suspend receipts for every shop.')
                            ->autocomplete('off'),
                        // two rates: campaigns are a revenue
                        // tool, receipts are the cost of operating.
                        TextInput::make('email_rate_marketing')
                            ->label('Campaign rate, per email')
                            ->numeric()->step('0.00001')->prefix('$')
                            ->helperText('Charged for campaigns. Stamped onto each row at send time, so changing it never rewrites a past month.'),

                        // the master switch. Off is the
                        // safe state and the default; a shop's own setting cannot
                        // override it.
                        \Filament\Forms\Components\Toggle::make('charging_enabled')
                            ->label('Charge cards for usage')
                            ->helperText('Off means no shop is charged, whatever their own setting says. Turn this on only once tax handling is settled — usage keeps accruing safely in the meantime.'),

                        TextInput::make('charge_threshold_default_cents')
                            ->label('Charge when a balance reaches')
                            ->numeric()->step('0.01')->prefix('$')
                            ->helperText('The default for shops without their own figure. A lower number means smaller, more frequent charges. It does not stop anything sending — that is the shop\'s own spend limit.'),

                        \Filament\Forms\Components\Repeater::make('email_free_by_tier')
                            ->label('Free emails included, by plan')
                            ->schema([
                                TextInput::make('tier')->label('Plan')->disabled()->dehydrated(),
                                TextInput::make('count')->label('Free emails each month')->numeric()->minValue(0),
                            ])
                            ->columns(2)
                            ->addable(false)->deletable(false)->reorderable(false)
                            ->helperText('What each plan includes before anything meters. A single shop can be given its own figure on its Tenant billing page — that always wins.'),

                        TextInput::make('email_free_monthly')
                            ->label('Fallback, for plans not listed above')
                            ->numeric()->minValue(0)
                            ->helperText('Every shop gets this many free each month before anything is charged. A shop can be given its own figure on its tenant record.'),

                        TextInput::make('email_rate')
                            ->label('Rate per email (USD)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(1)
                            ->step('0.0001')
                            ->helperText('Stamped onto each ledger row at send time. Changing it applies from the next send on — rows already written keep the rate they were charged at.')
                            ->autocomplete('off'),
                    ]),

                // MARKER-PROSPECT-STREAM: Intake's own marketing, separate from shops'.
                Section::make('Intake\'s own marketing email')
                    ->description('Affects ONLY email Intake sends as a company: one-off emails to prospects from the Prospects drawer, and platform campaigns. Does NOT affect shop campaigns (the stream above), receipts, invites or any other transactional mail. Empty stream: those sends are blocked with a "no broadcast stream set" warning.')
                    ->schema([
                        TextInput::make('platform_broadcast_stream')
                            ->label('Postmark stream ID for Intake marketing')
                            ->placeholder('intake-outreach')
                            ->maxLength(64)
                            ->helperText('Use its own Broadcasts-type stream, not the shops\' one above — a complaint about prospect outreach must never hurt shop campaigns. Turn on Open and Click tracking for this stream in Postmark so engagement reaches lead scores.')
                            ->autocomplete('off'),
                        // MARKER-PERSONAL-DELIVERY
                        TextInput::make('platform_outreach_stream')
                            ->label('Postmark stream ID for cold outreach')
                            ->placeholder('Blank = the stream above')
                            ->maxLength(64)
                            ->helperText('Cold mail to prospects only: the Prospects drawer, auto-send and campaigns to a Prospects audience. Give it its own Broadcasts stream so a cold-mail reputation never reaches investor or shop emails. Blank keeps today\'s behaviour: everything on the stream above.')
                            ->autocomplete('off'),
                        TextInput::make('platform_postal_address')
                            ->label('Postal address in the footer')
                            ->placeholder('Intake Inc · street, city, state ZIP')
                            ->maxLength(200)
                            ->helperText('Printed under every prospect and platform campaign email. US law (CAN-SPAM) requires a physical address on commercial email.')
                            ->autocomplete('off'),
                    ]),

                Section::make('Send a test')
                    ->description('Proves the sender end to end without waiting for a real signup.')
                    ->schema([
                        TextInput::make('test_recipient')
                            ->label('Send test to')
                            ->email()
                            ->autocomplete('off'),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        PlatformSettings::current()->update([
            'mail_from_address' => trim((string) ($state['mail_from_address'] ?? '')) ?: null,
            'mail_from_name'    => trim((string) ($state['mail_from_name'] ?? '')) ?: null,
            'outreach_from_address' => trim((string) ($state['outreach_from_address'] ?? '')) ?: null, // MARKER-OUTREACH-SENDER
            'outreach_from_name'    => trim((string) ($state['outreach_from_name'] ?? '')) ?: null,
            // MARKER-VNW-CHANNEL
            'vnw_from_name'      => trim((string) ($state['vnw_from_name'] ?? '')) ?: null,
            'vnw_from_address'   => trim((string) ($state['vnw_from_address'] ?? '')) ?: null,
            'vnw_logo_url'       => trim((string) ($state['vnw_logo_url'] ?? '')) ?: null,
            'vnw_postal_address' => trim((string) ($state['vnw_postal_address'] ?? '')) ?: null,
            'vnw_footer_links'   => trim((string) ($state['vnw_footer_links'] ?? '')) ?: null,
            'vnw_footer_note'    => trim((string) ($state['vnw_footer_note'] ?? '')) ?: null,
            'vnw_accent'         => trim((string) ($state['vnw_accent'] ?? '')) ?: null,
            'vnw_highlight'      => trim((string) ($state['vnw_highlight'] ?? '')) ?: null,
            'vnw_rule'           => trim((string) ($state['vnw_rule'] ?? '')) ?: null,
            'email_broadcast_stream' => trim((string) ($state['email_broadcast_stream'] ?? '')) ?: null,
            // MARKER-PROSPECT-STREAM
            'platform_broadcast_stream' => trim((string) ($state['platform_broadcast_stream'] ?? '')) ?: null,
            'platform_outreach_stream'  => trim((string) ($state['platform_outreach_stream'] ?? '')) ?: null, // MARKER-PERSONAL-DELIVERY
            'platform_postal_address'   => trim((string) ($state['platform_postal_address'] ?? '')) ?: null,
            'email_rate'             => is_numeric($state['email_rate'] ?? null) ? (float) $state['email_rate'] : 0.002,
            'email_rate_marketing'   => is_numeric($state['email_rate_marketing'] ?? null) ? (float) $state['email_rate_marketing'] : 0.0035,
            'email_free_monthly'     => is_numeric($state['email_free_monthly'] ?? null) ? (int) $state['email_free_monthly'] : 0,
            'email_free_by_tier'     => collect($state['email_free_by_tier'] ?? [])
                ->filter(fn ($r) => ! empty($r['tier']))
                ->mapWithKeys(fn ($r) => [$r['tier'] => is_numeric($r['count'] ?? null) ? (int) $r['count'] : 0])
                ->all(),
            'charging_enabled'               => (bool) ($state['charging_enabled'] ?? false),
            'charge_threshold_default_cents' => is_numeric($state['charge_threshold_default_cents'] ?? null)
                ? (int) round(((float) $state['charge_threshold_default_cents']) * 100)
                : 2500,
        ]);
        PlatformSettings::forget();

        Notification::make()
            ->success()
            ->title('Platform sender saved')
            ->body('Applies to the next email sent. Send a test to confirm Postmark accepts it.')
            ->send();
    }

    /** MARKER-POSTMARK-INACTIVE: pull Postmark's inactive list now. */
    public function syncInactive(): void
    {
        $res = \App\Services\PostmarkInactive::syncAll();
        $errors = array_filter(array_map(fn ($r) => $r[1], $res));
        if (! $res) {
            Notification::make()->title('No marketing stream is set, so there is nothing to sync.')->warning()->send();
        } elseif ($errors) {
            Notification::make()->title('Sync failed')->body(implode(' ', $errors))->danger()->send();
        } else {
            Notification::make()->title('Inactive list synced')->body(collect($res)->map(fn ($r, $s) => $s . ': ' . $r[0])->implode(' · '))->success()->send();
        }
    }

    public function sendTest(): void
    {
        $this->save();

        $state = $this->form->getState();
        $to    = trim((string) ($state['test_recipient'] ?? ''));

        if ($to === '') {
            Notification::make()->warning()->title('Enter a recipient first')->send();
            return;
        }

        try {
            Mail::raw(
                "This is a test from Intake master admin.\n\n"
                . 'Sender: ' . (PlatformSettings::fromAddress() ?? '(none configured)') . "\n"
                . 'Sent: ' . now()->toDayDateTimeString(),
                fn ($m) => $m->to($to)->subject('Intake — platform sender test')
            );

            Notification::make()
                ->success()
                ->title('Test sent to ' . $to)
                ->body('Check the From line. If it never arrives, the address is probably not verified in Postmark.')
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->danger()
                ->title('Test failed')
                ->body($e->getMessage())
                ->send();
        }
    }
}
