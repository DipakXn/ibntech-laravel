<?php

namespace App\Filament\Concerns;

use App\Models\Page;
use App\Services\ContentTemplateScaffold;
use App\Support\ContentTemplates\ContentTemplateKind;
use App\Support\ListingHubs\ListingHub;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Validation\ValidationException;

trait GuardsPublishedContentTemplate
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $kind = $this->templateKind();
        $scaffold = app(ContentTemplateScaffold::class);
        $slug = (string) ($data['slug'] ?? '');
        $record = $this->getRecord();
        $originalSlug = (string) $record->getAttribute('slug');
        $template = (string) $record->getAttribute('template');
        $isListingHub = $kind === ContentTemplateKind::Page
            && $record instanceof Page
            && ListingHub::contains($originalSlug)
            && ($slug === '' || $slug === $originalSlug);

        if ($isListingHub) {
            $slug = $originalSlug;
            $data['slug'] = $originalSlug;
        }

        $scaffold->assertSlug($kind, $slug, $isListingHub);
        $data['template'] = $template;

        if (($data['status'] ?? '') === 'published' && ! $isListingHub) {
            try {
                $scaffold->assertAssetsExist($kind, $template);
            } catch (ValidationException $exception) {
                Notification::make()
                    ->danger()
                    ->title('Cannot publish')
                    ->body((string) collect($exception->errors())->flatten()->first())
                    ->send();

                throw (new Halt)->rollBackDatabaseTransaction();
            }
        }

        return $data;
    }

    protected function templateKind(): ContentTemplateKind
    {
        return static::getResource()::templateKind();
    }
}
