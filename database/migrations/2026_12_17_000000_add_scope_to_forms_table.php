<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('forms', 'scope')) {
            Schema::table('forms', function (Blueprint $table) {
                $table->string('scope')->nullable()->after('id');
            });
        }

        // Every site has titles of its own, also in an app that already had the column.
        if (Schema::hasIndex('forms', ['title'], 'unique')) {
            Schema::table('forms', function (Blueprint $table) {
                $table->dropUnique(['title']);
            });
        }

        if (! Schema::hasIndex('forms', ['scope', 'title'], 'unique')) {
            Schema::table('forms', function (Blueprint $table) {
                $table->unique(['scope', 'title']);
            });
        }
    }

    public function down(): void
    {
        // Apart, as MySQL runs the column drop first, which takes the index with it.
        Schema::table('forms', function (Blueprint $table) {
            $table->dropUnique(['scope', 'title']);
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn('scope');
        });

        // Sites that share a title by now do not fit the old index.
        if (DB::table('forms')->select('title')->groupBy('title')->havingRaw('count(*) > 1')->doesntExist()) {
            Schema::table('forms', function (Blueprint $table) {
                $table->unique('title');
            });
        }
    }
};
