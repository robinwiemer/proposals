<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        return view('customers.index', ['customers' => Customer::with('contacts')->withCount('proposals')->when($request->input('q'), fn ($q, $term) => $q->where('company', 'like', '%'.$term.'%'))->orderBy('company')->paginate(15)->withQueryString()]);
    }
    public function create() { return view('customers.edit', ['customer' => new Customer()]); }
    public function edit(Customer $customer) { return view('customers.edit', compact('customer')); }
    public function store(Request $request) { return $this->save($request, new Customer()); }
    public function update(Request $request, Customer $customer) { return $this->save($request, $customer); }
    private function save(Request $request, Customer $customer)
    {
        $data = $request->validate([
            'company' => 'required|string|max:200', 'address' => 'nullable|string|max:1500',
            'website' => 'nullable|url:http,https|max:500', 'notes' => 'nullable|string|max:10000',
            'contacts' => 'required|array|min:1|max:20', 'contacts.*.name' => 'required|string|max:200',
            'contacts.*.email' => 'required|email|max:250', 'contacts.*.phone' => 'nullable|string|max:80',
        ]);
        DB::transaction(function () use ($customer, $data) {
            $customer->fill(collect($data)->except('contacts')->all())->save();
            $customer->contacts()->delete();
            $customer->contacts()->createMany($data['contacts']);
        });
        return redirect()->route('customers.index')->with('success', 'Kunde gespeichert.');
    }
    public function destroy(Customer $customer)
    {
        if ($customer->proposals()->exists()) return back()->withErrors(['customer' => 'Dieser Kunde wird bereits in Angeboten verwendet und kann deshalb nicht gelöscht werden.']);
        $customer->delete();
        return back()->with('success', 'Kunde gelöscht.');
    }
}
