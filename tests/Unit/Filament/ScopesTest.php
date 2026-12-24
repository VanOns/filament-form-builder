<?php

use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\PickFormPage;
use VanOns\FilamentFormBuilder\Filament\Exporters\FormSubmissionExporter;
use VanOns\FilamentFormBuilder\Filament\Forms\Components\FormSelect;
use VanOns\FilamentFormBuilder\Filament\Resources\FormResource\Pages\CreateForm;
use VanOns\FilamentFormBuilder\Filament\Resources\FormResource\Pages\ListForms;
use VanOns\FilamentFormBuilder\Filament\Resources\FormSubmissionResource;
use VanOns\FilamentFormBuilder\Filament\Resources\FormSubmissionResource\Pages\ListFormSubmissions;
use VanOns\FilamentFormBuilder\FilamentFormBuilderPlugin;
use VanOns\FilamentFormBuilder\Helpers\FormTypeHelper;
use VanOns\FilamentFormBuilder\Models\Form;
use VanOns\FilamentFormBuilder\Models\FormSubmission;

beforeEach(function () {
    $this->actingAs(User::forceCreate(['name' => 'Editor', 'email' => 'editor@example.test', 'password' => 'secret']));
    FilamentFormBuilderPlugin::resolveScopeUsing(fn (Request $request): ?string => $request->getHost() === 'careers.test' ? 'careers' : null);
    app()->instance('request', Request::create('https://careers.test/admin'));
});

afterEach(function () {
    FilamentFormBuilderPlugin::resolveScopeUsing(null);
});

it('only lists the forms of the scope of the panel', function () {
    $main = Form::create(['title' => 'Contact', 'template' => 'custom']);
    $careers = Form::create(['title' => 'Sollicitatie', 'template' => 'custom', 'scope' => 'careers']);

    Livewire::test(ListForms::class)
        ->assertCanSeeTableRecords([$careers])
        ->assertCanNotSeeTableRecords([$main]);
});

it('only lists, counts and exports the submissions of the forms of the scope', function () {
    $main = FormSubmission::create(['form_id' => Form::create(['title' => 'Contact', 'template' => 'custom'])->id, 'data' => []]);
    $deletedForm = Form::create(['title' => 'Oud', 'template' => 'custom', 'scope' => 'careers']);
    $careers = FormSubmission::create(['form_id' => $deletedForm->id, 'data' => []]);
    $deletedForm->delete();

    Livewire::test(ListFormSubmissions::class)
        ->assertCanSeeTableRecords([$careers])
        ->assertCanNotSeeTableRecords([$main]);

    expect(FormSubmissionResource::getNavigationBadge())->toBe('1')
        ->and(FormSubmissionResource::getEloquentQuery()->pluck('id')->all())->toBe([$careers->id]);
});

it('only offers the forms of the scope to filter submissions by', function () {
    Form::create(['title' => 'Contact', 'template' => 'custom']);
    $careers = Form::create(['title' => 'Sollicitatie', 'template' => 'custom', 'scope' => 'careers']);

    $filter = Livewire::test(ListFormSubmissions::class)->instance()->getTableFiltersForm()->getFlatFields()['form.values'];

    expect($filter->getOptions())->toBe([$careers->id => 'Sollicitatie']);
});

it('only offers the answers to the forms of the scope to export', function () {
    FormSubmission::create(['form_id' => Form::create(['title' => 'Contact', 'template' => 'custom'])->id, 'data' => ['bericht' => 'Hallo']]);
    FormSubmission::create(['form_id' => Form::create(['title' => 'Sollicitatie', 'template' => 'custom', 'scope' => 'careers'])->id, 'data' => ['motivatie' => 'Graag']]);

    $columns = array_map(fn (ExportColumn $column): string => $column->getName(), FormSubmissionExporter::getColumnsFor(null));

    expect($columns)->toContain('data.motivatie')->not->toContain('data.bericht');
});

it('only offers the forms of the scope to pick', function () {
    Form::create(['title' => 'Contact', 'template' => 'custom']);
    $careers = Form::create(['title' => 'Sollicitatie', 'template' => 'custom', 'scope' => 'careers']);

    $select = collect(Livewire::test(PickFormPage::class)->instance()->form->getFlatComponents())
        ->first(fn ($component): bool => $component instanceof FormSelect);

    expect($select->getOptions())->toBe([$careers->id => 'Sollicitatie'])
        ->and(Form::query()->forCurrentScope()->pluck('id')->all())->toBe([$careers->id]);
});

it('gives a form made in the panel its scope', function () {
    Livewire::test(CreateForm::class)
        ->fillForm(['title' => 'Sollicitatie', 'submit_notifications.default.content' => '<p>Bedankt!</p>'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Form::sole()->scope)->toBe('careers');
});

it('only offers the types of the panel, and the one a form already has', function () {
    Filament::getDefaultPanel()->getPlugin('filament-form-builder')->types(['custom']);

    expect(array_keys(FormTypeHelper::panelOptions()))->toBe(['custom'])
        ->and(array_keys(FormTypeHelper::panelOptions('contact')))->toBe(['custom', 'contact']);

    Filament::getDefaultPanel()->getPlugin('filament-form-builder')->types(null);

    expect(array_keys(FormTypeHelper::panelOptions()))->toBe(array_keys(FormTypeHelper::options()));
});

it('leaves the scope column alone when scopes are off', function () {
    FilamentFormBuilderPlugin::resolveScopeUsing(null);
    DB::enableQueryLog();

    $form = Form::create(['title' => 'Contact', 'template' => 'custom']);
    FormSubmission::create(['form_id' => $form->id, 'data' => []]);

    Livewire::test(ListForms::class)->assertCanSeeTableRecords([$form]);
    Livewire::test(ListFormSubmissions::class);

    Livewire::test(CreateForm::class)
        ->fillForm(['title' => 'Nieuwsbrief', 'submit_notifications.default.content' => '<p>Bedankt!</p>'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Form::query()->forScope('careers')->count())->toBe(2)
        ->and(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => preg_match('/[`"\'.]scope[`"\']/', $query) === 1))->toBeEmpty();
});

it('lets every site have a form with the same title', function () {
    Form::create(['title' => 'Contact', 'template' => 'custom']);

    $create = fn () => Livewire::test(CreateForm::class)
        ->fillForm(['title' => 'Contact', 'submit_notifications.default.content' => '<p>Bedankt!</p>'])
        ->call('create');

    $create()->assertHasNoFormErrors();
    $create()->assertHasFormErrors(['title' => 'unique']);

    expect(Form::query()->where('title', 'Contact')->orderBy('id')->pluck('scope')->all())->toBe([null, 'careers']);
});

it('copies a form within its scope, under a title that is free there', function () {
    Form::create(['title' => 'Contact', 'template' => 'custom']);
    $form = Form::create(['title' => 'Sollicitatie', 'template' => 'custom', 'scope' => 'careers']);

    Livewire::test(ListForms::class)
        ->callAction(TestAction::make('replicate')->table($form), ['title' => 'Sollicitatie'])
        ->assertHasFormErrors(['title' => 'unique']);

    Livewire::test(ListForms::class)
        ->callAction(TestAction::make('replicate')->table($form), ['title' => 'Contact'])
        ->assertHasNoFormErrors();

    expect(Form::query()->forCurrentScope()->orderBy('id')->pluck('title')->all())->toBe(['Sollicitatie', 'Contact']);
});
