<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('forms', 'retention_days')) {
            return;
        }

        Schema::table('forms', function (Blueprint $table) {
            $table->unsignedSmallInteger('retention_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn('retention_days');
        });
    }
};
