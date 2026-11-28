<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\TenantNotificationLog;
use Illuminate\Http\Request;

/**
 * Communication Center — the single source of truth for "what does my shop
 * send." Toggles write to the same notify_* keys in tenant.settings that every
 * sender already reads via Tenant::notificationEnabled(), so a switch here
 * takes effect with no changes to any job or command.
 *
 * Receipts (sale + appointment) are email-only; lifecycle messages do email +
 * SMS. SMS keys are never persisted "on" while Twilio is unprovisioned, so a
 * switch that cannot deliver is never left in an on state.
 */
class CommunicationController extends Controller
{
    /**
     * Message catalog. `channels` are the notify_<key>_<channel> keys that
     * exist for each message. `editor` picks the future drawer mode (patch-405).
     */
    private function catalog(): array
    {
        return [
            ['group'=>'Transactional','key'=>'sale_receipt','label'=>'Sale receipt','desc'=>'Itemized POS receipt with totals','fires'=>'A register sale is paid','channels'=>['email'],'template'=>'sale_receipt','editor'=>'receipt','vars'=>['first_name','shop_name','sale_number','date','total'],'def_subject'=>'Receipt from {{shop_name}} — #{{sale_number}}','def_body'=>'Thanks for your purchase, {{first_name}}. Your receipt for {{date}} is below.'],
            ['group'=>'Transactional','key'=>'appointment_receipt','label'=>'Work-order receipt','desc'=>'“Your work is complete” plus what it cost','fires'=>'Appointment hits Completed','channels'=>['email'],'template'=>'appointment_receipt','editor'=>'receipt','vars'=>['first_name','shop_name','ra_number','date','total'],'def_subject'=>'Your {{shop_name}} work is complete — #{{ra_number}}','def_body'=>'Hi {{first_name}} — we finished the work on your service request. Here is what we did and what it cost.'],
            // only listed for shops that actually have gift
            // cards; the catalog drives the toggles, the editor and the test
            // send, so a shop without them never sees dead switches.
            ['group'=>'Transactional','key'=>'gift_card_delivery','label'=>'Gift card delivery','desc'=>'The card itself, sent to whoever it is for','fires'=>'An e-gift is paid for, or its delivery date arrives','channels'=>['email'],'template'=>'gift_card_delivery','editor'=>'body','vars'=>['recipient_name','shop_name','card_amount','card_code','gift_message','gift_policy','balance_url'],'def_subject'=>'You\'ve received a {{shop_name}} gift card','def_body'=>'{{recipient_name}}, you\'ve been sent a gift card for {{shop_name}}.'],
            ['group'=>'Transactional','key'=>'gift_card_purchase_receipt','label'=>'Gift card purchase receipt','desc'=>'Confirmation to whoever bought the card','fires'=>'A gift card is bought on your website','channels'=>['email'],'template'=>'gift_card_purchase_receipt','editor'=>'body','vars'=>['first_name','shop_name','card_amount','card_type','card_delivery','card_next_step'],'def_subject'=>'Your {{shop_name}} gift card purchase','def_body'=>'Thanks — your gift card purchase went through.'],
            ['group'=>'Lifecycle','key'=>'booking_confirmation','label'=>'Booking confirmation','desc'=>'Sent right after a customer books','fires'=>'Customer finishes booking','channels'=>['email','sms'],'template'=>'booking_confirmation','editor'=>'body','vars'=>['first_name','shop_name','appointment_date','total'],'def_subject'=>'Your booking is confirmed — {{shop_name}}','def_body'=>'Hi {{first_name}}, you are booked with {{shop_name}} on {{appointment_date}}. We will send a reminder the day before. Reply to this email if anything changes.'],
            ['group'=>'Lifecycle','key'=>'delivery_scheduled','label'=>'Delivery scheduled','desc'=>'Tells the customer your pickup or dropoff window','fires'=>'You schedule a pickup or dropoff','channels'=>['email','sms'],'template'=>'delivery_scheduled','editor'=>'body','vars'=>['first_name','shop_name','date'],'def_subject'=>'{{shop_name}}: your pickup or dropoff is scheduled','def_body'=>'Hi {{first_name}}, your {{shop_name}} pickup or dropoff is scheduled for {{date}}. Reply to this email if you need to change anything.'],
            ['group'=>'Transactional','key'=>'order_refunded_unavailable','label'=>'Online order refunded','desc'=>'Tells a shopper their online order could not be completed and that they were refunded','fires'=>'A paid online order cannot be completed (for example the last one sold a moment earlier)','channels'=>['email'],'template'=>'order_refunded_unavailable','editor'=>'body','vars'=>['first_name','order_number','total','what_happened','money_line','shop_name'],'def_subject'=>'We couldn\'t complete your order — {{order_number}}','def_body'=>'Hi {{first_name}}, {{what_happened}} {{money_line}} — {{shop_name}}'], // MARKER-ECOM-STOCK-GUARD
            ['group'=>'Transactional','key'=>'order_received_pay_later','label'=>'Order received, pay later','desc'=>'Tells a shopper their order is in and how to pay, when they chose to pay later (cash, Venmo and the like)','fires'=>'A shopper places an online order with a pay-later method','channels'=>['email'],'template'=>'order_received_pay_later','editor'=>'body','vars'=>['first_name','order_number','total','items_rows','pay_line','hold_line','order_url','shop_name'],'def_subject'=>'Order received — {{order_number}}','def_body'=>'Hi {{first_name}}, your order {{order_number}} is waiting for payment. {{pay_line}} {{hold_line}} — {{shop_name}}'], // MARKER-PAY-LATER
            ['group'=>'Transactional','key'=>'order_ready_pickup','label'=>'Order ready for pickup','desc'=>'Tells a shopper their pickup order is ready','fires'=>'Staff press Ready for pickup on an order with "tell the customer" ticked','channels'=>['email'],'template'=>'order_ready_pickup','editor'=>'body','vars'=>['first_name','order_number','items_rows','pickup_line','order_url','shop_name'],'def_subject'=>'Ready for pickup — {{order_number}}','def_body'=>'Hi {{first_name}}, your order {{order_number}} is ready to pick up. {{pickup_line}} — {{shop_name}}'], // MARKER-ORDER-STEPS
            ['group'=>'Transactional','key'=>'order_pickup_reminder','label'=>'Pickup reminder','desc'=>'Reminds a shopper their order is still waiting to be picked up','fires'=>'A pickup order has been ready for the number of days set under E-commerce, Fulfillment','channels'=>['email'],'template'=>'order_pickup_reminder','editor'=>'body','vars'=>['first_name','order_number','items_rows','pickup_line','ready_date','order_url','shop_name'],'def_subject'=>'Still waiting for you — {{order_number}}','def_body'=>'Hi {{first_name}}, your order {{order_number}} has been ready since {{ready_date}}. {{pickup_line}} — {{shop_name}}'], // MARKER-ORDER-STEPS
            ['group'=>'Transactional','key'=>'order_shipped','label'=>'Order shipped','desc'=>'Tells a shopper their order (or part of it) is on its way, with tracking','fires'=>'Staff mark a shipment shipped and leave "email the customer" ticked','channels'=>['email'],'template'=>'order_shipped','editor'=>'body','vars'=>['first_name','order_number','items_rows','shop_name','order_url','carrier','tracking_number','tracking_html','shipment_label','what_next'],'def_subject'=>'Your order has shipped — {{order_number}}','def_body'=>'Hi {{first_name}}, {{shipment_label}} is on its way. Tracking: {{tracking_html}} — {{shop_name}}'], // MARKER-SHIPMENT-WORKFLOW
            ['group'=>'Transactional','key'=>'order_out_for_delivery','label'=>'Order out for delivery','desc'=>'Tells a shopper their package is out for delivery today','fires'=>'Staff mark a shipment out for delivery','channels'=>['email'],'template'=>'order_out_for_delivery','editor'=>'body','vars'=>['first_name','order_number','items_rows','shop_name','order_url','tracking_html','shipment_label','what_next'],'def_subject'=>'Out for delivery today — {{order_number}}','def_body'=>'Hi {{first_name}}, {{shipment_label}} is out for delivery. — {{shop_name}}'], // MARKER-SHIPMENT-WORKFLOW
            ['group'=>'Transactional','key'=>'order_special_order','label'=>'Order special-order update','desc'=>'Tells a shopper part of their order became a special order','fires'=>'Staff move a shipment to special order','channels'=>['email'],'template'=>'order_special_order','editor'=>'body','vars'=>['first_name','order_number','items_rows','shop_name','order_url','what_next'],'def_subject'=>'An update on your order — {{order_number}}','def_body'=>'Hi {{first_name}}, part of your order is now a special order. {{what_next}} — {{shop_name}}'], // MARKER-SHIPMENT-WORKFLOW
            ['group'=>'Transactional','key'=>'order_shipment_cancelled','label'=>'Part of an order cancelled','desc'=>'Tells a shopper part of their order was cancelled and what happens to the money','fires'=>'Staff cancel a shipment','channels'=>['email'],'template'=>'order_shipment_cancelled','editor'=>'body','vars'=>['first_name','order_number','items_rows','shop_name','order_url','reason','money_line'],'def_subject'=>'Part of your order was cancelled — {{order_number}}','def_body'=>'Hi {{first_name}}, we had to cancel part of your order. {{reason}} {{money_line}} — {{shop_name}}'], // MARKER-SHIPMENT-WORKFLOW
            ['group'=>'Transactional','key'=>'refund_issued','label'=>'Refund issued','desc'=>'Tells a customer they were refunded, how much and how it was returned','fires'=>'A work order refund, a register return, or a refund without a sale (staff can untick it for one refund)','channels'=>['email'],'template'=>'refund_issued','editor'=>'body','vars'=>['first_name','amount','for_line','money_line','date','shop_name'],'def_subject'=>'Your refund from {{shop_name}}','def_body'=>'Hi {{first_name}}, we refunded {{amount}}{{for_line}} on {{date}}. {{money_line}} — {{shop_name}}'], // MARKER-REFUND-EMAIL
            ['group'=>'Transactional','key'=>'order_refund_issued','label'=>'Refund issued','desc'=>'Tells a shopper a refund for their online order was issued','fires'=>'A refund is rung up on the register for an online order','channels'=>['email'],'template'=>'order_refund_issued','editor'=>'body','vars'=>['first_name','order_number','amount','money_line','order_url','shop_name'],'def_subject'=>'Your refund — {{order_number}}','def_body'=>'Hi {{first_name}}, we refunded {{amount}} for order {{order_number}}. {{money_line}} — {{shop_name}}'], // MARKER-SHIPMENT-WORKFLOW
            ['group'=>'Lifecycle','key'=>'special_order_arrived','label'=>'Special order arrived','desc'=>'Tells the customer their part is here to pick up','fires'=>'You confirm it after receiving (you see who is told first)','channels'=>['email','sms'],'template'=>'special_order_arrived','editor'=>'body','vars'=>['first_name','item','location','shop_name','so_number'],'def_subject'=>'{{shop_name}}: your {{item}} is here','def_body'=>'Hi {{first_name}}, your {{item}} is here and waiting for you at {{location}}. — {{shop_name}}'], // MARKER-SO-HANDOVER
            ['group'=>'Lifecycle','key'=>'special_order_new_date','label'=>'Special order date changed','desc'=>'Tells the customer when a vendor moves the date on their part','fires'=>'You change a PO line\'s date and choose to tell them','channels'=>['email','sms'],'template'=>'special_order_new_date','editor'=>'body','vars'=>['first_name','item','expected','shop_name','so_number'],'def_subject'=>'{{shop_name}}: new date for your {{item}}','def_body'=>"Hi {{first_name}}, your {{item}} is now expected {{expected}}. We'll let you know when it's here. — {{shop_name}}"], // MARKER-PO
            ['group'=>'Lifecycle','key'=>'appointment_reminder','label'=>'Appointment reminder','desc'=>'24 hours before the appointment','fires'=>'Daily — 24h before','channels'=>['email','sms'],'template'=>'appointment_reminder','editor'=>'body','vars'=>['first_name','shop_name','date'],'def_subject'=>'Reminder: your {{shop_name}} appointment is tomorrow','def_body'=>'Hi {{first_name}}, a reminder that your appointment with {{shop_name}} is tomorrow, {{date}}.'],
            ['group'=>'Lifecycle','key'=>'delivery_reminder','label'=>'Delivery reminder','desc'=>'24 hours before a pickup or dropoff','fires'=>'Daily — 24h before','channels'=>['email','sms'],'template'=>'delivery_reminder','editor'=>'body','vars'=>['first_name','shop_name','date'],'def_subject'=>'Reminder: {{shop_name}} pickup or dropoff tomorrow','def_body'=>'Hi {{first_name}}, a reminder that your {{shop_name}} pickup or dropoff is tomorrow, {{date}}.'],

            // MARKER-CLASSES-P5: class messages, listed only for studios with classes on
            ['group'=>'Classes','key'=>'class_booking_confirmation','label'=>'Class booked','desc'=>'With the class notes and an add-to-calendar link','fires'=>'Someone is booked into a class','channels'=>['email'],'template'=>'class_booking_confirmation','editor'=>'body','vars'=>['first_name','class_name','class_when','details','notes','calendar_url','class_url'],'def_subject'=>"You're booked: {{class_name}}",'def_body'=>"Hi {{first_name}}, you're booked into {{class_name}} on {{class_when}}."],
            ['group'=>'Classes','key'=>'class_reminder','label'=>'Class reminder','desc'=>'Before class; set the hours in Classes › Settings','fires'=>'Hours before class (default 2)','channels'=>['email'],'template'=>'class_reminder','editor'=>'body','vars'=>['first_name','class_name','class_when','details','notes','class_url'],'def_subject'=>'Reminder: {{class_name}} at {{class_when}}','def_body'=>'Hi {{first_name}}, see you soon at {{class_name}}, {{class_when}}.'],
            ['group'=>'Classes','key'=>'class_waitlist_moved_in','label'=>'Moved in from the waitlist','desc'=>'A spot opened and they are now booked','fires'=>'Straight away','channels'=>['email'],'template'=>'class_waitlist_moved_in','editor'=>'body','vars'=>['first_name','class_name','class_when','details','calendar_url','class_url'],'def_subject'=>"A spot opened: you're in {{class_name}}",'def_body'=>"Hi {{first_name}}, a spot opened in {{class_name}} on {{class_when}} and you're in."],
            ['group'=>'Classes','key'=>'class_changed','label'=>'Class time changed','desc'=>'The new time, and that they are still booked','fires'=>'You change the time of a booked class','channels'=>['email'],'template'=>'class_changed','editor'=>'body','vars'=>['first_name','class_name','class_when','change_line','details','calendar_url','class_url'],'def_subject'=>'New time: {{class_name}}','def_body'=>"Hi {{first_name}}, {{class_name}} has moved to {{class_when}}. {{change_line}}"], // MARKER-CLASSES-P7
            ['group'=>'Classes','key'=>'class_waiver_request','label'=>'Waiver link','desc'=>'A link to read and sign your waiver','fires'=>'Staff send it from Check-in','channels'=>['email'],'template'=>'class_waiver_request','editor'=>'body','vars'=>['first_name','waiver_url'],'def_subject'=>'Please sign the waiver','def_body'=>'Hi {{first_name}}, please read and sign our waiver before class: {{waiver_url}}'], // MARKER-CLASSES-P9
            ['group'=>'Classes','key'=>'class_we_miss_you','label'=>'We miss you','desc'=>'Members with no visit in 21 days and nothing booked','fires'=>'Daily, once a month at most per member. Starts off','channels'=>['email'],'template'=>'class_we_miss_you','editor'=>'body','vars'=>['first_name','pass_name','last_line','schedule_url'],'def_subject'=>'We miss you','def_body'=>"Hi {{first_name}}, it's been a while since we've seen you in class{{last_line}}."], // MARKER-CLASSES-P11
            ['group'=>'Classes','key'=>'class_cancelled','label'=>'Class cancelled by the studio','desc'=>'Says what happened to their credit or payment','fires'=>'You cancel a class','channels'=>['email'],'template'=>'class_cancelled','editor'=>'body','vars'=>['first_name','class_name','class_when','credit_line','schedule_url'],'def_subject'=>'Cancelled: {{class_name}} on {{class_when}}','def_body'=>"Hi {{first_name}}, we've cancelled {{class_name}} on {{class_when}}. {{credit_line}}"],
            ['group'=>'Classes','key'=>'class_late_cancel','label'=>'Late cancel','desc'=>'Says the rule and how to ask for it to be waived','fires'=>'A customer cancels after the free-cancel window','channels'=>['email'],'template'=>'class_late_cancel','editor'=>'body','vars'=>['first_name','class_name','class_when','rule_line'],'def_subject'=>'Your booking for {{class_name}} is cancelled','def_body'=>'Hi {{first_name}}, your booking for {{class_name}} is cancelled. {{rule_line}}'],
            ['group'=>'Classes','key'=>'class_pass_reminder','label'=>'Pass running low or expiring','desc'=>'At 1 class left, and 7 days before a pack expires','fires'=>'Once each per pack','channels'=>['email'],'template'=>'class_pass_reminder','editor'=>'body','vars'=>['first_name','pass_line','schedule_url','passes_url'],'def_subject'=>'Your pass','def_body'=>'Hi {{first_name}}, {{pass_line}}'],
            ['group'=>'Classes','key'=>'class_membership_renewed','label'=>'Membership renewed','desc'=>'The receipt for an automatic card renewal','fires'=>'A saved card is charged for a renewal','channels'=>['email'],'template'=>'class_membership_renewed','editor'=>'body','vars'=>['first_name','pass_name','amount','card_line','next_date','passes_url'],'def_subject'=>'Your {{pass_name}} membership renewed','def_body'=>'Hi {{first_name}}, your {{pass_name}} membership renewed: {{amount}}.'],
            ['group'=>'Classes','key'=>'class_membership_payment_due','label'=>'Renewal failed or due','desc'=>'Card declined (with the retry date), or due at the desk','fires'=>'A renewal does not go through','channels'=>['email'],'template'=>'class_membership_payment_due','editor'=>'body','vars'=>['first_name','pass_name','payment_line','amount','passes_url'],'def_subject'=>'Your {{pass_name}} renewal needs attention','def_body'=>'Hi {{first_name}}, {{payment_line}}'],
            ['group'=>'Classes','key'=>'class_purchase_receipt','label'=>'Pass or class bought online','desc'=>'The receipt for anything bought on your classes pages','fires'=>'A customer pays online','channels'=>['email'],'template'=>'class_purchase_receipt','editor'=>'body','vars'=>['first_name','details','schedule_url','account_line'],'def_subject'=>'Your receipt','def_body'=>"Hi {{first_name}}, thanks! Here's what you bought: {{details}}"],

            // these two lived ONLY on /admin/emails,
            // which was hidden from the nav. They still send from saved rows,
            // so until now a shop could not word them at all.
            ['group'=>'Staff & status','key'=>'status_update','label'=>'Work-order status update','desc'=>'Tells the customer their work order moved','fires'=>'A work order moves to a status you pick below','channels'=>['email'],'template'=>'status_update','editor'=>'body','vars'=>['first_name','ra_number','status','status_note','shop_name'],'def_subject'=>'Your work order {{ra_number}} has been updated','def_body'=>'Hi {{first_name}}, your work order {{ra_number}} has been updated. New status: {{status}}. {{status_note}}'],
            ['group'=>'Staff & status','key'=>'password_reset','label'=>'Staff password reset','desc'=>'Goes to your own team, not customers','fires'=>'A staff member requests a reset','channels'=>['email'],'template'=>'password_reset','editor'=>'body','vars'=>['name','reset_url','shop_name'],'def_subject'=>'Reset your password — {{shop_name}}','def_body'=>'Hi {{name}}, you requested a password reset for your {{shop_name}} staff account. The button below expires in 60 minutes.'],
        ];
    }

    /**
     * MARKER-STATUS-UPDATE-STATES: statuses a shop can pick for the status-update
     * email. Every selectable status except the Done ones (the Complete modal
     * and the work-order receipt own that moment).
     */
    private function statusUpdateOptions(): array
    {
        $out = [];
        foreach (\App\Support\AppointmentStatus::DEFAULT_SET as $st) {
            if (\App\Support\AppointmentStatus::isDone($st)) continue;
            $out[$st] = \App\Support\AppointmentStatus::LABELS[$st] ?? $st;
        }
        return $out;
    }

    private function smsReady($tenant): bool
    {
        return (bool) ($tenant->sms_enabled && $tenant->twilio_account_sid && $tenant->twilio_auth_token);
    }

    public function index()
    {
        $tenant  = tenant();
        $catalog = $this->catalog();

        if (! $tenant->gift_cards_visible) {
            $catalog = array_values(array_filter(
                $catalog,
                fn ($m) => ! str_starts_with($m['key'], 'gift_card_')
            ));
        }

        // MARKER-CLASSES-P5: class messages only for studios with classes on
        if (! $tenant->classes_active) {
            $catalog = array_values(array_filter($catalog, fn ($m) => ! str_starts_with($m['key'], 'class_')));
        }

        $templates = \App\Models\Tenant\TenantEmailTemplate::where('tenant_id', $tenant->id)
            ->get()->keyBy('template_type');

        foreach ($catalog as &$m) {
            $m['state'] = [];
            foreach ($m['channels'] as $ch) {
                $m['state'][$ch] = $tenant->notificationEnabled($m['key'] . '_' . $ch);
            }
            $tpl = $templates[$m['template']] ?? null;
            $m['subject']   = $tpl?->subject   ?? '';
            $m['body']      = $tpl?->body_html ?? '';
            $m['is_custom'] = (bool) ($tpl && $tpl->is_enabled);
        }
        unset($m);

        $logs = TenantNotificationLog::where('tenant_id', $tenant->id)
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        return view('tenant.communication.index', [
            'pageTitle' => 'Communication',
            'catalog'   => $catalog,
            'smsReady'  => $this->smsReady($tenant),
            'logs'      => $logs,
            'fromName'  => $tenant->emailFromName(),
            'fromEmail' => $tenant->emailFromAddress(),
            'replyTo'   => $tenant->email_reply_to,
            'smsNumber' => $tenant->sms_from_number,
            'trackOpens'    => (bool) ($tenant->settings['email_track_opens'] ?? true),
            'triggerStates' => (array) ($tenant->settings['receipt_appointment_trigger_states'] ?? ['completed']),
            'updateOptions' => $this->statusUpdateOptions(),
            'updateStates'  => (array) ($tenant->settings['status_update_states'] ?? []),
            'testEmail'     => optional(auth()->user())->email ?? '',
            // suppressions belong with the rest of
            // the email surface, not on their own hidden page.
            'suppressions'       => \App\Models\Tenant\TenantEmailSuppression::where('tenant_id', $tenant->id)
                                        ->orderByDesc('created_at')->limit(200)->get(),
            'suppressionCount'   => \App\Models\Tenant\TenantEmailSuppression::where('tenant_id', $tenant->id)->count(),
            'emailLogoChoice'    => $tenant->settings['email_logo_choice'] ?? 'light',
            'emailLogoCustomUrl' => $tenant->settings['email_logo_custom_url'] ?? '',
            'logoLight'          => $tenant->logo_light_url ?? '',
            'logoMain'           => $tenant->logo_url ?? '',
            // tenant tz for converting UTC instants in the Activity feed.
            'tz'                 => $tenant->timezone ?? config('app.timezone', 'UTC'),
        ]);
    }

    public function updateToggles(Request $request)
    {
        $tenant   = tenant();
        $smsReady = $this->smsReady($tenant);

        $settings = $tenant->settings ?? [];
        foreach ($this->catalog() as $m) {
            // skip gift messages the shop cannot send.
            if (str_starts_with($m['key'], 'gift_card_') && ! $tenant->gift_cards_visible) {
                continue;
            }
            if (str_starts_with($m['key'], 'class_') && ! $tenant->classes_active) { // MARKER-CLASSES-P5
                continue;
            }
            foreach ($m['channels'] as $ch) {
                // Never persist SMS on when texting cannot deliver.
                if ($ch === 'sms' && ! $smsReady) {
                    continue;
                }
                $field = 'notify_' . $m['key'] . '_' . $ch;
                $settings[$field] = (bool) $request->input($field);
            }
        }

        // receipt options (moved from the Email page).
        $settings['email_track_opens'] = (bool) $request->input('email_track_opens');
        $states = array_values(array_intersect(
            (array) $request->input('receipt_appointment_trigger_states', []),
            ['completed', 'shipped', 'closed']
        ));
        if (! in_array('completed', $states, true)) {
            $states[] = 'completed';
        }
        $settings['receipt_appointment_trigger_states'] = array_values(array_unique($states));

        // MARKER-STATUS-UPDATE-STATES: empty means the status update never sends.
        $settings['status_update_states'] = array_values(array_intersect(
            (array) $request->input('status_update_states', []),
            array_keys($this->statusUpdateOptions())
        ));

        // email header logo choice.
        $choice = (string) $request->input('email_logo_choice', 'light');
        $settings['email_logo_choice'] = in_array($choice, ['light', 'main', 'custom', 'none'], true) ? $choice : 'light';
        $settings['email_logo_custom_url'] = trim((string) $request->input('email_logo_custom_url', ''));

        $tenant->update(['settings' => $settings]);

        return back()->with('success', 'Communication settings saved.');
    }

    /**
     * Save (or reset) a message template. Reuses TenantEmailTemplate — the same
     * rows the jobs read. is_enabled=true means "use my custom copy"; the
     * built-in default is used when no enabled row exists. Receipts allow an
     * empty greeting (the layout stands on its own); body messages require a body.
     */
    public function saveTemplate(Request $request, string $type)
    {
        $tenant = tenant();
        $editors = collect($this->catalog())->pluck('editor', 'template'); // [template_type => editor]

        if (! $editors->has($type)) {
            return back()->with('error', 'Unknown message.');
        }

        if ($request->input('op') === 'reset') {
            \App\Models\Tenant\TenantEmailTemplate::where('tenant_id', $tenant->id)
                ->where('template_type', $type)
                ->delete();
            return back()->with('success', 'Reset to the built-in default.');
        }

        $subject = trim((string) $request->input('subject', ''));
        $body    = (string) $request->input('body', '');

        if ($subject === '') {
            return back()->with('error', 'Subject is required.')->withInput();
        }
        if ($editors->get($type) === 'body' && trim($body) === '') {
            return back()->with('error', 'The email body is required.')->withInput();
        }

        \App\Models\Tenant\TenantEmailTemplate::updateOrCreate(
            ['tenant_id' => $tenant->id, 'template_type' => $type],
            ['subject' => $subject, 'body_html' => $body, 'is_enabled' => true]
        );

        return back()->with('success', 'Message updated.');
    }

    /**
     * send a test of any message to a chosen address.
     * Reuses each message's real send path so the test matches what a customer
     * would receive. Receipts use the tenant's most recent real record; body
     * messages render the saved template (or built-in default) with sample data.
     * Always sends (ignores the on/off toggle) so it works as a pre-launch preview.
     */
    public function sendTest(Request $request, string $type)
    {
        $tenant  = tenant();
        $editors = collect($this->catalog())->pluck('editor', 'template');
        if (! $editors->has($type)) {
            return response()->json(['message' => 'Unknown message.'], 422);
        }

        $email = trim((string) $request->input('test_email', ''));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['message' => 'Enter a valid email address.'], 422);
        }

        try {
            if ($type === 'sale_receipt') {
                $sale = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
                    ->latest()->first();
                if (! $sale) {
                    return response()->json(['message' => 'No sale yet to base a test receipt on — ring one up first.'], 422);
                }
                \App\Jobs\SendSaleReceiptJob::dispatchSync($sale->id, $email, 'manual_resend');

            } elseif ($type === 'appointment_receipt') {
                $appt = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
                    ->latest()->first();
                if (! $appt) {
                    return response()->json(['message' => 'No appointment yet to base a test receipt on.'], 422);
                }
                \App\Jobs\SendAppointmentReceiptJob::dispatchSync($appt->id, $email, 'manual_resend');

            } else {
                // Body-type messages render through EmailService::send(). Delivery
                // splits into pickup/dropoff at the template level; test the pickup
                // variant as representative.
                $renderKey = [
                    'booking_confirmation' => 'booking_confirmation',
                    'appointment_reminder' => 'appointment_reminder',
                    'delivery_scheduled'   => 'delivery_pickup_scheduled',
                    'delivery_reminder'    => 'delivery_pickup_reminder',
                ][$type] ?? $type;

                // a test reset would need a real,
                // working token; issuing one by email button is not something
                // a preview should do.
                if ($type === 'password_reset') {
                    return response()->json([
                        'message' => 'Password reset can be edited here, but not test-sent — it needs a real reset link. Use "Forgot password" on the staff sign-in page to see it.',
                    ], 422);
                }

                \App\Services\EmailService::forTenant($tenant)->send($renderKey, $email, $this->sampleVars($tenant));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('comm_send_test_failed', [
                'tenant_id' => $tenant->id, 'type' => $type, 'error' => $e->getMessage(),
            ]);
            return response()->json(['message' => 'Could not send the test — check your email settings.'], 500);
        }

        return response()->json(['message' => 'Test sent to ' . $email . '.']);
    }

    /** Representative sample variables covering the placeholders across templates. */
    private function sampleVars($tenant): array
    {
        $accent = $tenant->accent_color ?? '#BEF264';
        return \App\Services\ClassMessages::sampleVars($tenant) + [ // MARKER-CLASSES-P5
            'first_name'       => 'Alex',
            'last_name'        => 'Rivera',
            'shop_name'        => $tenant->name,
            'ra_number'        => 'ITO-TEST-0001',
            'status'           => 'In progress',
            'status_note'      => '',
            'sale_number'      => 'S-TEST-0001',
            'recipient_name'   => 'Sam',
            'card_amount'      => '$50.00',
            'card_code'        => 'GC-TEST-0000-0000',
            'gift_message'     => 'Happy birthday — go get something good.',
            'gift_policy'      => \App\Services\Tenant\GiftCardService::config($tenant)['policy_line'],
            'balance_url'      => rtrim((string) $tenant->publicUrl(), '/') . '/gift-cards/balance',
            'card_type'        => 'E-gift card',
            'card_delivery'    => 'Sent to sam@example.com',
            'card_next_step'   => 'The code is in the recipient\'s email.',
            'date'             => now()->format('M j, Y'),
            'date_short'       => now()->addDay()->format('M j'),
            'date_human'       => now()->addDay()->format('l, F j'),
            'time_start'       => '2:00 PM',
            'time_end'         => '2:30 PM',
            'window'           => '2:00 – 2:30 PM',
            'appointment_date' => now()->addDay()->format('l, F j'),
            'appointment_time' => '2:00 PM',
            'when_human'       => now()->addDay()->format('l, F j') . ' at 2:00 PM',
            'when_sms'         => now()->addDay()->format('M j') . ' at 2:00 PM',
            'total'            => '$158.00',
            'accent'           => $accent,
            'accent_text'      => \App\Support\ColorHelper::accentTextColor($accent),
        ];
    }
}
