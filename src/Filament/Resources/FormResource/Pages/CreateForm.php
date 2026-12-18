<?php

namespace VanOns\FilamentFormBuilder\Filament\Resources\FormResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use VanOns\FilamentFormBuilder\Filament\Resources\FormResource;
use VanOns\FilamentFormBuilder\FilamentFormBuilderPlugin;
use VanOns\FilamentFormBuilder\Models\Form;

class CreateForm extends CreateRecord
{
    protected static string $resource = FormResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! FilamentFormBuilderPlugin::scopesEnabled()) {
            return $data;
        }

        return [...$data, 'scope' => FilamentFormBuilderPlugin::currentScope()];
    }

    protected function getRedirectUrl(): string
    {
        /** @var Form $record */
        $record = $this->getRecord();

        return FormResource::recordUrl($record);
    }
}
