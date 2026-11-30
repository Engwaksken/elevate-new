<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Every event gets a registration link and a check-in link (each with a QR code):
 * - events.registration_token (check-in already has checkin_token, but events created
 *   after that column was added never got one, so both are filled in here);
 * - guests without an account can register and check in, so registrations keep
 *   their contact details, and how they registered / checked in is recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            if (! Schema::hasColumn('events', 'registration_token')) {
                $table->uuid('registration_token')->nullable()->unique();
            }
        });

        Schema::table('event_registrations', function (Blueprint $table) {
            if (! Schema::hasColumn('event_registrations', 'guest_name')) {
                $table->string('guest_name')->nullable();
                $table->string('guest_email')->nullable()->index();
                $table->string('guest_phone', 40)->nullable();
                $table->string('guest_organisation')->nullable();
                $table->string('source', 20)->nullable();
            }
        });

        Schema::table('event_attendance_records', function (Blueprint $table) {
            if (! Schema::hasColumn('event_attendance_records', 'check_in_method')) {
                $table->string('check_in_method', 20)->nullable();
            }
        });

        DB::table('events')
            ->where(fn ($q) => $q->whereNull('checkin_token')->orWhereNull('registration_token'))
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('events')->where('id', $row->id)->update([
                        'checkin_token' => $row->checkin_token ?: (string) Str::uuid(),
                        'registration_token' => $row->registration_token ?: (string) Str::uuid(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('event_attendance_records', function (Blueprint $table) {
            if (Schema::hasColumn('event_attendance_records', 'check_in_method')) {
                $table->dropColumn('check_in_method');
            }
        });

        Schema::table('event_registrations', function (Blueprint $table) {
            if (Schema::hasColumn('event_registrations', 'guest_name')) {
                $table->dropIndex(['guest_email']);
                $table->dropColumn(['guest_name', 'guest_email', 'guest_phone', 'guest_organisation', 'source']);
            }
        });

        Schema::table('events', function (Blueprint $table) {
            if (Schema::hasColumn('events', 'registration_token')) {
                $table->dropUnique(['registration_token']);
                $table->dropColumn('registration_token');
            }
        });
    }
};
