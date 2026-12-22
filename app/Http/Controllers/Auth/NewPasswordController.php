<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminPasswordPolicy;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset view.
     */
    public function create(Request $request): View
    {
        return view('auth.reset-password', ['request' => $request]);
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $account = User::where('email', $request->input('email'))->first();
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', AdminPasswordPolicy::rule($account)],
        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'password_changed_at' => now(),
                    'remember_token' => Str::random(60),
                ])->save();

                // G5 : un reset doit tuer toutes les sessions existantes
                // (une session volée ne survit pas au nouveau mot de
                // passe). Le parcours est invité : aucune session
                // courante à préserver.
                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }

                event(new PasswordReset($user));
            }
        );

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        if ($status == Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', __($status));
        }

        // D4 (vérification 14 points) : jeton invalide et compte inconnu
        // donnent exactement la même réponse générique — sinon ce
        // formulaire devient un oracle d'énumération de comptes, alors
        // que forgot-password/inscription sont déjà protégés (G1).
        $message = in_array($status, [Password::INVALID_USER, Password::INVALID_TOKEN], true)
            ? __('Ce lien de réinitialisation n\'est pas valide ou a expiré. Demandez-en un nouveau.')
            : __($status);

        return back()->withInput($request->only('email'))
            ->withErrors(['email' => $message]);
    }
}
