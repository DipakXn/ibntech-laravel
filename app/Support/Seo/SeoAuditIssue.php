<?php

namespace App\Support\Seo;

use App\Models\SeoAuditRecord;
use Illuminate\Database\Eloquent\Builder;

enum SeoAuditIssue: string
{
    case MissingMetaDescription = 'missing_meta_description';
    case MissingOgImage = 'missing_og_image';
    case UnexpectedNoindex = 'unexpected_noindex';
    case SeoTitle = 'seo_title';
    case MissingSeoTitle = 'missing_seo_title';
    case InvalidSeoTitle = 'invalid_seo_title';
    case NoSeoMeta = 'no_seo_meta';

    public function label(): string
    {
        return match ($this) {
            self::MissingMetaDescription => 'Missing meta description',
            self::MissingOgImage => 'Missing Open Graph image',
            self::UnexpectedNoindex => 'Unexpected noindex',
            self::SeoTitle => 'Missing or invalid SEO title',
            self::MissingSeoTitle => 'Missing SEO title',
            self::InvalidSeoTitle => 'Invalid SEO title',
            self::NoSeoMeta => 'No SEO meta row',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $issue) {
            $options[$issue->value] = $issue->label();
        }

        return $options;
    }

    /**
     * Badge labels for one published record. Invalid means a stored title that is blank or whitespace-only.
     *
     * @return list<string>
     */
    public static function badges(SeoAuditRecord $record): array
    {
        $badges = [];

        if ($record->missing_meta_description) {
            $badges[] = self::MissingMetaDescription->label();
        }

        if ($record->missing_og_image) {
            $badges[] = self::MissingOgImage->label();
        }

        if ($record->unexpected_noindex) {
            $badges[] = self::UnexpectedNoindex->label();
        }

        if ($record->missing_seo_title) {
            $badges[] = 'Missing SEO title';
        }

        if ($record->invalid_seo_title) {
            $badges[] = 'Invalid SEO title';
        }

        return $badges;
    }

    public function constrain(Builder $query): void
    {
        $table = $query->getModel()->getTable();

        if ($this === self::SeoTitle) {
            $query->where(function (Builder $query) use ($table): void {
                $query->where($table.'.missing_seo_title', 1)
                    ->orWhere($table.'.invalid_seo_title', 1);
            });

            return;
        }

        $query->where($table.'.'.$this->value, 1);
    }
}
