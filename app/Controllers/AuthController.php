<?php
namespace App\Controllers;

if (!defined('TIMERAPPORT')) { http_response_code(403); exit; }

use App\Core\Auth;
use App\Core\Session;
use App\Core\View;

final class AuthController
{
    public function showLogin(): void
    {
        if (Auth::check() || Auth::isAdmin()) {
            header('Location: ' . View::url(Auth::check() ? 'dashboard' : 'admin'));
            return;
        }
        View::render('login', [
            'error' => Session::getFlash('login_error'),
        ], null);
    }

    public function doLogin(): void
    {
        $email = (string)($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');

        if (Auth::tooManyAttempts(strtolower(trim($email)))) {
            Session::flash('login_error', t('login.error_locked'));
            header('Location: ' . View::url('login'));
            return;
        }

        if (Auth::attempt($email, $password)) {
            // Employees land on their day view; admin-only accounts
            // (no employee identity) land on the admin dashboard.
            header('Location: ' . View::url(Auth::check() ? 'dashboard' : 'admin'));
            return;
        }

        // Uniform message — reveals nothing about which part failed.
        Session::flash('login_error', t('login.error_invalid'));
        header('Location: ' . View::url('login'));
    }

    public function logout(): void
    {
        Auth::logout();
        header('Location: ' . View::url('login'));
    }
}
