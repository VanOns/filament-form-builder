<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('forms', 'scope')) {
            return;
        }

        Schema::table('forms', function (Blueprint $table) {
            $table->string('scope')->nullable()->after('id')->index();
        });
    }

    public function down(): void
    {
        // Apart, as MySQL runs the column drop first, which takes the index with it.
        Schema::table('forms', function (Blueprint $table) {
            $table->dropIndex(['scope']);
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn('scope');
        });
    }
};
