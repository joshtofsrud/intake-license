<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\TenantCustomer;
use App\Models\Tenant\TenantThread;
use App\Services\Tenant\InboxService;
use Illuminate\Http\Request;

/**
 * Unified inbox (phase 1: SMS). Gated on the unified_inbox addon at the
 * top of every action — nav hides it, this 403s direct hits.
 */
class InboxController extends Controller
{
    public function __construct(
        protected InboxService $inbox,
    ) {}

    private function gate(): void
    {
        abort_unless(tenant()?->unified_inbox_enabled, 403, 'The Unified Inbox add-on is not active.');
    }

    public function index(Request $request)
    {
        $this->gate();
        $tenant = tenant();

        $filter = in_array($request->query('filter'), ['all', 'unread', 'closed'], true)
            ? $request->query('filter') : 'all';

        // a search spans every bucket. Narrowing by the
        // status pill while someone is hunting for a conversation is how you
        // get "it's not there" for a thread that is simply closed.
        $q = trim((string) $request->query('q', ''));
        $searching = $q !== '';

        $threads = TenantThread::where('tenant_id', $tenant->id)
            ->when(! $searching && $filter === 'unread', fn ($qb) => $qb->where(fn ($qq) => $qq->where('unread_count', '>', 0)->orWhere('status', 'needs_reply')))
            ->when(! $searching && $filter === 'closed', fn ($qb) => $qb->where('status', 'closed'))
            ->when(! $searching && $filter === 'all', fn ($qb) => $qb->where('status', '!=', 'closed'))
            ->when($searching, function ($qb) use ($q) {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
                $qb->where(function ($w) use ($like, $q) {
                    // MARKER-NAME-SEARCH: full names, in any order
                    $w->whereHas('customer', fn ($c) => \App\Support\CustomerMatch::apply($c, $q, ['business_name', 'email', 'phone']))
                      ->orWhereHas('messages', fn ($m) => $m->where('body', 'like', $like));
                });
            })
            ->with(['customer:id,first_name,last_name,business_name,customer_type,phone,email,sms_opt_out_at', 'latestMessage'])
            ->orderByDesc('last_message_at')
            ->limit(100)
            ->get();

        // when the hit was in a message, show that
        // message rather than the newest one. One query for the page.
        $searchHits = [];
        if ($searching && $threads->isNotEmpty()) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            $searchHits = \App\Models\Tenant\TenantMessage::query()
                ->whereIn('thread_id', $threads->pluck('id'))
                ->where('body', 'like', $like)
                ->orderByDesc('created_at')
                ->get(['thread_id', 'body', 'created_at'])
                ->groupBy('thread_id')
                ->map(fn ($rows) => $rows->first())
                ->all();
        }

        $needsReplyCount = TenantThread::where('tenant_id', $tenant->id)
            ->where(fn ($q) => $q->where('unread_count', '>', 0)->orWhere('status', 'needs_reply'))
            ->count();

        $selected = null;
        if ($request->query('thread')) {
            $selected = TenantThread::where('tenant_id', $tenant->id)
                ->where('id', $request->query('thread'))
                ->with(['customer', 'messages'])
                ->first();
            if ($selected) {
                $this->inbox->markRead($selected);
            }
        }

        return view('tenant.inbox.index', compact('threads', 'filter', 'selected', 'needsReplyCount', 'q', 'searching', 'searchHits'));
    }

    public function send(Request $request, string $id)
    {
        $this->gate();
        $tenant = tenant();

        $request->validate([
            'body'          => ['required', 'string', 'max:1200'],
            'as_note'       => ['nullable', 'boolean'],
            'reply_channel' => ['nullable', 'in:sms,email'],
        ]);

        $thread = TenantThread::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();

        try {
            if ($request->boolean('as_note')) {
                $this->inbox->postNote($thread, $request->input('body'), auth('tenant')->id());
            } else {
                $this->inbox->postOutbound($tenant, $thread, $request->input('body'), auth('tenant')->id(), $request->input('reply_channel'));
            }
        } catch (\RuntimeException $e) {
            return redirect()->route('tenant.inbox.index', ['thread' => $thread->id])
                ->withErrors(['body' => $e->getMessage()]);
        }

        return redirect()->route('tenant.inbox.index', ['thread' => $thread->id]);
    }

    // soft-delete a single message, scoped to this tenant.
    public function deleteMessage(string $id)
    {
        $tenant = tenant();
        $message = \App\Models\Tenant\TenantMessage::whereHas('thread', function ($q) use ($tenant) {
            $q->where('tenant_id', $tenant->id);
        })->findOrFail($id);

        $message->delete();

        return back()->with('success', 'Message deleted.');
    }

    public function toggleStatus(Request $request, string $id)
    {
        $this->gate();
        $tenant = tenant();

        $thread = TenantThread::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();
        $thread->update(['status' => $thread->status === 'closed' ? 'open' : 'closed']);

        return redirect()->route('tenant.inbox.index', ['thread' => $thread->id]);
    }

    /** Start (or resume) a conversation with a customer — used by quick actions. */
    public function start(Request $request)
    {
        $this->gate();
        $tenant = tenant();

        $request->validate([
            'customer_id' => ['required', 'string', 'uuid'],
            'body'        => ['required', 'string', 'max:1200'],
            'channel'     => ['nullable', 'in:sms,email'],
            'about_type'  => ['nullable', 'in:sale,appointment'],
            'about_id'    => ['nullable', 'string', 'uuid'],
        ]);

        $customer = TenantCustomer::where('tenant_id', $tenant->id)
            ->where('id', $request->input('customer_id'))->firstOrFail();

        // optional "about" tag (sent from a sale page). Only kept when the
        // record is this tenant's and belongs to this customer.
        $about = null;
        if ($request->input('about_type') === 'sale' && $request->input('about_id')) {
            $aboutSale = \App\Models\Tenant\TenantSale::where('tenant_id', $tenant->id)
                ->where('customer_id', $customer->id)
                ->find($request->input('about_id'), ['id', 'sale_number']);
            if ($aboutSale) {
                $about = ['type' => 'sale', 'id' => $aboutSale->id, 'label' => 'Sale ' . $aboutSale->sale_number];
            }
        }

        // MARKER-MESSAGE-COMPOSER: a work order can be the "about" record too
        if ($request->input('about_type') === 'appointment' && $request->input('about_id')) {
            $aboutAppt = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
                ->where('customer_id', $customer->id)
                ->find($request->input('about_id'), ['id', 'ra_number']);
            if ($aboutAppt) {
                $about = ['type' => 'appointment', 'id' => $aboutAppt->id, 'label' => 'Work order ' . $aboutAppt->ra_number];
            }
        }

        // channel comes from the compose panel; it seeds the
        // thread when new and is passed explicitly so postOutbound can't infer.
        $channel = $request->input('channel', 'sms');

        $thread = $this->inbox->threadFor($tenant, $customer, $channel);

        try {
            $this->inbox->postOutbound($tenant, $thread, $request->input('body'), auth('tenant')->id(), $channel, $about);
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
            return back()->withErrors(['body' => $e->getMessage()])->withInput();
        }

        // the in-page composer (work order, dashboard) stays where it is
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'url' => route('tenant.inbox.index', ['thread' => $thread->id])]);
        }

        if ($about && $request->boolean('stay')) {
            return back()->with('flash', 'Message sent. It is in the inbox under ' . ($customer->fullName() ?: 'this customer') . '.');
        }

        return redirect()->route('tenant.inbox.index', ['thread' => $thread->id]);
    }
}
