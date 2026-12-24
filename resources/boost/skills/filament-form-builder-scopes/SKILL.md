---
name: filament-form-builder-scopes
description: 'Use when an app has several sites, each with its own Filament panel (a main site and a careers site, a site per country), and wants the forms of filament-form-builder kept apart per site or panel — e.g. "the careers panel must only show its own forms", "forms per site", "scope forms", "only these form types in this panel", or when `FilamentFormBuilderPlugin::resolveScopeUsing()`, `->types()`, the `forms.scope` column or `forScope()` come up. Also when replacing an app''s own global scope or `creating` hook that separates forms per panel. Not needed for an app with one site: scopes are off by default.'
---

# Filament Form Builder: forms per site

Scopes are **optional and off by default**. Only set them up when the user wants the forms of several sites or panels
kept apart. The `forms.scope` column ships with the normal migrations; while scopes are off, the package does not use
it.

## How it works

- Each form has a nullable `scope`. `null` is the main site; every other scope is a site of its own. Submissions
  belong to the scope of their form.
- The app decides the scope of a request with a resolver, set at runtime. Setting one turns scopes on
  (`FilamentFormBuilderPlugin::scopesEnabled()`).
- In a panel, the form and submission resources only list, open, count and export the forms of the current scope and
  their submissions (also those of deleted forms). `FormSelect` only offers those forms. A form created in the panel
  gets that scope. The export query is built in the panel, so it stays scoped on the queue.
- Visitors are not affected: a page shows a form by its id, and the submit route stores submissions by form id.
- A title is unique within its scope, so every site can have a form called "Contact".

## Setup

1. Make sure the `scope` column exists. It comes with the normal migrations; on an app that installed the package
   before v3.2, publish and run them:

   ```bash
   php artisan vendor:publish --tag=filament-form-builder-migrations
   php artisan migrate
   ```

   An app that added a `scope` column to `forms` itself keeps it: the package migration then only
   changes the index on the titles.

2. Set the resolver in a service provider's `boot()`. Return the scope name, or `null` for the main site. Reuse what
   the app already knows (an enum, the current panel, the host), and make it give the same scope as anything else in
   the app that is scoped per site, such as redirects:

   ```php
   use Filament\Facades\Filament;
   use VanOns\FilamentFormBuilder\FilamentFormBuilderPlugin;

   FilamentFormBuilderPlugin::resolveScopeUsing(
       fn (): ?string => Filament::getCurrentPanel()?->getId() === 'careers' ? 'careers' : null
   );
   ```

3. Register the plugin on the panel of each site, optionally with the form types that panel offers:

   ```php
   FilamentFormBuilderPlugin::make()
       ->types(['custom', 'application']); // by their name in the `types` config; null (default) for all
   ```

   A form that already has another type keeps it. `->types()` also works without scopes.

Existing forms keep `scope = null`, so after setup they belong to the main site.

## Replacing an app's own scoping

Apps that separated forms themselves usually have a global scope on `Form` and `FormSubmission`, a `Form::creating`
hook that fills `scope`, and a `Filament::serving` callback that limits `config('filament-form-builder.types')` per
panel. Replace them with the resolver and `->types()`, and remove the global scope class: it also filters queries
the package now scopes itself, and it does nothing on the queue. Form pickers of the app's own that relied on the
global scope need `->forCurrentScope()`. Keep the app's own `scope` migration, and keep the
values stored in `scope`: the resolver must return those same values.

## Working with scoped forms in code

```php
use VanOns\FilamentFormBuilder\Models\Form;
use VanOns\FilamentFormBuilder\Models\FormSubmission;

Form::create(['title' => 'Application', 'template' => 'application', 'scope' => 'careers']);

Form::query()->forScope('careers')->get();
FormSubmission::query()->forScope(null)->get(); // the main site
Form::query()->forCurrentScope()->get();          // the site of the current request, e.g. in a picker of your own
```

- `forCurrentScope()` reads the site from the request. On the queue and in commands there is none, so it gives the main
  site there: pass the scope to `forScope()` instead.

- `forScope()` does nothing while scopes are off, so it is safe in code that runs in apps without scopes.
- `FilamentFormBuilderPlugin::currentScope()` gives the scope of the current request.

## Don't

- Don't set up scopes for an app with one site.
- Don't add a global scope to `Form` or `FormSubmission` to separate sites: queued exports and jobs have no panel to
  read the site from; the package scopes its queries explicitly instead.
- Don't set a resolver before the `scope` column exists: the panel's queries then fail on the missing column.
- Don't limit form types by changing `config('filament-form-builder.types')` at runtime: forms on the site need every
  type. Use `->types()` on the plugin.
