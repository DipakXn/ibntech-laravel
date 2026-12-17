<?php

namespace App\Support\Seo;

use App\Models\SeoMeta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Read-only SQL for the SEO audit. This class never inserts, updates, or deletes.
 */
final class SeoAuditQuery
{
    /**
     * @var array<string, int>|null
     */
    private static ?array $summaryCache = null;

    public static function clearCachedSummary(): void
    {
        self::$summaryCache = null;
    }

    public static function union(): Builder
    {
        $seoMorphClass = (new SeoMeta)->getMorphClass();
        $mediaTable = (new Media)->getTable();
        $branches = [];

        foreach (SeoAuditCatalog::types() as $type) {
            $branches[] = self::branch($type, $seoMorphClass, $mediaTable);
        }

        $union = array_shift($branches);

        foreach ($branches as $branch) {
            $union->unionAll($branch);
        }

        return $union;
    }

    /**
     * @return array{
     *     published: int,
     *     with_issues: int,
     *     without_issues: int,
     *     missing_meta_description: int,
     *     missing_og_image: int,
     *     unexpected_noindex: int,
     *     missing_seo_title: int,
     *     invalid_seo_title: int,
     *     seo_title: int,
     *     no_seo_meta: int
     * }
     */
    public static function summary(): array
    {
        if (self::$summaryCache !== null) {
            return self::$summaryCache;
        }

        $row = DB::query()
            ->fromSub(self::union(), 'seo_audit_records')
            ->selectRaw('COUNT(*) as published_count')
            ->selectRaw('COALESCE(SUM(has_issue), 0) as with_issues')
            ->selectRaw('COALESCE(SUM(missing_meta_description), 0) as missing_meta_description')
            ->selectRaw('COALESCE(SUM(missing_og_image), 0) as missing_og_image')
            ->selectRaw('COALESCE(SUM(unexpected_noindex), 0) as unexpected_noindex')
            ->selectRaw('COALESCE(SUM(missing_seo_title), 0) as missing_seo_title')
            ->selectRaw('COALESCE(SUM(invalid_seo_title), 0) as invalid_seo_title')
            ->selectRaw('COALESCE(SUM(CASE WHEN missing_seo_title = 1 OR invalid_seo_title = 1 THEN 1 ELSE 0 END), 0) as seo_title')
            ->selectRaw('COALESCE(SUM(no_seo_meta), 0) as no_seo_meta')
            ->first();

        $published = (int) ($row->published_count ?? 0);
        $withIssues = (int) ($row->with_issues ?? 0);

        return self::$summaryCache = [
            'published' => $published,
            'with_issues' => $withIssues,
            'without_issues' => $published - $withIssues,
            'missing_meta_description' => (int) ($row->missing_meta_description ?? 0),
            'missing_og_image' => (int) ($row->missing_og_image ?? 0),
            'unexpected_noindex' => (int) ($row->unexpected_noindex ?? 0),
            'missing_seo_title' => (int) ($row->missing_seo_title ?? 0),
            'invalid_seo_title' => (int) ($row->invalid_seo_title ?? 0),
            'seo_title' => (int) ($row->seo_title ?? 0),
            'no_seo_meta' => (int) ($row->no_seo_meta ?? 0),
        ];
    }

    /**
     * @param  array{key: string, label: string, model: class-string<Model>, resource: class-string, noindexExemption: string}  $type
     */
    private static function branch(array $type, string $seoMorphClass, string $mediaTable): Builder
    {
        /** @var Model $model */
        $model = new $type['model'];
        $table = $model->getTable();
        $parentMorphClass = $model->getMorphClass();

        $inner = $type['model']::query()->published()->toBase();
        $inner->columns = [];
        $inner->bindings['select'] = [];

        $grammar = $inner->getGrammar();
        $latest = DB::table('seo_meta')
            ->selectRaw('MAX(id) as id, metable_id')
            ->where('metable_type', $parentMorphClass)
            ->groupBy('metable_id');

        $inner->leftJoinSub($latest, 'latest_seo', function ($join) use ($table): void {
            $join->on('latest_seo.metable_id', '=', $table.'.id');
        });
        $inner->leftJoin('seo_meta as seo', 'seo.id', '=', 'latest_seo.id');

        [$sql, $bindings] = self::selectSql($grammar, $table, $type, $seoMorphClass, $parentMorphClass, $mediaTable);
        $inner->selectRaw($sql, $bindings);

        return DB::query()
            ->fromSub($inner, 'audited_row')
            ->select('audited_row.*')
            ->selectRaw('CASE WHEN audited_row.missing_meta_description + audited_row.missing_og_image + audited_row.unexpected_noindex + audited_row.missing_seo_title + audited_row.invalid_seo_title > 0 THEN 1 ELSE 0 END as has_issue');
    }

    /**
     * @param  array{key: string, label: string, noindexExemption: string}  $type
     * @return array{0: string, 1: list<mixed>}
     */
    private static function selectSql(Grammar $grammar, string $table, array $type, string $seoMorphClass, string $parentMorphClass, string $mediaTable): array
    {
        $id = $grammar->wrap($table.'.id');
        $title = $grammar->wrap($table.'.title');
        $slug = $grammar->wrap($table.'.slug');
        $seoId = $grammar->wrap('seo.id');
        $metaDescription = $grammar->wrap('seo.meta_description');
        $metaTitle = $grammar->wrap('seo.meta_title');
        $ogImage = $grammar->wrap('seo.og_image');
        $customRobots = $grammar->wrap('seo.custom_meta_robots');
        $robotsIndex = $grammar->wrap('seo.robots_index');
        $mediaModelType = $grammar->wrap($mediaTable.'.model_type');
        $mediaModelId = $grammar->wrap($mediaTable.'.model_id');
        $mediaCollection = $grammar->wrap($mediaTable.'.collection_name');
        $wrappedMedia = $grammar->wrapTable($mediaTable);

        $auditKey = self::auditKeySql($id);
        $paddedNoindex = self::paddedNoindexSql($customRobots);
        [$exemptionSql, $exemptionBindings] = self::exemptionSql($slug, $type['noindexExemption']);

        $missingDescription = "CASE WHEN {$seoId} IS NULL OR {$metaDescription} IS NULL OR TRIM({$metaDescription}) = '' THEN 1 ELSE 0 END";
        $seoOgMediaExists = "EXISTS (SELECT 1 FROM {$wrappedMedia} WHERE {$mediaModelType} = ? AND {$mediaModelId} = {$seoId} AND {$mediaCollection} = 'og_image')";
        $featuredMediaExists = "EXISTS (SELECT 1 FROM {$wrappedMedia} WHERE {$mediaModelType} = ? AND {$mediaModelId} = {$id} AND {$mediaCollection} = 'featured_image')";
        $featuredColumnClause = '';

        if (Schema::hasColumn($table, 'featured_image')) {
            $featuredImage = $grammar->wrap($table.'.featured_image');
            $featuredColumnClause = " OR ({$featuredImage} IS NOT NULL AND TRIM({$featuredImage}) <> '')";
        }

        $missingOg = "CASE WHEN {$seoId} IS NOT NULL AND {$seoOgMediaExists} THEN 0 WHEN {$seoId} IS NOT NULL AND {$ogImage} IS NOT NULL AND TRIM({$ogImage}) <> '' THEN 0 WHEN {$featuredMediaExists}{$featuredColumnClause} THEN 0 ELSE 1 END";
        $noindex = "CASE WHEN {$exemptionSql} THEN 0 WHEN {$seoId} IS NULL THEN 0 WHEN {$customRobots} IS NOT NULL AND TRIM({$customRobots}) <> '' THEN CASE WHEN {$paddedNoindex} THEN 1 ELSE 0 END WHEN LOWER(TRIM(COALESCE({$robotsIndex}, ''))) = 'noindex' THEN 1 ELSE 0 END";
        $missingTitle = "CASE WHEN {$seoId} IS NULL OR {$metaTitle} IS NULL THEN 1 ELSE 0 END";
        $invalidTitle = "CASE WHEN {$seoId} IS NOT NULL AND {$metaTitle} IS NOT NULL AND TRIM({$metaTitle}) = '' THEN 1 ELSE 0 END";
        $noSeoMeta = "CASE WHEN {$seoId} IS NULL THEN 1 ELSE 0 END";

        $sql = implode(",\n", [
            "{$auditKey} as audit_key",
            '? as content_type',
            '? as content_label',
            "{$id} as record_id",
            "{$title} as title",
            "{$slug} as slug",
            "{$noSeoMeta} as no_seo_meta",
            "{$missingDescription} as missing_meta_description",
            "{$missingOg} as missing_og_image",
            "{$noindex} as unexpected_noindex",
            "{$missingTitle} as missing_seo_title",
            "{$invalidTitle} as invalid_seo_title",
        ]);

        $bindings = [
            $type['key'],
            $type['key'],
            $type['label'],
            $seoMorphClass,
            $parentMorphClass,
            ...$exemptionBindings,
        ];

        return [$sql, $bindings];
    }

    private static function auditKeySql(string $wrappedId): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return "? || ':' || {$wrappedId}";
        }

        return "CONCAT(?, ':', {$wrappedId})";
    }

    private static function paddedNoindexSql(string $customRobots): string
    {
        $normalized = "LOWER(REPLACE(TRIM({$customRobots}), ',', ' '))";

        if (DB::connection()->getDriverName() === 'sqlite') {
            return "(' ' || {$normalized} || ' ') LIKE '% noindex %'";
        }

        return "CONCAT(' ', {$normalized}, ' ') LIKE '% noindex %'";
    }

    /**
     * @param  'none'|'page'|'landing'|string  $exemption
     * @return array{0: string, 1: list<string>}
     */
    private static function exemptionSql(string $wrappedSlug, string $exemption): array
    {
        if ($exemption === 'page') {
            $placeholders = implode(', ', array_fill(0, count(SeoAuditCatalog::THANK_YOU_PAGE_SLUGS), '?'));

            return ["{$wrappedSlug} IN ({$placeholders})", SeoAuditCatalog::THANK_YOU_PAGE_SLUGS];
        }

        if ($exemption === 'landing') {
            return ["({$wrappedSlug} = ? OR {$wrappedSlug} LIKE ?)", ['thank-you', '%-thank-you']];
        }

        return ['0 = 1', []];
    }
}
