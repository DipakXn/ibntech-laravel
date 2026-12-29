<?php

namespace App\Console\Commands;

use App\Models\MediaLibrary;
use App\Models\MediaLibraryReference;
use App\Support\MediaLibrary\MediaLibraryLegacyContentReferences;
use App\Support\MediaLibrary\MediaLibraryReferencesState;
use App\Support\MediaLibrary\MediaLibraryUsage;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class VerifyMediaLibraryReferencesCommand extends Command
{
    protected $signature = 'media-library:verify-references
                            {--strict : Exit with failure when mismatches exist}
                            {--apply : Set the verified flag when there are zero mismatches}
                            {--json : Output report as JSON}';

    protected $description = 'Compare indexed media library references with legacy copy and LIKE scans';

    public function handle(
        MediaLibraryLegacyContentReferences $legacy,
        MediaLibraryUsage $usage,
    ): int {
        $mismatches = [
            'copied_to' => [],
            'referenced_in' => [],
        ];

        Media::query()
            ->where('model_type', MediaLibrary::class)
            ->orderBy('id')
            ->each(function (Media $libraryMedia) use ($legacy, &$mismatches): void {
                $indexedCopied = $this->indexedReferencerKeys($libraryMedia, MediaLibraryReference::KIND_COPIED_TO);
                $legacyCopied = $this->legacyCopiedReferencerKeys($libraryMedia, $usage);

                $missingCopied = array_diff($legacyCopied, $indexedCopied);
                $extraCopied = array_diff($indexedCopied, $legacyCopied);

                if ($missingCopied !== [] || $extraCopied !== []) {
                    $mismatches['copied_to'][$libraryMedia->getKey()] = [
                        'missing_in_index' => array_values($missingCopied),
                        'extra_in_index' => array_values($extraCopied),
                    ];
                }

                $indexedReferenced = $this->indexedReferencerKeys($libraryMedia, MediaLibraryReference::KIND_REFERENCED_IN);
                $legacyReferenced = $this->legacyReferencedReferencerKeys($libraryMedia, $legacy);

                $missingReferenced = array_diff($legacyReferenced, $indexedReferenced);
                $extraReferenced = array_diff($indexedReferenced, $legacyReferenced);

                if ($missingReferenced !== [] || $extraReferenced !== []) {
                    $mismatches['referenced_in'][$libraryMedia->getKey()] = [
                        'missing_in_index' => array_values($missingReferenced),
                        'extra_in_index' => array_values($extraReferenced),
                    ];
                }
            });

        $copiedCount = count($mismatches['copied_to']);
        $referencedCount = count($mismatches['referenced_in']);
        $hasMismatches = $copiedCount > 0 || $referencedCount > 0;

        $report = [
            'copied_to_mismatch_files' => $copiedCount,
            'referenced_in_mismatch_files' => $referencedCount,
            'mismatches' => $mismatches,
        ];

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->info('Copied-to mismatches: '.$copiedCount);
            $this->info('Referenced-in mismatches: '.$referencedCount);

            if ($hasMismatches) {
                $this->warn('See --json for details.');
            } else {
                $this->info('Index matches legacy copy and LIKE scans for all library files.');
            }
        }

        if ((bool) $this->option('apply')) {
            if ($hasMismatches) {
                $this->error('Verified flag not set because mismatches were found.');

                return $this->option('strict') ? self::FAILURE : self::SUCCESS;
            }

            MediaLibraryReferencesState::markVerified();
            $this->info('media_library.references_verified flag set. LIKE fallback is disabled.');
        }

        if ($this->option('strict') && $hasMismatches) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function indexedReferencerKeys(Media $libraryMedia, string $kind): array
    {
        return MediaLibraryReference::query()
            ->where('media_id', $libraryMedia->getKey())
            ->where('kind', $kind)
            ->get(['referencer_type', 'referencer_id'])
            ->map(fn (MediaLibraryReference $row): string => $row->referencer_type.'#'.$row->referencer_id)
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function legacyCopiedReferencerKeys(Media $libraryMedia, MediaLibraryUsage $usage): array
    {
        return $usage
            ->copies($libraryMedia)
            ->map(function (Media $copy): ?string {
                $model = $copy->model;

                return $model instanceof Model
                    ? $model::class.'#'.$model->getKey()
                    : null;
            })
            ->filter()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function legacyReferencedReferencerKeys(Media $libraryMedia, MediaLibraryLegacyContentReferences $legacy): array
    {
        return collect($legacy->referencersForLibraryMedia($libraryMedia))
            ->map(fn (array $row): string => $row['referencer_type'].'#'.$row['referencer_id'])
            ->sort()
            ->values()
            ->all();
    }
}