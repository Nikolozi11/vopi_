<?php

namespace App\Livewire\Auth;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;

class ResetPassword extends Component
{
    public string $token = '';

    #[Url]
    public string $email = '';

    public string $password = '';
    public string $password_confirmation = '';
    public bool $done = false;

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function save(): void
    {
        $this->validate([
            'email' => 'required|email',
            'password' => 'required|min:8|confirmed',
        ], [
            'email.required' => 'ელფოსტა აუცილებელია.',
            'email.email' => 'ელფოსტის ფორმატი არასწორია.',
            'password.required' => 'ჩაწერე ახალი პაროლი.',
            'password.min' => 'პაროლი მინიმუმ 8 სიმბოლო უნდა იყოს.',
            'password.confirmed' => 'პაროლები ერთმანეთს არ ემთხვევა.',
        ]);

        $status = Password::reset(
            ['email' => $this->email, 'password' => $this->password, 'password_confirmation' => $this->password_confirmation, 'token' => $this->token],
            function ($user, string $password) {
                $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            $this->done = true;
            $this->reset(['password', 'password_confirmation']);

            return;
        }

        $this->addError('email', 'ბმული არასწორია ან ვადა გაუვიდა. მოითხოვე პაროლის აღდგენა თავიდან.');
    }

    public function render()
    {
        return view('livewire.auth.reset-password')->layout('layouts.app');
    }
}
