<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Réponse toujours identique : on ne révèle jamais si un compte existe pour cet e-mail.
        try {
            Password::sendResetLink($request->only('email'));
        } catch (\Throwable $e) {
            \App\Support\JournalEmails::echec((string) $request->input('email'), 'ResetPassword', $e);
            throw $e;
        }

        return back()->with('status', __('passwords.user'));
    }
}
