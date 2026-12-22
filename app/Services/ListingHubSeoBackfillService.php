<?php

namespace App\Services;

use App\Models\Page;
use App\Support\ListingHubs\ListingHub;
use Illuminate\Support\Facades\DB;

class ListingHubSeoBackfillService
{
    /**
     * @return array{
     *     hubs: list<array<string, mixed>>,
     *     created_pages: int,
     *     filled_fields: int
     * }
     */
    public function audit(): array
    {
        $hubs = [];
        $createdPages = 0;
        $filledFields = 0;

        foreach (ListingHub::definitions() as $definition) {
            $page = Page::withTrashed()->where('slug', $definition['slug'])->first();
            $seo = ListingHub::currentSeo($definition['slug']);
            $missingFields = [];

            if (! $page instanceof Page) {
                $createdPages++;
                $missingFields = array_keys($seo);
            } else {
                $meta = $page->seoMeta;

                foreach ($seo as $field => $value) {
                    if ($this->isEmpty($meta?->{$field})) {
                        $missingFields[] = $field;
                    }
                }
            }

            $filledFields += count($missingFields);

            $hubs[] = [
                'slug' => $definition['slug'],
                'page_id' => $page?->id,
                'exists' => $page instanceof Page,
                'trashed' => $page?->trashed() ?? false,
                'status' => $page?->status,
                'create_page' => ! $page instanceof Page,
                'missing_fields' => $missingFields,
                'seo' => $seo,
            ];
        }

        return [
            'hubs' => $hubs,
            'created_pages' => $createdPages,
            'filled_fields' => $filledFields,
        ];
    }

    /**
     * @param  array{hubs: list<array<string, mixed>>}  $report
     * @return array{created: int, updated: int}
     */
    public function apply(array $report): array
    {
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($report, &$created, &$updated): void {
            foreach ($report['hubs'] as $hub) {
                $slug = (string) $hub['slug'];
                $definition = ListingHub::definition($slug);

                if ($definition === null) {
                    continue;
                }

                $page = Page::withTrashed()->where('slug', $slug)->first();

                if (! $page instanceof Page) {
                    $page = Page::query()->create([
                        'title' => $definition['title'],
                        'slug' => $slug,
                        'template' => $slug,
                        'status' => 'published',
                        'published_at' => now(),
                    ]);
                    $created++;
                }

                $seo = ListingHub::currentSeo($slug);
                $meta = $page->seoMeta()->firstOrCreate([]);
                $changes = [];

                foreach ($seo as $field => $value) {
                    if ($this->isEmpty($meta->{$field})) {
                        $changes[$field] = $value;
                    }
                }

                if ($changes !== []) {
                    $meta->fill($changes)->save();
                    $updated++;
                }
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
        ];
    }

    private function isEmpty(mixed $value): bool
    {
        return ! is_string($value) || trim($value) === '';
    }
}
