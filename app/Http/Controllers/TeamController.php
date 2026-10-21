<?php
namespace App\Http\Controllers;
use App\Models\{Invitation, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Mail};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class TeamController extends Controller
{
    public function index() { return view('team', ['users' => User::orderBy('name')->get(), 'invitations' => Invitation::whereNull('accepted_at')->latest()->get()]); }
    public function invite(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'email' => 'required|email|max:250|unique:users,email', 'role' => 'required|in:admin,member']);
        $token = Str::random(64);
        Invitation::updateOrCreate(['email' => strtolower($data['email'])], [...$data, 'email' => strtolower($data['email']), 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(48), 'accepted_at' => null]);
        $link = route('invitation.show', $token);
        try {
            Mail::raw("Hallo {$data['name']},\n\nSie wurden zu proposals eingeladen. Über diesen Link können Sie innerhalb von 48 Stunden Ihr Konto anlegen:\n\n{$link}", fn ($mail) => $mail->to($data['email'])->subject('Ihre Einladung zu proposals'));
        } catch (\Throwable $e) {
            report($e);
            return back()->with('invitation_link', $link)->withErrors(['mail' => 'Der Versand ist fehlgeschlagen. Sie können den Einladungslink kopieren.']);
        }
        return back()->with('invitation_link', $link)->with('success', in_array(config('mail.default'), ['log', 'array']) ? 'Einladung erstellt und lokal protokolliert. Der Link kann direkt geteilt werden.' : 'Einladung versendet.');
    }
    public function update(Request $request, User $user)
    {
        $data = $request->validate(['role' => 'required|in:admin,member', 'active' => 'required|boolean']);
        DB::transaction(function () use ($user, $data) {
            $admins = User::where('role', 'admin')->where('active', true)->lockForUpdate()->get();
            if ($user->role === 'admin' && $user->active && ($data['role'] !== 'admin' || !$data['active']) && $admins->count() === 1) {
                throw \Illuminate\Validation\ValidationException::withMessages(['role' => 'Mindestens ein aktiver Administrator muss erhalten bleiben.']);
            }
            $user->update($data);
            if (!$data['active']) DB::table('sessions')->where('user_id', $user->id)->delete();
        }, 5);
        return back()->with('success', 'Benutzerrechte gespeichert.');
    }
    public function revoke(Invitation $invitation)
    {
        $invitation->delete();
        return back()->with('success', 'Einladung widerrufen.');
    }
    public function showInvitation(string $token)
    {
        return view('auth.invitation', ['invitation' => $this->invitation($token), 'token' => $token]);
    }
    public function acceptInvitation(Request $request, string $token)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'password' => ['required', 'confirmed', Password::min(12)]]);
        $user = DB::transaction(function () use ($token, $data) {
            $invitation = $this->invitation($token, true);
            abort_if(User::where('email', $invitation->email)->exists(), 409, 'Für diese E-Mail-Adresse gibt es bereits ein Konto.');
            $user = User::create(['name' => $data['name'], 'email' => $invitation->email, 'password' => $data['password'], 'role' => $invitation->role, 'active' => true]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $invitation->update(['accepted_at' => now()]);
            return $user;
        }, 5);
        auth()->login($user); $request->session()->regenerate();
        return redirect()->route('dashboard')->with('success', 'Willkommen bei proposals!');
    }
    private function invitation(string $token, bool $lock = false): Invitation
    {
        $query = Invitation::where('token_hash', hash('sha256', $token));
        if ($lock) $query->lockForUpdate();
        $invitation = $query->firstOrFail();
        abort_if($invitation->accepted_at || $invitation->expires_at->isPast(), 410, 'Diese Einladung ist abgelaufen oder wurde bereits verwendet.');
        return $invitation;
    }
    public function profile() { return view('profile'); }
    public function saveProfile(Request $request)
    {
        $user = $request->user();
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
        $emailChanged = $request->input('email') !== $user->email;
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:250', Rule::unique('users', 'email')->ignore($user)],
            'current_password' => [Rule::requiredIf($emailChanged || $request->filled('password')), 'nullable', 'current_password'],
            'password' => ['nullable', 'confirmed', Password::min(12)],
        ], [
            'email.unique' => 'Diese E-Mail-Adresse wird bereits von einem anderen Konto verwendet.',
            'current_password.required' => 'Bitte bestätigen Sie die Änderung der E-Mail-Adresse oder des Passworts mit Ihrem bisherigen Passwort.',
        ]);

        DB::transaction(function () use ($request, $user, $data, $emailChanged) {
            if ($emailChanged) {
                app('auth.password.broker')->deleteToken($user);
                $user->email_verified_at = null;
            }
            $user->fill(['name' => $data['name'], 'email' => $data['email']]);
            if (!empty($data['password'])) {
                $user->password = $data['password'];
            }
            if ($emailChanged || !empty($data['password'])) {
                $user->remember_token = Str::random(60);
                DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
            }
            $user->save();
        });
        return back()->with('success', 'Profil gespeichert.');
    }
}
