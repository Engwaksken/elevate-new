<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bookings of the rooms kept in the "meeting_rooms" administration register. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('room_bookings')) {
            return;
        }
        Schema::create('room_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('administration_entries')->cascadeOnDelete();
            $table->foreignId('staff_meeting_id')->nullable()->unique()->constrained('staff_meetings')->cascadeOnDelete(); // booked by the meeting form
            $table->string('title');
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('people')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_bookings');
    }
};
