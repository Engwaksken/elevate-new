<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Each programme or project can have its own certificate design; an event can say which it belongs to. */
    public function up(): void
    {
        foreach (['certificate_templates', 'events'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (! Schema::hasColumn($name, 'programme_id')) {
                    $table->foreignId('programme_id')->nullable()->constrained()->nullOnDelete();
                }
                if (! Schema::hasColumn($name, 'project_id')) {
                    $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['certificate_templates', 'events'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('project_id');
                $table->dropConstrainedForeignId('programme_id');
            });
        }
    }
};
