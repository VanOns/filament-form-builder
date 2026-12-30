# Several sites

An app with several sites, each with its own panel, such as a main site and a careers site, can keep their forms
apart. This is off by default: without it every panel shows every form.

Tell the package which site a request is for, in a service provider's `boot()`. Return the name of the site, or `null`
for the main site:

```php
use Illuminate\Http\Request;
use VanOns\FilamentFormBuilder\FilamentFormBuilderPlugin;

FilamentFormBuilderPlugin::resolveScopeUsing(
    fn (Request $request): ?string => $request->getHost() === 'careers.example.com' ? 'careers' : null
);
```

Each panel then only lists, counts and exports the forms of its site and their submissions, and `FormSelect` only
offers those forms. A form made in a panel belongs to the site of that panel; the name is kept in the `scope` column of
`forms`, which comes with the normal migrations. Visitors are not affected, as a page shows a form by its id. A title
is unique within its site, so every site can have a form called "Contact".

A form created in code, such as in a seeder, gets no site by itself. Pass `scope` yourself, and query with
`Form::query()->forScope('careers')` or `FormSubmission::query()->forScope('careers')`. In the panel,
`Form::query()->forCurrentScope()` gives the forms of the panel's site, for a form picker of your own. On the queue or in
a command there is no request to read the site from, so pass it to `forScope()` there.

## Form types per panel

Each panel can offer its own form types, by their name in the `types` config. A form that already has another type
keeps it:

```php
FilamentFormBuilderPlugin::make()
    ->types(['custom', 'application']);
```

This works with or without scopes.
