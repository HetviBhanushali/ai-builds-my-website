<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    // Show the registration form.
    public function showRegister()
    {
        return view('auth.register');
    }

    // Handle the registration form.
    public function register(Request $request)
    {
        // If any rule fails, Laravel redirects back with error messages.
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        // Log the new user in straight away.
        Auth::login($user);

        // New session id after login, which prevents "session fixation" attacks.
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    // Show the login form.
    public function showLogin()
    {
        return view('auth.login');
    }

    // Handle the login form.
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // Auth::attempt checks the email and compares the hashed password.
        // The second argument is the "remember me" checkbox.
        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            // "intended" sends the user to the page they originally wanted.
            return redirect()->intended(route('dashboard'));
        }

        // One generic message, so attackers can't tell whether the email exists.
        return back()
            ->withErrors(['email' => 'These credentials do not match our records.'])
            ->onlyInput('email');   // keep the email typed, but never the password
    }

    // Log the user out.
    public function logout(Request $request)
    {
        Auth::logout();

        // Destroy the old session and create a fresh CSRF token.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}