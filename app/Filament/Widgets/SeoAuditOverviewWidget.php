<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\SeoAudit;
use App\Support\Seo\SeoAuditIssue;
use App\Support\Seo\SeoAuditQuery;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SeoAuditOverviewWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'SEO audit summary';

    protected ?string $description = 'Each issue card counts published records for that issue type. One record can appear in several counts. Missing meta, Open Graph, and title counts often match when there is no SEO meta row.';

    protected int|array|null $columns = [
        'md' => 2,
        'xl' => 3,
    ];

    public static function canView(): bool
    {
        return SeoAudit::canAccess();
    }

    protected function getStats(): array
    {
        $summary = SeoAuditQuery::summary();
        $published = $summary['published'];

        return [
            Stat::make('Published', $published)
                ->description($this->percentLabel($published, $published).' · all audited content')
                ->icon(Heroicon::OutlinedRectangleStack)
                ->color('gray')
                ->url(SeoAudit::pageUrl('all', [
                    'issue' => ['value' => null],
                ])),
            Stat::make('With issues', $summary['with_issues'])
                ->description($this->percentLabel($summary['with_issues'], $published).' · at least one issue')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color('warning')
                ->url(SeoAudit::pageUrl('issues', [
                    'issue' => ['value' => null],
                ])),
            Stat::make('Without issues', $summary['without_issues'])
                ->description($this->percentLabel($summary['without_issues'], $published).' · clean SEO checklist')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->url(SeoAudit::pageUrl('clean')),
            Stat::make('No SEO meta row', $summary['no_seo_meta'])
                ->description($this->percentLabel($summary['no_seo_meta'], $published).' · no joined seo_meta row')
                ->icon(Heroicon::OutlinedLinkSlash)
                ->color('gray')
                ->url(self::issueUrl(SeoAuditIssue::NoSeoMeta)),
            Stat::make('Missing meta descriptions', $summary['missing_meta_description'])
                ->description($this->percentLabel($summary['missing_meta_description'], $published))
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('warning')
                ->url(self::issueUrl(SeoAuditIssue::MissingMetaDescription)),
            Stat::make('Missing Open Graph images', $summary['missing_og_image'])
                ->description($this->percentLabel($summary['missing_og_image'], $published).' · no custom OG or featured image')
                ->icon(Heroicon::OutlinedPhoto)
                ->color('warning')
                ->url(self::issueUrl(SeoAuditIssue::MissingOgImage)),
            Stat::make('Unexpected noindex', $summary['unexpected_noindex'])
                ->description($this->percentLabel($summary['unexpected_noindex'], $published))
                ->icon(Heroicon::OutlinedEyeSlash)
                ->color('danger')
                ->url(self::issueUrl(SeoAuditIssue::UnexpectedNoindex)),
            Stat::make('Missing SEO titles', $summary['missing_seo_title'])
                ->description($this->percentLabel($summary['missing_seo_title'], $published))
                ->icon(Heroicon::OutlinedLanguage)
                ->color('warning')
                ->url(self::issueUrl(SeoAuditIssue::MissingSeoTitle)),
            Stat::make('Invalid SEO titles', $summary['invalid_seo_title'])
                ->description($this->percentLabel($summary['invalid_seo_title'], $published).' · blank or whitespace-only')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('warning')
                ->url(self::issueUrl(SeoAuditIssue::InvalidSeoTitle)),
        ];
    }

    private function percentLabel(int $count, int $published): string
    {
        if ($published === 0) {
            return '0 of 0';
        }

        $percent = round(($count / $published) * 100, 1);
        $percentLabel = fmod($percent, 1.0) === 0.0
            ? (string) (int) $percent
            : (string) $percent;

        return "{$count} of {$published} · {$percentLabel}%";
    }

    private static function issueUrl(SeoAuditIssue $issue): string
    {
        return SeoAudit::pageUrl('issues', [
            'issue' => ['value' => $issue->value],
        ]);
    }
}