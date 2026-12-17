<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            // 'tutor' ან 'activity' (ან სხვა ტიპი, რასაც იყენებ)
            $table->string('type', 32)->default('activity')->index();
            // Carbon dayOfWeek: 0 = კვირა, 1 = ორშაბათი ... 6 = შაბათი
            $table->unsignedTinyInteger('day_of_week')->index();
            // ფორმატი: 'HH:MM' ან 'HH:MM:SS'
            $table->string('start_time', 8);
            $table->string('end_time', 8);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['user_id', 'is_active', 'day_of_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_schedules');
    }
};
