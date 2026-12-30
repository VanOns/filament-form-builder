<?php

namespace VanOns\FilamentFormBuilder\Filament\Resources;

use BackedEnum;
use Filament\Actions;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Unique;
use Livewire\Component as LivewireComponent;
use VanOns\FilamentFormBuilder\Classes\EmailNotification;
use VanOns\FilamentFormBuilder\Classes\FieldConditions;
use VanOns\FilamentFormBuilder\Classes\Integration;
use VanOns\FilamentFormBuilder\Classes\MappedField;
use VanOns\FilamentFormBuilder\Classes\MergeTags;
use VanOns\FilamentFormBuilder\Classes\Retention;
use VanOns\FilamentFormBuilder\Classes\StepSettings;
use VanOns\FilamentFormBuilder\Enums\RetentionOption;
use VanOns\FilamentFormBuilder\Filament\FormBuilder\FormCanvas;
use VanOns\FilamentFormBuilder\Filament\FormBuilder\IntegrationList;
use VanOns\FilamentFormBuilder\Filament\FormBuilder\MergeTagEditor;
use VanOns\FilamentFormBuilder\Filament\FormBuilder\NotificationList;
use VanOns\FilamentFormBuilder\Filament\FormBuilder\SubmitNotifications;
use VanOns\FilamentFormBuilder\Filament\Resources\FormResource\Pages;
use VanOns\FilamentFormBuilder\Filament\Resources\FormResource\RelationManagers\FormSubmissionsRelationManager;
use VanOns\FilamentFormBuilder\FilamentFormBuilderPlugin;
use VanOns\FilamentFormBuilder\Forms\FormType;
use VanOns\FilamentFormBuilder\Helpers\FormTypeHelper;
use VanOns\FilamentFormBuilder\Models\Form as FormModel;

class FormResource extends Resource
{
    protected static ?string $model = FormModel::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function getModelLabel(): string
    {
        return trans_choice('filament-form-builder::general.models.form.label', 1);
    }

    public static function getPluralModelLabel(): string
    {
        return trans_choice('filament-form-builder::general.models.form.label', 2);
    }

    public static function getNavigationLabel(): string
    {
        return trans_choice('filament-form-builder::general.models.form.label', 2);
    }

    public static function getNavigationGroup(): ?string
    {
        return FilamentFormBuilderPlugin::get()->getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make()
                    ->columnSpanFull()
                    ->contained(false)
                    ->persistTabInQueryString()
                    ->tabs([
                        Tabs\Tab::make(__('filament-form-builder::general.general'))
                            ->id('general')
                            ->key('general', isInheritable: false)
                            ->icon('heroicon-o-pencil-square')
                            ->schema([
                                static::getGeneralSection(),
                                static::getCustomSection(),
                                static::getSettingsSection(),
                            ]),
                        // What happens once someone sends the form: the visitor's outcome and the mails.
                        Tabs\Tab::make(__('filament-form-builder::general.notifications_tab'))
                            ->id('notifications')
                            ->key('notifications-tab', isInheritable: false)
                            ->icon('heroicon-o-bell-alert')
                            ->visible(fn (Get $get): bool => static::hasSubmitNotifications($get) || static::hasNotificationsEnabled($get))
                            ->schema([
                                static::getSubmitNotificationSection()
                                    ->visible(static::hasSubmitNotifications(...)),
                                static::getEmailNotificationSection(),
                            ]),
                        Tabs\Tab::make(__('filament-form-builder::general.integrations.label'))
                            ->id('integrations')
                            ->key('integrations-tab', isInheritable: false)
                            ->icon('heroicon-o-server-stack')
                            ->visible(self::hasIntegrationsEnabled(...))
                            ->schema([
                                static::getIntegrationsSection(),
                            ]),
                        Tabs\Tab::make(__('filament-form-builder::general.submissions'))
                            ->id('submissions')
                            ->key('submissions', isInheritable: false)
                            ->icon('heroicon-o-clipboard-document-check')
                            ->badge(fn (?FormModel $record): ?int => $record?->submissions()->whereNull('read_at')->count() ?: null)
                            ->badgeTooltip(__('filament-form-builder::general.submission.unread_badge'))
                            ->visible(fn (?FormModel $record): bool => $record !== null)
                            ->schema(fn (?FormModel $record): array => $record === null ? [] : [
                                Livewire::make(FormSubmissionsRelationManager::class, [
                                    'ownerRecord' => $record,
                                    'pageClass' => Pages\EditForm::class,
                                ])->columnSpanFull(),
                            ]),
                    ]),
            ]);
    }

    public static function getSettingsSection(): Section
    {
        return Section::make(__('filament-form-builder::general.settings'))
            ->description(__('filament-form-builder::general.settings_explanation'))
            ->icon('heroicon-o-cog-6-tooth')
            ->columns()
            ->schema([
                Select::make('retention')
                    ->label(__('filament-form-builder::general.retention.label'))
                    ->placeholder(__('filament-form-builder::general.retention.default', ['retention' => static::describeRetention(Retention::fromConfig())]))
                    ->formatStateUsing(fn (?FormModel $record): ?string => static::isOtherRetention($record) ? RetentionOption::Other->value : $record?->retention)
                    ->options(fn (?FormModel $record): array => static::getRetentionOptions($record))
                    ->live()
                    ->dehydrateStateUsing(fn (?string $state, Get $get): ?string => $state === RetentionOption::Other->value
                        ? Retention::days((int) $get('retention_other_days'))->getKey()
                        : $state)
                    ->helperText(__('filament-form-builder::general.retention.helper')),
                TextInput::make('retention_other_days')
                    ->label(__('filament-form-builder::general.retention.other_days'))
                    ->integer()
                    ->minValue(1)
                    ->maxValue(65535)
                    ->required()
                    ->formatStateUsing(fn (?FormModel $record): ?int => $record?->retention_days ?: null)
                    ->visible(fn (Get $get): bool => $get('retention') === RetentionOption::Other->value)
                    ->dehydrated(false),
                Group::make(function (Get $get, ?FormModel $record): array {
                    $type = static::getFormType($get, $record);

                    return [...$type?->settings() ?? [], ...FilamentFormBuilderPlugin::get()->getFormSettings($type)];
                })
                    ->statePath('settings')
                    ->columns()
                    ->columnSpanFull(),
            ]);
    }

    public static function getGeneralSection(): Section
    {
        $types = FormTypeHelper::panelOptions();
        $fixedTypes = array_diff_key($types, [FormTypeHelper::CUSTOM => true]);
        $hasCustom = isset($types[FormTypeHelper::CUSTOM]);
        // Most forms are built on the canvas, so a type from code sits behind a switch.
        $isFixed = fn (Get $get): bool => !$hasCustom || (bool) $get('fixed_type');

        return Section::make(__('filament-form-builder::general.form_details'))
            ->icon('heroicon-o-document-text')
            ->afterHeader($hasCustom && $fixedTypes !== [] ? [
                Toggle::make('fixed_type')
                    ->label(__('filament-form-builder::general.fixed_type'))
                    ->formatStateUsing(fn (?FormModel $record): bool => filled($record?->template) && $record->template !== FormTypeHelper::CUSTOM)
                    ->dehydrated(false)
                    ->live()
                    ->afterStateUpdated(fn (bool $state, Set $set) => $set('template', $state ? array_key_first($fixedTypes) : FormTypeHelper::CUSTOM)),
            ] : [])
            ->schema([
                TextInput::make('title')
                    ->label(__('filament-form-builder::general.title'))
                    ->required()
                    ->unique(ignoreRecord: true, modifyRuleUsing: static::uniqueInScope(...))
                    ->columnSpan(fn (Get $get): int | string => $isFixed($get) ? 2 : 'full'),
                Select::make('template')
                    ->required()
                    ->label(__('filament-form-builder::general.type'))
                    ->searchable()
                    ->selectablePlaceholder(false)
                    ->options(fn (Get $get, ?FormModel $record): array => ($hasCustom && $isFixed($get) ? $fixedTypes : $types)
                        + array_intersect_key(FormTypeHelper::options(), [(string) $record?->template => true]))
                    ->default($hasCustom ? FormTypeHelper::CUSTOM : null)
                    ->live()
                    ->visible($isFixed)
                    ->dehydratedWhenHidden()
                    ->columnSpan(1),
            ])->columns(3);
    }

    /**
     * Two sites can both have a form called "Contact".
     */
    protected static function uniqueInScope(Unique $rule): Unique
    {
        return FilamentFormBuilderPlugin::scopesEnabled()
            ? $rule->where('scope', FilamentFormBuilderPlugin::currentScope())
            : $rule;
    }

    public static function getCustomSection(): Section
    {
        return Section::make(fn (Get $get): string => static::hasCustomFields($get)
            ? __('filament-form-builder::general.custom_form')
            : __('filament-form-builder::general.form_fields'))
            ->description(fn (Get $get): string => static::hasCustomFields($get)
                ? __('filament-form-builder::general.custom_form_explanation')
                : __('filament-form-builder::general.form_fields_explanation'))
            ->icon('heroicon-o-cube')
            ->visible(fn (Get $get): bool => filled(static::getFormType($get)?->fields()))
            ->schema([
                FormCanvas::make('custom.fields')
                    ->hiddenLabel()
                    ->formType(static::getFormType(...))
                    ->stepSettings('custom.steps')
                    ->fieldChanges('custom.overrides')
                    ->afterKeyRenamed(static::renameKeyWhereUsed(...))
                    ->keyUsagesUsing(static::findKeyUsages(...)),
                // What the canvas's start block sets; the canvas draws it.
                Field::make('custom.steps')
                    ->hidden()
                    ->dehydratedWhenHidden()
                    ->formatStateUsing(fn (mixed $state): array => StepSettings::normalize(is_array($state) ? $state : [])),
                // What editors changed of the fields from code; the canvas shows it.
                Field::make('custom.overrides')
                    ->hidden()
                    ->dehydratedWhenHidden()
                    ->formatStateUsing(fn (mixed $state): array => is_array($state) ? $state : []),
            ])->columnSpanFull();
    }

    /**
     * The notifications, outcomes and integrations that still name one of a field's keys.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function findKeyUsages(array $keys, Get $get, LivewireComponent $livewire): array
    {
        $labels = MergeTagEditor::form($livewire)->getMergeTags();
        $names = fn (mixed $content): bool => array_intersect(MergeTags::ids($content), $keys) !== [];
        $conditions = fn (array $item): bool => array_intersect(array_column($item['conditions'] ?? [], 'key'), $keys) !== [];
        $recipients = array_map(fn (string $key): string => EmailNotification::FIELD_PREFIX . $key, $keys);
        $usages = [];

        foreach ($get('notifications') ?? [] as $notification) {
            $isNamed = $conditions($notification)
                || array_intersect([...Arr::flatten(Arr::only($notification, EmailNotification::RECIPIENT_LISTS)), $notification['reply_to'] ?? null], $recipients) !== []
                || $names(Arr::only($notification, EmailNotification::TEXTS));

            if ($isNamed) {
                $usages[] = __('filament-form-builder::general.canvas.usage_notification', ['subject' => MergeTags::render($notification['subject'] ?? null, $labels, asText: true)]);
            }
        }

        $outcomeNames = fn (array $outcome): bool => $names([$outcome['content'] ?? null, $outcome['query'] ?? null]);

        if ($outcomeNames($get('submit_notifications.default') ?? [])) {
            $usages[] = __('filament-form-builder::general.canvas.usage_after_submit');
        }

        foreach ($get('submit_notifications.rules') ?? [] as $rule) {
            if ($conditions($rule) || $outcomeNames($rule)) {
                $usages[] = __('filament-form-builder::general.canvas.usage_outcome');

                break;
            }
        }

        foreach ($get('integrations') ?? [] as $integration) {
            $class = Integration::resolve($integration['class'] ?? null);
            $mapping = is_array($integration['mapping'] ?? null) ? $integration['mapping'] : [];

            if ($class !== null && ($conditions($integration) || array_intersect($mapping, $keys) !== [] || $names(array_values($mapping)))) {
                $usages[] = __('filament-form-builder::general.canvas.usage_integration', ['label' => $class::label()]);
            }
        }

        return $usages;
    }

    public static function renameKeyWhereUsed(string $from, string $to, Get $get, Set $set): void
    {
        $outcome = fn (array $outcome): array => [
            ...$outcome,
            'content' => MergeTags::rename($outcome['content'] ?? null, $from, $to),
            'query' => MergeTags::rename($outcome['query'] ?? null, $from, $to),
            'conditions' => FieldConditions::renameKey($outcome['conditions'] ?? [], $from, $to),
        ];

        $set('submit_notifications.default', $outcome($get('submit_notifications.default') ?? []));
        $set('submit_notifications.rules', array_map($outcome, $get('submit_notifications.rules') ?? []));

        $field = fn (?string $recipient): ?string => $recipient === EmailNotification::FIELD_PREFIX . $from ? EmailNotification::FIELD_PREFIX . $to : $recipient;
        $notifications = [];

        foreach ($get('notifications') ?? [] as $id => $notification) {
            foreach (EmailNotification::TEXTS as $text) {
                $notification[$text] = MergeTags::rename($notification[$text] ?? null, $from, $to);
            }

            foreach (EmailNotification::RECIPIENT_LISTS as $list) {
                $notification[$list] = array_map($field, $notification[$list] ?? []);
            }

            $notification['reply_to'] = $field($notification['reply_to'] ?? null);
            $notification['conditions'] = FieldConditions::renameKey($notification['conditions'] ?? [], $from, $to);

            $notifications[$id] = $notification;
        }

        $set('notifications', $notifications);

        $integrations = [];

        foreach ($get('integrations') ?? [] as $id => $integration) {
            $class = Integration::resolve($integration['class'] ?? null);
            $texts = array_map(fn (MappedField $field): string => $field->key, array_filter($class === null ? [] : $class::fields(), fn (MappedField $field): bool => $field->isText()));

            foreach (is_array($integration['mapping'] ?? null) ? $integration['mapping'] : [] as $field => $source) {
                $integration['mapping'][$field] = in_array($field, $texts, true) ? MergeTags::rename($source, $from, $to) : ($source === $from ? $to : $source);
            }

            $integration['conditions'] = FieldConditions::renameKey($integration['conditions'] ?? [], $from, $to);
            $integrations[$id] = $integration;
        }

        $set('integrations', $integrations);
    }

    public static function getSubmitNotificationSection(): Section
    {
        return Section::make(__('filament-form-builder::general.submit_notification'))
            ->description(__('filament-form-builder::general.submit_notification_explanation'))
            ->icon('heroicon-o-paper-airplane')
            ->schema([
                SubmitNotifications::make(),
            ]);
    }

    public static function getEmailNotificationSection(): Section
    {
        return Section::make(__('filament-form-builder::general.email_notifications'))
            ->description(__('filament-form-builder::general.email_notification_explanation'))
            ->visible(self::hasNotificationsEnabled(...))
            ->icon('heroicon-o-bell-alert')
            ->schema([
                NotificationList::make('notifications')
                    ->hiddenLabel(),
            ]);
    }

    public static function getIntegrationsSection(): Section
    {
        return Section::make(__('filament-form-builder::general.integrations.label'))
            ->description(__('filament-form-builder::general.integrations.description'))
            ->icon('heroicon-o-server-stack')
            ->schema([
                IntegrationList::make('integrations')
                    ->hiddenLabel(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount(['submissions', 'submissions as unread_submissions_count' => fn (Builder $query) => $query->whereNull('read_at')])
                ->withMax('submissions', 'created_at'))
            ->columns([
                TextColumn::make('title')
                    ->label(__('filament-form-builder::general.title'))
                    ->sortable()
                    ->searchable(),
                TextColumn::make('template')
                    ->formatStateUsing(fn (?string $state): ?string => FormTypeHelper::options()[$state] ?? $state)
                    ->label(__('filament-form-builder::general.type'))
                    // Most forms are built on the canvas; the type only tells something where there are others.
                    ->visible(count(FormTypeHelper::panelOptions()) > 1)
                    ->toggleable(),
                ViewColumn::make('submissions_count')
                    ->label(__('filament-form-builder::general.submissions'))
                    ->view('filament-form-builder::filament.tables.form-submissions')
                    ->sortable(),
                TextColumn::make('submissions_max_created_at')
                    ->label(__('filament-form-builder::general.last_submission'))
                    ->since()
                    ->dateTimeTooltip()
                    ->placeholder(__('filament-form-builder::general.forms.never'))
                    ->sortable()
                    ->toggleable(),
                ViewColumn::make('follow_up')
                    ->label(__('filament-form-builder::general.forms.follow_up'))
                    ->view('filament-form-builder::filament.tables.form-follow-up')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label(__('filament-form-builder::general.created_at'))
                    ->sortable()
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('filament-form-builder::general.updated_at'))
                    ->sortable()
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordUrl(static::recordUrl(...))
            ->filters([
                SelectFilter::make('template')
                    ->label(__('filament-form-builder::general.type'))
                    ->options(FormTypeHelper::panelOptions())
                    ->multiple()
                    ->searchable(),
                TrashedFilter::make(),
            ])
            ->recordActions([
                // Only where there is nothing to edit: next to an edit button it
                // reads as "looking is all you may do".
                Actions\ViewAction::make()
                    ->visible(fn (FormModel $record): bool => ! static::canEdit($record)),
                Actions\EditAction::make(),
                Actions\ForceDeleteAction::make()
                    ->modalDescription(__('filament-form-builder::fields.form_force_deletion_warning')),
                Actions\RestoreAction::make(),
                Actions\ActionGroup::make([
                    Actions\ReplicateAction::make()
                        ->authorize(fn (?FormModel $record): bool => static::canCreate() && (!$record || static::canReplicate($record)))
                        ->modalWidth(Width::ExtraLarge)
                        ->form([
                            TextInput::make('title')
                                ->label(__('filament-form-builder::general.title'))
                                ->unique(modifyRuleUsing: static::uniqueInScope(...))
                                ->required(),
                        ])
                        ->beforeReplicaSaved(function (FormModel $replica) {
                            foreach (['submissions_count', 'unread_submissions_count', 'submissions_max_created_at'] as $aggregate) {
                                $replica->offsetUnset($aggregate);
                            }
                        }),
                    Actions\DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                    Actions\ForceDeleteBulkAction::make(),
                    Actions\RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function viewUrl(FormModel $record): string
    {
        return static::getUrl('view', ['record' => $record]);
    }

    /**
     * Where a link to a form should land: the edit page for anyone who may
     * change it. The read-only page otherwise looks like a refusal.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function recordUrl(FormModel $record, array $parameters = []): string
    {
        return static::getUrl(static::canEdit($record) ? 'edit' : 'view', ['record' => $record, ...$parameters]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListForms::route('/'),
            'create' => Pages\CreateForm::route('/create'),
            'view' => Pages\ViewForm::route('/{record}'),
            'edit' => Pages\EditForm::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->scopes('forCurrentScope')
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    /**
     * The type picked in the form, which can differ from the stored one while
     * the editor is still choosing.
     */
    public static function getFormType(Get $get, ?FormModel $record = null): ?FormType
    {
        return FormTypeHelper::make($get('template'), $record);
    }

    /**
     * The kinds of outcome after a submission the selected form type allows.
     *
     * @return array<string, string>
     */
    public static function getSubmitNotificationTypes(Get $get): array
    {
        return SubmitNotifications::getTypes(static::getFormType($get));
    }

    public static function hasNotificationsEnabled(Get $get): bool
    {
        return static::getFormType($get)?->hasNotifications() ?? false;
    }

    public static function hasIntegrationsEnabled(Get $get): bool
    {
        return static::getFormType($get)?->hasIntegrations() ?? false;
    }

    /**
     * @param  Retention|int|string|null  $retention  a number of months is deprecated
     */
    public static function describeRetention(Retention|int|string|null $retention): string
    {
        if (! $retention instanceof Retention) {
            $retention = Retention::from(null, $retention);
        }

        return $retention?->getLabel() ?? __('filament-form-builder::general.retention.forever');
    }

    /**
     * @return list<Retention>
     */
    public static function getRetentionPresets(): array
    {
        return [Retention::days(28), ...array_map(Retention::months(...), [1, 3, 6, 12, 24])];
    }

    /**
     * The retentions an editor can pick: the presets, the form's own in months when it is
     * not among them, and any other number of days.
     *
     * @return array<string, string>
     */
    public static function getRetentionOptions(?FormModel $record = null): array
    {
        $retentions = collect(static::getRetentionPresets());

        if (str_starts_with((string) $record?->retention, 'months:') && ! static::isPresetRetention($record->retention)) {
            $retentions->push(Retention::fromKey($record->retention));
        }

        return $retentions
            ->mapWithKeys(fn (Retention $retention): array => [$retention->getKey() => $retention->getLabel()])
            ->put(RetentionOption::Other->value, RetentionOption::Other->getLabel())
            ->put(RetentionOption::Forever->value, RetentionOption::Forever->getLabel())
            ->all();
    }

    public static function isOtherRetention(?FormModel $record): bool
    {
        return str_starts_with((string) $record?->retention, 'days:') && ! static::isPresetRetention($record->retention);
    }

    protected static function isPresetRetention(string $key): bool
    {
        return collect(static::getRetentionPresets())->contains(fn (Retention $retention): bool => $retention->getKey() === $key);
    }

    public static function hasSubmitNotifications(Get $get): bool
    {
        return filled($get('template')) && filled(static::getSubmitNotificationTypes($get));
    }

    public static function hasCustomFields(Get $get): bool
    {
        return static::getFormType($get)?->hasCustomFields() ?? false;
    }
}
