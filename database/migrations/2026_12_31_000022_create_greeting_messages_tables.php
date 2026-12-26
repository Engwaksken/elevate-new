<?php

use App\Models\GreetingMessage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Birthday, public holiday and special-day messages, and who has already received each. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('greeting_messages')) {
            Schema::create('greeting_messages', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 20)->index();      // birthday, holiday, special
                $table->string('audience', 20);           // staff, members, applicants, partners, everyone
                $table->string('holiday', 120)->nullable(); // only for this public holiday; blank = any
                $table->date('send_on')->nullable()->index(); // special messages only
                $table->string('title', 150);
                $table->text('body');
                $table->boolean('send_email')->default(false);
                $table->boolean('is_active')->default(true);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });

            $now = now();
            DB::table('greeting_messages')->insert(array_map(
                fn (array $message) => $message + ['is_active' => true, 'created_at' => $now, 'updated_at' => $now],
                GreetingMessage::defaults()
            ));
        }

        if (! Schema::hasTable('greeting_sends')) {
            Schema::create('greeting_sends', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('greeting_message_id')->nullable()->index(); // kept after the message is deleted
                $table->string('occasion', 150); // birthday, holiday, message:{id}
                $table->string('label', 150);
                $table->date('sent_for')->index();
                $table->timestamp('created_at')->nullable();
                $table->unique(['user_id', 'occasion', 'sent_for']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('greeting_sends');
        Schema::dropIfExists('greeting_messages');
    }
};
