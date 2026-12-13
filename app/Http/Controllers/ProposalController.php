<?php
namespace App\Http\Controllers;

use App\Models\{Customer, Proposal, Template, User, Product, ContentSnippet, Setting};
use App\Services\{DocumentContent, Pricing, ProposalWorkflow, DocumentRenderer, ProposalMailer};
use Brick\Math\BigDecimal;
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
            'document_type' => ['nullable', Rule::in(array_keys(Proposal::DOCUMENT_TYPES))],
        ]);
        $template = isset($data['template_id']) ? Template::findOrFail($data['template_id']) : null;
        $type = $data['document_type'] ?? $template?->document_type ?? Proposal::TYPE_PROPOSAL;
        $proposal = Proposal::create([
            'title' => $data['title'], 'customer_id' => $data['customer_id'], 'user_id' => $request->user()->id,
            'document_type' => $type,
            'currency' => $data['currency'], 'expires_at' => empty($data['expires_at']) ? null : \Carbon\Carbon::parse($data['expires_at'])->endOfDay(),
            'number' => 'ANG-'.now()->format('ym').'-'.strtoupper(Str::random(6)),
            'content' => $template?->content ?? DocumentContent::blank(contract: $type === Proposal::TYPE_CONTRACT),
        ]);
        $workflow->event($proposal, 'created', ['name' => $request->user()->name]);
        return redirect()->route('proposals.edit', $proposal);
    }
    public function show(Proposal $proposal, Pricing $pricing)
    {
        $proposal->load(['customer.contacts', 'owner', 'publishedVersion', 'recipients', 'signature', 'deliveries.recipient']);
        $events = $proposal->events()->with('recipient')->latest('created_at')->paginate(20);
        $totals = $proposal->displaysContract() ? null : $pricing->calculate($proposal->publishedVersion?->snapshot['content'] ?? $proposal->content, $proposal->selections ?? []);
        $tracking = $proposal->events()->where('type', 'section')->get()->groupBy(fn ($event) => $event->data['title'] ?? 'Abschnitt')->map(fn ($events) => $events->sum(fn ($event) => $event->data['seconds'] ?? 0));
        return view('proposals.show', compact('proposal', 'events', 'totals', 'tracking'));
    }
    public function edit(Proposal $proposal)
    {
        abort_unless($proposal->editable(), 409, 'Dieses Angebot ist abgeschlossen oder archiviert.');
        return view('editor', ['record' => $proposal, 'kind' => 'proposal', 'products' => Product::all(), 'snippets' => ContentSnippet::all(), 'users' => User::where('active', true)->get()]);
    }
    public function updateContractValue(Request $request, Proposal $proposal)
    {
        $amount = $request->input('contract_value');
        if (is_string($amount)) {
            if (preg_match('/\A\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?\z/', $amount)) {
                $amount = str_replace('.', '', $amount);
            }
            $request->merge(['contract_value' => str_replace(',', '.', $amount)]);
        }
        $data = $request->validate([
            'contract_value' => ['present', 'nullable', 'string', 'regex:/\A\d{1,8}(?:\.\d{1,2})?\z/'],
        ], [
            'contract_value.regex' => 'Gib einen EUR-Betrag mit höchstens zwei Nachkommastellen ein.',
        ]);
        $cents = $data['contract_value'] === null ? null : BigDecimal::of($data['contract_value'])->multipliedBy(100)->toInt();

        DB::transaction(function () use ($proposal, $cents) {
            $fresh = Proposal::lockForUpdate()->findOrFail($proposal->id);
            abort_unless($fresh->canSetContractValue(), 409, 'Ein interner Vertragswert ist nur für Verträge verfügbar.');
            $fresh->update(['contract_value_eur_cents' => $cents]);
        }, 5);

        return redirect()->route('proposals.show', $proposal)->with('success', 'Interner Vertragswert gespeichert.');
    }
    public function update(Request $request, Proposal $proposal, ProposalWorkflow $workflow)
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1', 'content' => 'required|array',
            'title' => 'required|string|max:250', 'currency' => 'required|in:EUR,USD,GBP,CHF',
            'expires_at' => 'nullable|date', 'user_id' => ['required', Rule::exists('users', 'id')->where('active', true)],
            'document_type' => ['sometimes', 'required', Rule::in(array_keys(Proposal::DOCUMENT_TYPES))],
        ]);
        $fresh = $workflow->save($proposal, $data['revision'], $data['content'], [
            ...array_intersect_key($data, ['document_type' => true]),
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
    public function send(Request $request, Proposal $proposal, ProposalMailer $mailer)
    {
        $data = $request->validate(['subject' => 'required|string|max:200', 'message' => 'required|string|max:10000', 'recipient_id' => 'required|integer']);
        abort_unless($proposal->published_version_id && $proposal->status === 'open' && !$proposal->isExpired() && !$proposal->archived_at, 409, 'Bitte zuerst einen gültigen Dokumentstand veröffentlichen.');
        $recipient = $proposal->recipients()->whereNull('revoked_at')->findOrFail($data['recipient_id']);
        $delivery = $proposal->deliveries()->create(['recipient_id' => $recipient->id, 'subject' => $data['subject'], 'message' => $data['message'], 'status' => 'pending']);
        $delivery = $mailer->send($delivery);
        return match ($delivery->status) {
            'sent' => back()->with('success', 'Die E-Mail wurde versendet.'),
            'logged' => back()->with('success', 'Der Testversand wurde lokal protokolliert.'),
            default => back()->withErrors(['mail' => $delivery->error ?? 'Der Versand läuft bereits.'])->withInput(),
        };
    }
    public function duplicate(Proposal $proposal)
    {
        $copy = $proposal->replicate(['number', 'published_version_id', 'published_revision', 'published_at', 'published_expires_at', 'accepted_at', 'archived_at', 'expires_at', 'selections', 'contract_value_eur_cents']);
        if ($proposal->status === 'accepted') {
            $snapshot = $proposal->publishedVersion->snapshot;
            $copy->content = $snapshot['content'];
            $copy->title = $snapshot['title'];
            $copy->currency = $snapshot['currency'];
            $copy->document_type = $snapshot['document_type'] ?? Proposal::TYPE_PROPOSAL;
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
        abort_if(Proposal::snapshotIsContract($snapshot), 409, 'Für diesen Vertrag gibt es keine Preisauswahl.');
        return response()->json($pricing->calculate($snapshot['content'], $data['selection']));
    }
}
