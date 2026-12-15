<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Login extends Component
{
    public string $email = '';
    public string $password = '';
    public bool $remember = true;

    protected function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    protected function messages(): array
    {
        return [
            'email.required' => 'გთხოვთ, შეიყვანოთ ელ-ფოსტა.',
            'email.email' => 'გთხოვთ, შეიყვანოთ სწორი ელ-ფოსტის მისამართი.',
            'password.required' => 'გთხოვთ, შეიყვანოთ პაროლი.',
        ];
    }

    public function login()
    {
        $this->validate();

        $credentials = [
            'email' => trim($this->email),
            'password' => $this->password,
        ];

        if (! Auth::attempt($credentials, $this->remember)) {
            throw ValidationException::withMessages([
                'email' => 'ელ-ფოსტა ან პაროლი არასწორია.',
            ]);
        }

        session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
