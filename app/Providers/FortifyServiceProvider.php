<?php
namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\{Hash, RateLimiter, Validator};
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\{Fortify, Contracts\ResetsUserPasswords};

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot'));
        Fortify::resetPasswordView(fn ($request) => view('auth.reset', ['request' => $request]));
        Fortify::authenticateUsing(function ($request) {
            $user = User::where('email', strtolower($request->email))->where('active', true)->first();
            return $user && Hash::check($request->password, $user->password) ? $user : null;
        });
        $this->app->bind(ResetsUserPasswords::class, fn () => new class implements ResetsUserPasswords {
            public function reset($user, array $input): void
            {
                Validator::make($input, ['password' => ['required', 'confirmed', Password::min(12)]])->validate();
                $user->forceFill(['password' => $input['password'], 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
                \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        });
        RateLimiter::for('login', fn ($request) => Limit::perMinute(5)->by(strtolower((string) $request->email).'|'.$request->ip()));
    }
}
