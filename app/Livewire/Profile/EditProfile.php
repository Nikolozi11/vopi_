<?php

namespace App\Livewire\Profile;

use App\Livewire\Concerns\ManagesProfileForm;
use App\Models\StudentProfile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class EditProfile extends Component
{
    use ManagesProfileForm;

    public int $avg_study_hours_per_day = 2;
    public int $avg_minutes_per_subject = 45;
    public string $school_start_time = '08:30';
    public string $school_end_time = '14:30';
    public array $school_days = [1, 2, 3, 4, 5];

    public bool $has_tutor = false;
    public array $tutors = [];
    public array $activities = [];

    public bool $saved = false;

    public function mount(): void
    {
        $user = Auth::user();
        $p = StudentProfile::where('user_id', $user->id)->first();

        if ($p) {
            $this->avg_study_hours_per_day = (int) ($p->avg_study_hours_per_day ?? 2);
            $this->avg_minutes_per_subject = (int) ($p->avg_minutes_per_subject ?? 45);
            $this->school_start_time = substr((string) ($p->school_start_time ?? '08:30'), 0, 5);
            $this->school_end_time = substr((string) ($p->school_end_time ?? '14:30'), 0, 5);
            $this->school_days = array_map('intval', is_array($p->school_days) ? $p->school_days : [1, 2, 3, 4, 5]);

            $rawDayTimes = $p->school_day_times;
            if (is_string($rawDayTimes)) {
                $rawDayTimes = json_decode($rawDayTimes, true) ?: [];
            }

            $this->custom_school_times = $this->extractCustomSchoolFlag($rawDayTimes);
            $this->school_day_times = is_array($rawDayTimes) ? $rawDayTimes : [];
        }

        $this->initProfileScheduleDefaults();

        $this->tutors = $user->tutors()->get()->map(fn ($t) => [
            'subject' => $t->subject,
            'schedule' => $t->schedule ?: [$this->blankSlot()],
        ])->all();

        $this->has_tutor = count($this->tutors) > 0 || (bool) ($p?->has_tutor ?? false);
        if (! $this->tutors) {
            $this->tutors = [$this->blankTutor()];
        }

        $this->activities = $user->activities()->get()->map(fn ($a) => [
            'name' => $a->name,
            'schedule' => $a->schedule ?: [$this->blankSlot()],
        ])->all();

        $this->has_activity = count($this->activities) > 0;
        if (! $this->activities) {
            $this->activities = [$this->blankActivity()];
        }
    }

    public function save(): void
    {
        $this->saved = false;
        $this->validateProfile();

        $user = Auth::user();

        DB::transaction(function () use ($user) {
            $tutorRows = $this->tutorRows();
            $activityRows = $this->activityRows();
            $dayTimes = $this->normalizedSchoolDayTimes();

            if (! $this->custom_school_times) {
                $numericDays = array_values(array_filter(
                    array_keys($dayTimes),
                    fn ($k) => is_int($k) || ctype_digit((string) $k)
                ));
                if (! empty($numericDays)) {
                    $firstDay = min(array_map('intval', $numericDays));
                    $this->school_start_time = $dayTimes[$firstDay]['start'];
                    $this->school_end_time = $dayTimes[$firstDay]['end'];
                }
            }

            StudentProfile::updateOrCreate(['user_id' => $user->id], [
                'avg_study_hours_per_day' => $this->avg_study_hours_per_day,
                'avg_minutes_per_subject' => $this->avg_minutes_per_subject,
                'has_tutor' => count($tutorRows) > 0,
                'school_start_time' => $this->school_start_time,
                'school_end_time' => $this->school_end_time,
                'school_days' => array_map('intval', $this->school_days),
                'school_day_times' => $dayTimes,
            ]);

            $user->tutors()->delete();
            $user->tutors()->createMany($tutorRows);

            $user->activities()->delete();
            if (count($activityRows) > 0) {
                $user->activities()->createMany($activityRows);
            }
        });

        $this->saved = true;
    }

    public function render()
    {
        return view('livewire.profile.edit-profile')->layout('layouts.app');
    }
}
