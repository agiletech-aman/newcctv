<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Providers\RouteServiceProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    // public function store(LoginRequest $request): RedirectResponse
    // {
    //     $request->authenticate();

    //     $request->session()->regenerate();

    //     $notification = array(
    //         'message' => 'User Login Successfully',
    //         'alert-type' => 'success'
    //     );


    //     return redirect()->intended(RouteServiceProvider::HOME)->with($notification);
    // }
   /*  public function store(LoginRequest $request): RedirectResponse
    {
        if (Auth::attempt($request->only('username', 'password'))) {
            $request->session()->regenerate();

            $notification = array(
                'message' => 'User Login Successfully',
                'alert-type' => 'success'
            );

            return redirect()->intended(RouteServiceProvider::HOME)->with($notification);
        }

        // If authentication fails
        $notification = array(
            'message' => 'Invalid credentials provided.',
            'alert-type' => 'error'
        );

        return redirect()->back()->with($notification)->withInput($request->only('username'));
    } */
   public function store(LoginRequest $request): RedirectResponse
   {
    $request->ensureIsNotRateLimited();

    $identifier = trim((string) $request->username);
    $authenticated = false;

    foreach (['email', 'username', 'unique_name'] as $loginField) {
        if (Auth::attempt([
            $loginField => $identifier,
            'password' => $request->password,
        ], $request->boolean('remember'))) {
            $authenticated = true;
            break;
        }
    }

    if ($authenticated) {
        RateLimiter::clear($request->throttleKey());
        $request->session()->regenerate();

        $user = Auth::user()->load(['region', 'warehouse']);

        return redirect()
            ->route($user->landingRoute(), $user->landingRouteParams())
            ->with([
                'message'    => 'User Login Successfully',
                'alert-type' => 'success',
            ]);
    }

    RateLimiter::hit($request->throttleKey());

    return redirect()->back()
        ->with([
            'message'    => 'Invalid credentials provided.',
            'alert-type' => 'error',
        ])
        ->withInput($request->only('username'));
   }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
