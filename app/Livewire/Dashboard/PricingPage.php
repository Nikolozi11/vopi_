<?php

namespace App\Livewire\Dashboard;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class PricingPage extends Component
{
    public array $plans = [
        [
            'key' => 'basic',
            'name' => 'Vopi Basic',
            'price' => '5.90',
            'featured' => false,
            'features' => [
                'დღიური და კვირის შესრულების სრული სტატისტიკა',
                'გაზრდილი AI ანალიზის განახლებების ლიმიტი',
                'საგნების მიხედვით ჩამორჩენის დეტალური ხედვა',
            ],
        ],
        [
            'key' => 'plus',
            'name' => 'Vopi Plus',
            'price' => '11.90',
            'featured' => true,
            'features' => [
                'ყველაფერი, რაც Vopi Basic პაკეტშია',
                'უფრო ხშირი AI ანალიზი დღის, კვირის და თვის ჭრილში',
                'პერსონალური სასწავლო ბლოკების დაგეგმვის რჩევები',
            ],
        ],
        [
            'key' => 'pro',
            'name' => 'Vopi Pro',
            'price' => '17.90',
            'featured' => false,
            'features' => [
                'ყველაფერი, რაც Vopi Plus პაკეტშია',
                'მაქსიმალური ლიმიტი AI ანალიზის განახლებებზე',
                'ახალი ფუნქციების ადრეული წვდომა',
            ],
        ],
    ];

    public ?string $selectedPlanKey = null;
    public ?string $selectedPlanName = null;
    public ?string $selectedPlanPrice = null;

    public function selectPlan(string $planKey): void
    {
        $plan = collect($this->plans)->firstWhere('key',$planKey);

        if (! $plan) {
            return;
        }

        $this->selectedPlanKey =$plan['key'];
        $this->selectedPlanName =$plan['name'];
        $this->selectedPlanPrice =$plan['price'];

        $this->logPlanClick($plan['key'], $plan['name'],$plan['price']);
    }

    public function closeDemoModal(): void
    {
        $this->selectedPlanKey = null;
        $this->selectedPlanName = null;
        $this->selectedPlanPrice = null;
    }

    private function logPlanClick(string $planKey, string $planName, string$price): void
    {
        try {
            if (! Schema::hasTable('usage_events')) {
                return;
            }

            $eventName = match ($planKey) {
                'basic' => 'plan_click_basic',
                'plus'  => 'plan_click_plus',
                'pro'   => 'plan_click_pro',
                default => 'plan_click_' . preg_replace('/[^a-z0-9_]/i', '', $planKey),
            };

            $payload = [
                'event'     => $eventName,
                'plan'      => $planKey,
                'plan_name' => $planName,
                'price'     => $price,
                'source'    => 'pricing_page',
            ];

            $row = [];
            if (Schema::hasColumn('usage_events', 'user_id')) {
                $row['user_id'] = auth()->id();
            }
            if (Schema::hasColumn('usage_events', 'event_name')) {
                $row['event_name'] =$eventName;
            } elseif (Schema::hasColumn('usage_events', 'event')) {
                $row['event'] =$eventName;
            } elseif (Schema::hasColumn('usage_events', 'type')) {
                $row['type'] =$eventName;
            }
            if (Schema::hasColumn('usage_events', 'meta')) {
                $row['meta'] = json_encode($payload, JSON_UNESCAPED_UNICODE);
            } elseif (Schema::hasColumn('usage_events', 'payload')) {
                $row['payload'] = json_encode($payload, JSON_UNESCAPED_UNICODE);
            } elseif (Schema::hasColumn('usage_events', 'data')) {
                $row['data'] = json_encode($payload, JSON_UNESCAPED_UNICODE);
            }
            if (Schema::hasColumn('usage_events', 'created_at')) {
                $row['created_at'] = now();
            }
            if (Schema::hasColumn('usage_events', 'updated_at')) {
                $row['updated_at'] = now();
            }

            if (! empty($row)) {
                DB::table('usage_events')->insert($row);
            }
        } catch (\Throwable $e) {
            // ignore logging error
        }
    }

    public function render()
    {
        return view('livewire.dashboard.pricing-page')->layout('layouts.app');
    }
}
