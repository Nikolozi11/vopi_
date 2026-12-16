<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\ManagesProfileForm;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;

class Register extends Component
{
    use ManagesProfileForm;

    public int $step = 1;

    // ძირითადი ველები
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public string $role = 'student';

    // AI Onboarding ველები
    public int $avg_study_hours_per_day = 2;
    public int $avg_minutes_per_subject = 45;
    public string $school_start_time = '08:30';
    public string $school_end_time = '14:30';
    public array $school_days = [1, 2, 3, 4, 5];

    public bool $has_tutor = false;
    public array $tutors = [];
    public array $activities = [];

    public function mount(): void
    {
        $this->initProfileScheduleDefaults();
        $this->tutors = [$this->blankTutor()];
        $this->activities = [$this->blankActivity()];
    }

    public function selectRole(string $selectedRole): void
    {
        if (in_array($selectedRole, ['student', 'teacher', 'parent'], true)) {
            $this->role = $selectedRole;
        }
    }

    protected function stepOneRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'in:student,teacher,parent'],
        ];
    }

    protected function messages(): array
    {
        return array_merge([
            'name.required' => 'გთხოვთ, შეიყვანოთ სახელი და გვარი.',
            'name.string' => 'სახელი და გვარი უნდა იყოს ტექსტური ფორმატის.',
            'name.max' => 'სახელი და გვარი არ უნდა აღემატებოდეს 255 სიმბოლოს.',

            'email.required' => 'გთხოვთ, შეიყვანოთ ელ-ფოსტა.',
            'email.email' => 'გთხოვთ, შეიყვანოთ სწორი ელ-ფოსტის მისამართი.',
            'email.max' => 'ელ-ფოსტა არ უნდა აღემატებოდეს 255 სიმბოლოს.',
            'email.unique' => 'ეს ელ-ფოსტა უკვე გამოყენებულია.',

            'password.required' => 'გთხოვთ, შეიყვანოთ პაროლი.',
            'password.min' => 'პაროლი უნდა შედგებოდეს მინიმუმ 8 სიმბოლოსგან.',
            'password.confirmed' => 'პაროლები ერთმანეთს არ ემთხვევა.',

            'role.required' => 'გთხოვთ, აირჩიოთ როლი.',
            'role.in' => 'არჩეული როლი არასწორია.',

            'avg_study_hours_per_day.required' => 'გთხოვთ, მიუთითოთ სწავლის საშუალო დრო.',
            'avg_study_hours_per_day.min' => 'სწავლის დრო უნდა იყოს მინიმუმ 1 საათი.',
            'avg_study_hours_per_day.max' => 'სწავლის დრო არ უნდა აღემატებოდეს 12 საათს.',

            'avg_minutes_per_subject.required' => 'გთხოვთ, მიუთითოთ დრო ერთ საგანზე.',
            'avg_minutes_per_subject.min' => 'დრო ერთ საგანზე უნდა იყოს მინიმუმ 15 წუთი.',
            'avg_minutes_per_subject.max' => 'დრო ერთ საგანზე არ უნდა აღემატებოდეს 180 წუთს.',
        ], $this->profileMessages());
    }

    public function nextStep()
    {
        if ($this->step === 1) {
            $this->validate($this->stepOneRules());

            if ($this->role === 'student') {
                $this->step = 2;
                return null;
            }

            return $this->register();
        }
    }

    public function previousStep(): void
    {
        $this->step = 1;
    }

    public function register()
    {
        $this->validate($this->stepOneRules());

        if ($this->role === 'student') {
            $this->validateProfile();
        }

        $user = DB::transaction(function () {
            $user = User::create([
                'name' => trim($this->name),
                'email' => trim($this->email),
                'password' => Hash::make($this->password),
                'role' => $this->role,
            ]);

            if ($this->role === 'student') {
                $tutorRows = $this->tutorRows();
                $activityRows = $this->activityRows();
                $dayTimes = $this->normalizedSchoolDayTimes();

                StudentProfile::create([
                    'user_id' => $user->id,
                    'avg_study_hours_per_day' => $this->avg_study_hours_per_day,
                    'avg_minutes_per_subject' => $this->avg_minutes_per_subject,
                    'has_tutor' => count($tutorRows) > 0,
                    'school_start_time' => $this->school_start_time,
                    'school_end_time' => $this->school_end_time,
                    'school_days' => array_map('intval', $this->school_days),
                    'school_day_times' => $dayTimes,
                ]);

                $user->tutors()->createMany($tutorRows);

                if (count($activityRows) > 0) {
                    $user->activities()->createMany($activityRows);
                }
            }

            return $user;
        });

        Auth::login($user, true);

        return redirect()->to('/dashboard');
    }

    public function render()
    {
        return view('livewire.auth.register')->layout('layouts.app');
    }
}