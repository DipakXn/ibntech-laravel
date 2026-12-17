<?php

namespace App\Support\Seo;

use App\Models\SeoAuditRecord;

enum SeoAuditRemarkIssue: string
{
    case MissingMetaDescription = 'missing_meta_description';
    case MissingOgImage = 'missing_og_image';
    case UnexpectedNoindex = 'unexpected_noindex';
    case MissingSeoTitle = 'missing_seo_title';
    case InvalidSeoTitle = 'invalid_seo_title';

    public function label(): string
    {
        return match ($this) {
            self::MissingMetaDescription => 'Missing meta description',
            self::MissingOgImage => 'Missing Open Graph image',
            self::UnexpectedNoindex => 'Unexpected noindex',
            self::MissingSeoTitle => 'Missing SEO title',
            self::InvalidSeoTitle => 'Invalid SEO title',
        };
    }

    public function isActiveOn(SeoAuditRecord $record): bool
    {
        return match ($this) {
            self::MissingMetaDescription => (bool) $record->missing_meta_description,
            self::MissingOgImage => (bool) $record->missing_og_image,
            self::UnexpectedNoindex => (bool) $record->unexpected_noindex,
            self::MissingSeoTitle => (bool) $record->missing_seo_title,
            self::InvalidSeoTitle => (bool) $record->invalid_seo_title,
        };
    }

    /**
     * @return list<self>
     */
    public static function activeOn(SeoAuditRecord $record): array
    {
        $active = [];

        foreach (self::cases() as $issue) {
            if ($issue->isActiveOn($record)) {
                $active[] = $issue;
            }
        }

        return $active;
    }

}