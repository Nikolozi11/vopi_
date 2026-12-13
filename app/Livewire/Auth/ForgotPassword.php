<?php

namespace App\Livewire\Auth;

use App\Mail\PasswordResetMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Livewire\Component;

class ForgotPassword extends Component
{
    public string $email = '';
    public bool $sent = false;

    public function send(): void
    {
        $this->validate(['email' => 'required|email'], [
            'email.required' => 'ჩაწერე ელფოსტა.',
            'email.email' => 'ელფოსტის ფორმატი არასწორია.',
        ]);

        try {
            Password::sendResetLink(['email' => $this->email], function ($user, string $token) {
                $link = url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));
                $name = explode(' ', trim((string) $user->name))[0] ?: 'მომხმარებელო';
                $minutes = (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire', 60);

                Mail::to($user->getEmailForPasswordReset())->send(new PasswordResetMail($name, $link, $minutes));
            });
        } catch (\Throwable $e) {
            logger()->error('Password reset mail failed: ' . $e->getMessage());
        }

        // ყოველთვის ერთი და იგივე პასუხი, რომ ელფოსტის არსებობა არ გამჟღავნდეს
        $this->sent = true;
    }

    public function render()
    {
        return view('livewire.auth.forgot-password')->layout('layouts.app');
    }
}
