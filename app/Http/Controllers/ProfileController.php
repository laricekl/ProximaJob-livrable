<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Mail\EmailVerificationMail;
use App\Models\EmailVerification;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Support\AdminPasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        if ($request->user()->entreprise) {
            return view('entreprise.profile', [
                'user' => $request->user(),
                'entreprise' => $request->user()->entreprise,
            ]);
        }

        return view('profile.edit', [
            'user' => $request->user()->load('cvProfile'),
            'cvProfile' => $request->user()->cvProfile,
        ]);
    }

    public function updateEnterprise(Request $request): RedirectResponse
    {
        $user = $request->user();
        $entreprise = $user->entreprise;
        abort_unless($entreprise, 404);

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
            'website' => ['nullable', 'url', 'max:255'],
            'neq' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($user->id),
            ],
            'telephone' => ['nullable', 'string', 'max:30'],
            'adresse' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        // NEQ en lecture seule après validation de l'entreprise : un
        // changement exigerait une revalidation, il est donc refusé ici
        // (seul un administrateur peut le corriger).
        $nouveauNeq = $validated['neq'] ?? null;
        $neqNormalise = fn (?string $neq) => preg_replace('/[^A-Z0-9]/', '', Str::upper((string) $neq));
        if ($entreprise->verified_at && $neqNormalise($nouveauNeq) !== $neqNormalise($entreprise->neq)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'neq' => 'Le NEQ ne peut plus être modifié après la validation de l\'entreprise. Contactez notre assistance pour toute correction.',
            ]);
        }

        if ($request->hasFile('logo')) {
            if ($entreprise->logo && Storage::disk('public')->exists($entreprise->logo)) {
                Storage::disk('public')->delete($entreprise->logo);
            }
            $validated['logo'] = $request->file('logo')->store('entreprises/logos', 'public');
        }

        // G11 : un changement d'adresse exige une re-vérification.
        $emailChange = Str::lower($validated['email']) !== Str::lower((string) $user->email);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'telephone' => $validated['telephone'] ?? null,
            'adresse' => $validated['adresse'] ?? null,
        ]);
        if ($emailChange) {
            $user->forceFill(['email_verified_at' => null])->save();
        }

        $entreprise->update([
            'company_name' => $validated['company_name'],
            'description' => $validated['description'] ?? null,
            'website' => $validated['website'] ?? null,
            'neq' => $validated['neq'] ?? null,
            'logo' => $validated['logo'] ?? $entreprise->logo,
        ]);

        if ($emailChange) {
            $this->envoyerVerificationEmail($user->fresh());
        }

        return Redirect::route('profile.edit')->with('status', 'enterprise-profile-updated');
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        // G11 : déjà remis à null ici, mais le lien de vérification
        // n'était jamais renvoyé.
        $emailChange = $request->user()->isDirty('email');
        if ($emailChange) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        if ($emailChange) {
            $this->envoyerVerificationEmail($request->user()->fresh());
        }
        if ($request->user()->cvProfile) {
            $request->user()->cvProfile->update([
                'nom' => $request->user()->name,
                'email' => $request->user()->email,
            ]);
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        // Suppression exhaustive et définitive (données, fichiers,
        // sessions, jetons, rôles) — pas un simple soft-delete.
        app(AccountDeletionService::class)->delete($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /**
     * G11/G3 : envoie un lien de vérification pour la nouvelle adresse
     * (token haché SHA-256 en base). Un échec d'envoi ne fait pas
     * échouer la mise à jour du profil (démo en MAIL_MAILER=log).
     */
    private function envoyerVerificationEmail(User $user): void
    {
        EmailVerification::where('email', $user->email)->delete();

        $token = Str::random(60);
        EmailVerification::create([
            'email' => $user->email,
            'token' => hash('sha256', $token),
            'created_at' => now(),
        ]);

        try {
            Mail::to($user->email)->send(new EmailVerificationMail($token, $user));
        } catch (\Throwable $e) {
            \Log::warning('Courriel de re-vérification non envoyé', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function changePassword(Request $request)
    {
        // Validation des données
        $validator = Validator::make($request->all(), [
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', AdminPasswordPolicy::rule(Auth::user()), 'confirmed'],
        ], [
            'current_password.required' => 'Le mot de passe actuel est requis',
            'new_password.required' => 'Le nouveau mot de passe est requis',
            'new_password.min' => 'Le nouveau mot de passe doit contenir au moins 8 caractères',
            'new_password.confirmed' => 'La confirmation du nouveau mot de passe ne correspond pas',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        // Récupérer l'utilisateur connecté
        $user = Auth::user();

        // Vérifier le mot de passe actuel
        if (! Hash::check($request->current_password, $user->password)) {
            return redirect()->back()
                ->with('error', 'Le mot de passe actuel est incorrect.')
                ->withInput();
        }

        // Vérifier que le nouveau mot de passe est différent de l'actuel
        if (Hash::check($request->new_password, $user->password)) {
            return redirect()->back()
                ->with('error', 'Le nouveau mot de passe doit être différent du mot de passe actuel.')
                ->withInput();
        }

        // G5 : invalider les autres sessions (voir PasswordController).
        Auth::logoutOtherDevices($request->current_password);

        // Mettre à jour le mot de passe
        $user->forceFill([
            'password' => Hash::make($request->new_password),
            'password_changed_at' => now(),
        ])->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        $request->session()->regenerate();

        return redirect()->back()
            ->with('success', 'Votre mot de passe a été modifié avec succès.');
    }
}
