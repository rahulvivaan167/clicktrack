<?php

declare(strict_types=1);

namespace Clicktrack\Controllers;

use Clicktrack\Auth\Auth;
use Clicktrack\Http\Flash;
use Clicktrack\Http\Request;
use Clicktrack\Http\Response;
use Clicktrack\Repositories\UserRepository;
use Clicktrack\Security\RateLimiter;

final class AuthController extends Controller
{
    public function show(Request $request): Response
    {
        if ((new UserRepository())->count() === 0) return $this->redirect('/setup');
        if (Auth::check()) return $this->redirect('/');
        return $this->view('auth.login', ['title' => 'Sign in', 'old' => Flash::pullOld()], 'auth');
    }

    public function login(Request $request): Response
    {
        $this->verifyCsrf($request);
        $email = strtolower($request->string('email'));
        $password = (string) $request->input('password', '');

        $limiter = new RateLimiter();
        $key = 'login:' . $request->ip() . ':' . $email;
        if (!$limiter->hit($key, (int) config('security.login_rate_limit', 10), (int) config('security.login_window_seconds', 900))) {
            $this->flash('error', 'Too many sign-in attempts. Wait 15 minutes and try again.');
            return $this->redirect('/login');
        }

        if (!Auth::attempt($email, $password)) {
            Flash::old(['email' => $email]);
            $this->flash('error', 'That email and password do not match.');
            return $this->redirect('/login');
        }

        $limiter->clear($key);
        $this->audit($request, 'user.login', 'user', Auth::id());
        $intended = (string) ($_SESSION['intended'] ?? '/');
        unset($_SESSION['intended']);
        return $this->redirect(str_starts_with($intended, '/') && !str_starts_with($intended, '//') ? $intended : '/');
    }

    public function logout(Request $request): Response
    {
        $this->verifyCsrf($request);
        Auth::logout();
        return $this->redirect('/login');
    }
}
