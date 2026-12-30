<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use VanOns\FilamentFormBuilder\Models\Form;

it('makes titles unique within a scope, also in an app that already had the column', function () {
    $migration = require __DIR__ . '/../../../database/migrations/2026_12_17_000000_add_scope_to_forms_table.php';

    $migration->down();

    expect(Schema::hasColumn('forms', 'scope'))->toBeFalse()
        ->and(Schema::hasIndex('forms', ['title'], 'unique'))->toBeTrue();

    Schema::table('forms', fn (Blueprint $table) => $table->string('scope')->nullable());

    $migration->up();

    expect(Schema::hasIndex('forms', ['title'], 'unique'))->toBeFalse()
        ->and(Schema::hasIndex('forms', ['scope', 'title'], 'unique'))->toBeTrue();
});

it('can be rolled back and run again when two sites share a title', function () {
    $migration = require __DIR__ . '/../../../database/migrations/2026_12_17_000000_add_scope_to_forms_table.php';

    Form::create(['title' => 'Contact', 'template' => 'custom']);
    Form::create(['title' => 'Contact', 'template' => 'custom', 'scope' => 'careers']);

    $migration->down();

    expect(Schema::hasColumn('forms', 'scope'))->toBeFalse()
        ->and(DB::table('forms')->where('title', 'Contact')->count())->toBe(2);

    $migration->up();

    expect(Schema::hasIndex('forms', ['scope', 'title'], 'unique'))->toBeTrue();
});
