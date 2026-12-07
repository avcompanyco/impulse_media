<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('theme_genre')->nullable();
            $table->string('stream_type')->default('virtual_fast');
            $table->text('vast_tag_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('order')->default(1);
            $table->timestamps();
        });

        Schema::create('channel_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')
                ->constrained('channels')
                ->cascadeOnDelete();
            $table->date('date');
            $table->string('start_time', 10);
            $table->string('end_time', 10);
            $table->string('program_type');
            $table->unsignedBigInteger('content_id')->nullable();
            $table->unsignedBigInteger('chapter_id')->nullable();
            $table->string('custom_title')->nullable();
            $table->integer('content_offset_seconds')->default(0);
            $table->integer('duration_seconds')->default(2400);
            $table->integer('ad_duration_seconds')->default(1200);
            $table->string('status')->default('published');
            $table->timestamps();

            $table->index(['channel_id', 'date', 'start_time'], 'channel_schedules_channel_date_start_idx');
        });

        Schema::create('channel_ad_pods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_schedule_id')
                ->constrained('channel_schedules')
                ->cascadeOnDelete();
            $table->unsignedTinyInteger('pod_index');
            $table->string('scheduled_time', 10);
            $table->integer('duration_seconds')->default(300);
            $table->text('vast_tag_url')->nullable();
            $table->unsignedBigInteger('fallback_campaign_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('channel_ad_pods');
        Schema::dropIfExists('channel_schedules');
        Schema::dropIfExists('channels');
    }
};
