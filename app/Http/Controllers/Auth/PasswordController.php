<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AdminPasswordPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', AdminPasswordPolicy::rule($request->user()), 'confirmed'],
        ]);

        // G5 : invalider les autres sessions avant de changer le mot de
        // passe (logoutOtherDevices exige l'ancien mot de passe), puis
        // supprimer leurs lignes en base (driver database) car le
        // middleware AuthenticateSession n'est pas actif.
        Auth::logoutOtherDevices($validated['current_password']);

        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
            'password_changed_at' => now(),
        ])->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $request->user()->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        $request->session()->regenerate();

        // return back()->with('status', 'password-updated');

        return response()->json([
            'success' => true,
            'message' => 'Mot de passe mis à jour avec succès',
            'status' => 'password-updated',
        ]);
    }
}
