<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class SettingsController extends Controller
{
    public function edit() { return view('settings', ['settings' => Setting::current()]); }
    public function update(Request $request)
    {
        $data = $request->validate([
            'company' => 'required|string|max:200', 'logo' => 'nullable|uuid|exists:assets,id',
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'font' => 'required|in:Inter,Georgia',
            'currency' => 'required|in:EUR,USD,GBP,CHF', 'tax_rate' => 'required|numeric|min:0|max:100|decimal:0,2',
            'sender_name' => 'required|string|max:200', 'sender_email' => 'nullable|email|max:250',
            'email_subject' => 'required|string|max:200', 'email_message' => 'required|string|max:10000',
            'pdf_enabled' => 'required|boolean',
            'continuous_scroll' => 'required|boolean',
            'menu_font' => ['sometimes', 'required', Rule::in(array_keys(Setting::MENU_FONTS))],
            'menu_background' => ['sometimes', 'required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'menu_text_color' => ['sometimes', 'required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'menu_active_background' => ['sometimes', 'required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'menu_active_text_color' => ['sometimes', 'required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        Setting::updateOrCreate(['id' => 1], ['data' => array_replace(Setting::current(), $data)]);
        return back()->with('success', 'Einstellungen gespeichert. Veröffentlichte Dokumentstände behalten ihr bisheriges Branding.');
    }
}
