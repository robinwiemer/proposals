<?php
namespace App\Http\Controllers;

use App\Models\{Template, Product, ContentSnippet, Proposal};
use App\Services\{DocumentContent, DocumentRenderer, Pricing};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LibraryController extends Controller
{
    public function index()
    {
        return view('library.index', ['templates' => Template::orderBy('name')->get(), 'snippets' => ContentSnippet::latest()->get()]);
    }
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150', 'description' => 'nullable|string|max:1000', 'category' => 'required|string|max:60',
            'document_type' => ['sometimes', 'required', Rule::in(array_keys(Proposal::DOCUMENT_TYPES))],
        ]);
        $type = $data['document_type'] ?? Proposal::TYPE_PROPOSAL;
        $template = Template::create([...$data, 'content' => DocumentContent::blank(contract: $type === Proposal::TYPE_CONTRACT)]);
        return redirect()->route('templates.edit', $template);
    }
    public function edit(Template $template)
    {
        return view('editor', ['record' => $template, 'kind' => 'template', 'products' => Product::all(), 'snippets' => ContentSnippet::all(), 'users' => collect()]);
    }
    public function preview(Template $template, DocumentRenderer $renderer)
    {
        return view('public.document', $renderer->templateData($template));
    }
    public function previewPrice(Request $request, Template $template, Pricing $pricing)
    {
        $data = $request->validate(['selection' => 'present|array']);
        abort_if($template->isContract(), 409, 'Für diese Vertragsvorlage gibt es keine Preisauswahl.');
        return response()->json($pricing->calculate($template->content, $data['selection']));
    }
    public function update(Request $request, Template $template, DocumentContent $documents, Pricing $pricing)
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1', 'content' => 'required|array', 'name' => 'required|string|max:150',
            'category' => 'required|string|max:60', 'description' => 'nullable|string|max:1000',
            'document_type' => ['sometimes', 'required', Rule::in(array_keys(Proposal::DOCUMENT_TYPES))],
        ]);
        $content = $documents->clean($data['content']);
        $pricing->calculate($content);
        $revision = DB::transaction(function () use ($template, $data, $content) {
            $fresh = Template::lockForUpdate()->findOrFail($template->id);
            abort_unless($fresh->revision === $data['revision'], 409, 'Diese Vorlage wurde inzwischen geändert. Bitte laden Sie den aktuellen Stand.');
            $fresh->update([
                'name' => $data['name'], 'category' => $data['category'], 'description' => $data['description'] ?? null,
                'document_type' => $data['document_type'] ?? $fresh->document_type,
                'content' => $content, 'revision' => $fresh->revision + 1,
            ]);
            return $fresh->revision;
        }, 5);
        return response()->json(['revision' => $revision, 'saved_at' => now()->format('H:i:s')]);
    }
    public function rename(Request $request, Template $template)
    {
        $data = $request->validate(['name' => 'required|string|max:150']);
        DB::transaction(function () use ($template, $data) {
            $fresh = Template::lockForUpdate()->findOrFail($template->id);
            $fresh->update(['name' => $data['name'], 'revision' => $fresh->revision + 1]);
        }, 5);

        return redirect()->route('templates.index')->with('success', 'Vorlage umbenannt.');
    }
    public function duplicate(Template $template)
    {
        $copy = $template->replicate(); $copy->name .= ' – Kopie'; $copy->revision = 1; $copy->save();
        return redirect()->route('templates.edit', $copy);
    }
    public function destroy(Template $template)
    {
        $template->delete();
        return redirect()->route('templates.index')->with('success', 'Vorlage gelöscht. Bereits erstellte Angebote bleiben erhalten.');
    }
    public function snippet(Request $request, DocumentContent $documents)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'kind' => 'required|in:block,section', 'content' => 'required|array']);
        $test = DocumentContent::blank();
        $test['sections'] = $data['kind'] === 'section' ? [$data['content']] : [['id' => 'snippet-section', 'title' => 'Baustein', 'blocks' => [$data['content']]]];
        $clean = $documents->clean($test);
        $snippet = ContentSnippet::create([...$data, 'content' => $data['kind'] === 'section' ? $clean['sections'][0] : $clean['sections'][0]['blocks'][0]]);
        return response()->json($snippet);
    }
    public function deleteSnippet(ContentSnippet $snippet)
    {
        $snippet->delete();
        return redirect()->route('templates.index', ['tab' => 'snippets'])->with('success', 'Baustein gelöscht.');
    }
}
