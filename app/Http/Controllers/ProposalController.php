<?php
namespace App\Http\Controllers;

use App\Models\{Customer, Proposal, Template, User, Product, ContentSnippet, Setting};
use App\Services\{DocumentContent, Pricing, ProposalWorkflow, DocumentRenderer};
use App\Jobs\SendProposal;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProposalController extends Controller
{
    public function index(Request $request, Pricing $pricing)
    {
        $query = Proposal::with(['customer', 'owner', 'publishedVersion', 'recipients']);
        if ($request->input('status') === 'archived') $query->whereNotNull('archived_at');
        else $query->whereNull('archived_at');
        if ($search = $request->input('q')) $query->where(fn ($q) => $q->where('title', 'like', '%'.$search.'%')->orWhere('number', 'like', '%'.$search.'%')->orWhereHas('customer', fn ($c) => $c->where('company', 'like', '%'.$search.'%')));
        if (in_array($request->input('status'), ['draft', 'accepted', 'declined'])) $query->where('status', $request->input('status'));
        if ($request->input('status') === 'open') $query->where('status', 'open')->where(fn ($q) => $q->whereNull('published_expires_at')->orWhere('published_expires_at', '>', now()));
        if ($request->input('status') === 'expired') $query->where('status', 'open')->where('published_expires_at', '<=', now());
        if ($request->filled('owner')) $query->where('user_id', (int) $request->input('owner'));
        $proposals = $query->latest('updated_at')->paginate(15)->withQueryString();
        return view('proposals.index', ['proposals' => $proposals, 'users' => User::where('active', true)->get(), 'pricing' => $pricing]);
    }
    public function create()
    {
        return view('proposals.create', ['customers' => Customer::with('contacts')->orderBy('company')->get(), 'templates' => Template::all(), 'settings' => Setting::current()]);
    }
    public function store(Request $request, ProposalWorkflow $workflow)
    {
        $data = $request->validate([
            'title' => 'required|string|max:250', 'customer_id' => 'required|exists:customers,id',
            'template_id' => 'nullable|exists:templates,id', 'currency' => 'required|in:EUR,USD,GBP,CHF',
            'expires_at' => 'nullable|date|after:today',
        ]);
        $proposal = Proposal::create([
            'title' => $data['title'], 'customer_id' => $data['customer_id'], 'user_id' => $request->user()->id,
            'currency' => $data['currency'], 'expires_at' => empty($data['expires_at']) ? null : \Carbon\Carbon::parse($data['expires_at'])->endOfDay(),
            'number' => 'ANG-'.now()->format('ym').'-'.strtoupper(Str::random(6)),
            'content' => !empty($data['template_id']) ? Template::findOrFail($data['template_id'])->content : DocumentContent::blank(),
        ]);
        $workflow->event($proposal, 'created', ['name' => $request->user()->name]);
        return redirect()->route('proposals.edit', $proposal);
    }
    public function show(Proposal $proposal, Pricing $pricing)
    {
        $proposal->load(['customer.contacts', 'owner', 'publishedVersion', 'recipients', 'signature', 'deliveries.recipient']);
        $events = $proposal->events()->with('recipient')->latest('created_at')->paginate(20);
        $totals = $pricing->calculate($proposal->publishedVersion?->snapshot['content'] ?? $proposal->content, $proposal->selections ?? []);
        $tracking = $proposal->events()->where('type', 'section')->get()->groupBy(fn ($event) => $event->data['title'] ?? 'Abschnitt')->map(fn ($events) => $events->sum(fn ($event) => $event->data['seconds'] ?? 0));
        return view('proposals.show', compact('proposal', 'events', 'totals', 'tracking'));
    }
    public function edit(Proposal $proposal)
    {
        abort_unless($proposal->editable(), 409, 'Dieses Angebot ist abgeschlossen oder archiviert.');
        return view('editor', ['record' => $proposal, 'kind' => 'proposal', 'products' => Product::all(), 'snippets' => ContentSnippet::all(), 'users' => User::where('active', true)->get()]);
    }
    public function update(Request $request, Proposal $proposal, ProposalWorkflow $workflow)
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1', 'content' => 'required|array',
            'title' => 'required|string|max:250', 'currency' => 'required|in:EUR,USD,GBP,CHF',
            'expires_at' => 'nullable|date', 'user_id' => ['required', Rule::exists('users', 'id')->where('active', true)],
        ]);
        $fresh = $workflow->save($proposal, $data['revision'], $data['content'], [
            'title' => $data['title'], 'currency' => $data['currency'], 'user_id' => $data['user_id'],
            'expires_at' => empty($data['expires_at']) ? null : \Carbon\Carbon::parse($data['expires_at'])->endOfDay(),
        ]);
        return response()->json(['revision' => $fresh->revision, 'saved_at' => now()->format('H:i:s')]);
    }
    public function publish(Request $request, Proposal $proposal, ProposalWorkflow $workflow)
    {
        $data = $request->validate(['revision' => 'required|integer']);
        $workflow->publish($proposal, $data['revision']);
        return back()->with('success', 'Der Dokumentstand ist veröffentlicht. Sie können jetzt Empfänger hinzufügen und den Link teilen.');
    }
    public function recipient(Request $request, Proposal $proposal, ProposalWorkflow $workflow)
    {
        $data = $request->validate(['name' => 'required|string|max:200', 'email' => 'required|email|max:250', 'is_signer' => 'required|boolean']);
        $workflow->recipient($proposal, [...$data, 'is_signer' => (bool) $data['is_signer']]);
        return back()->with('success', 'Empfänger und persönlicher Link wurden angelegt.');
    }
    public function revoke(Proposal $proposal, int $recipient, ProposalWorkflow $workflow)
    {
        DB::transaction(function () use ($proposal, $recipient, $workflow) {
            $fresh = Proposal::lockForUpdate()->findOrFail($proposal->id);
            $target = $fresh->recipients()->findOrFail($recipient);
            $target->update(['revoked_at' => now()]);
            $workflow->event($fresh, 'revoked', ['name' => $target->name], $target);
        }, 5);
        return back()->with('success', 'Der Empfängerlink wurde widerrufen.');
    }
    public function send(Request $request, Proposal $proposal)
    {
        $data = $request->validate(['subject' => 'required|string|max:200', 'message' => 'required|string|max:10000', 'recipient_id' => 'required|integer']);
        abort_unless($proposal->published_version_id && $proposal->status === 'open' && !$proposal->isExpired() && !$proposal->archived_at, 409, 'Bitte zuerst einen gültigen Dokumentstand veröffentlichen.');
        $recipient = $proposal->recipients()->whereNull('revoked_at')->findOrFail($data['recipient_id']);
        $delivery = $proposal->deliveries()->create(['recipient_id' => $recipient->id, 'subject' => $data['subject'], 'message' => $data['message']]);
        try {
            SendProposal::dispatchSync($delivery->id);
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput($data)->withErrors(['mail' => 'Der E-Mail-Versand ist fehlgeschlagen. Bitte prüfen Sie die SMTP-Einstellungen und versuchen Sie es erneut.']);
        }
        $delivery = $delivery->fresh();
        if (!in_array($delivery?->status, ['sent', 'logged'])) {
            return back()->withInput($data)->withErrors(['mail' => $delivery?->error ?? 'Die E-Mail konnte nicht versendet werden.']);
        }
        return back()->with('success', $delivery->status === 'logged' ? 'Testversand lokal protokolliert. Es wurde keine externe E-Mail verschickt.' : 'Die E-Mail wurde an den Mailtransport übergeben.');
    }
    public function duplicate(Proposal $proposal)
    {
        $copy = $proposal->replicate(['number', 'published_version_id', 'published_revision', 'published_at', 'published_expires_at', 'accepted_at', 'archived_at', 'expires_at', 'selections']);
        if ($proposal->status === 'accepted') {
            $snapshot = $proposal->publishedVersion->snapshot;
            $copy->content = $snapshot['content'];
            $copy->title = $snapshot['title'];
            $copy->currency = $snapshot['currency'];
        }
        $copy->title .= ' – Kopie';
        $copy->number = 'ANG-'.now()->format('ym').'-'.strtoupper(Str::random(6));
        $copy->status = 'draft'; $copy->revision = 1; $copy->user_id = auth()->id();
        $copy->save();
        return redirect()->route('proposals.edit', $copy)->with('success', 'Eine unabhängige Kopie wurde erstellt.');
    }
    public function archive(Proposal $proposal)
    {
        DB::transaction(function () use ($proposal) {
            $fresh = Proposal::lockForUpdate()->findOrFail($proposal->id);
            $fresh->update(['archived_at' => $fresh->archived_at ? null : now()]);
        }, 5);
        return back()->with('success', 'Archivstatus geändert.');
    }
    public function destroy(Proposal $proposal)
    {
        $archived = DB::transaction(function () use ($proposal) {
            $fresh = Proposal::lockForUpdate()->findOrFail($proposal->id);
            $archived = (bool) $fresh->archived_at;
            // Signatures reference the proposal, version and recipient without cascading.
            $fresh->signature()->delete();
            // Versions, recipients, events and deliveries cascade with the proposal.
            $fresh->delete();
            return $archived;
        }, 5);

        return redirect()->route('proposals.index', $archived ? ['status' => 'archived'] : [])
            ->with('success', 'Angebot endgültig gelöscht.');
    }
    public function preview(Proposal $proposal, DocumentRenderer $renderer, Request $request)
    {
        return $renderer->view($proposal, null, $request->boolean('published'));
    }
    public function pdf(Proposal $proposal, DocumentRenderer $renderer)
    {
        return $renderer->pdf($proposal);
    }
    public function previewPrice(Request $request, Proposal $proposal, DocumentRenderer $renderer, Pricing $pricing)
    {
        $data = $request->validate(['selection' => 'present|array']);
        $snapshot = $renderer->data($proposal, null, $request->boolean('published'))['snapshot'];
        return response()->json($pricing->calculate($snapshot['content'], $data['selection']));
    }
}
