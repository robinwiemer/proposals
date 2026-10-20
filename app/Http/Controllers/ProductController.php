<?php
namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        return view('products.index', ['products' => Product::when($request->input('q'), fn ($q, $term) => $q->where('name', 'like', '%'.$term.'%'))->orderBy('name')->paginate(15)]);
    }
    public function create() { return view('products.edit', ['product' => new Product(['tax_rate' => \App\Models\Setting::current()['tax_rate'], 'billing' => 'once', 'unit_price' => '0.00'])]); }
    public function edit(Product $product) { return view('products.edit', compact('product')); }
    public function store(Request $request) { return $this->save($request, new Product()); }
    public function update(Request $request, Product $product) { return $this->save($request, $product); }
    private function save(Request $request, Product $product)
    {
        $product->fill($request->validate(['name' => 'required|string|max:200', 'description' => 'nullable|string|max:3000', 'unit_price' => 'required|numeric|min:0|max:99999999.99|decimal:0,2', 'tax_rate' => 'required|numeric|min:0|max:100|decimal:0,2', 'billing' => 'required|in:once,month,year']))->save();
        return redirect()->route('products.index')->with('success', 'Leistung gespeichert.');
    }
    public function destroy(Product $product)
    {
        $product->delete();
        return back()->with('success', 'Leistung aus dem Katalog entfernt. Bestehende Angebote bleiben erhalten.');
    }
}
