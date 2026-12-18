<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Blog;
use App\Models\CaseStudy;
use App\Models\Ebook;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PressRelease;
use App\Models\WhitePaper;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SiteSearchService
{
    public const POPULAR = [
        'VAPT',
        'SOC',
        'Cloud',
        'DevSecOps',
        'Microsoft 365',
        'AI',
        'SAP',
        'Bookkeeping',
        'CFO',
        'Payroll',
        'Tax',
        'Civil',
        'Fund',
    ];

    private const EMPTY_LIMIT = 12;

    private const PER_PAGE = 20;

    /**
     * Characters that should not glue a short token to a neighboring word.
     * Replaced with spaces before the SQLite boundary check.
     *
     * @var list<string>
     */
    private const BOUNDARY_SEPARATORS = [
        '-', '_', '/', '\\', ',', '.', ':', ';', '(', ')', '"', "'", '+', '&', '|', '?', '!', '[', ']', '{', '}', "\n", "\r", "\t", '—', '–',
    ];

    /**
     * @return array{query: string, popular: list<string>, results: list<array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string}>, page: int, per_page: int, total: int, has_more: bool}
     */
    public function search(?string $query, int $page = 1): array
    {
        $query = trim((string) $query);
        $page = max(1, $page);
        $words = $this->words($query);
        $cacheKey = 'site-search:v4:'.sha1($this->cacheIdentity($words).'|'.$page);

        $payload = Cache::remember($cacheKey, 60, function () use ($words, $page): array {
            if ($words === []) {
                $results = $this->recent();

                return $this->envelope($results, 1, count($results), false);
            }

            return $this->paginatedMatches($words, $page);
        });

        return array_merge($payload, ['query' => $query]);
    }

    /**
     * @param  list<string>  $words
     */
    private function cacheIdentity(array $words): string
    {
        return implode(' ', array_map(
            fn (string $word): string => mb_strtolower($word),
            $words,
        ));
    }

    /**
     * @param  list<array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string}>  $results
     * @return array{query: string, popular: list<string>, results: list<array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string}>, page: int, per_page: int, total: int, has_more: bool}
     */
    private function envelope(array $results, int $page, int $total, bool $hasMore): array
    {
        return [
            'query' => '',
            'popular' => self::POPULAR,
            'results' => $results,
            'page' => $page,
            'per_page' => self::PER_PAGE,
            'total' => $total,
            'has_more' => $hasMore,
        ];
    }

    /**
     * @return list<string>
     */
    private function words(string $query): array
    {
        if ($query === '') {
            return [];
        }

        $parts = preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY);

        return array_slice(is_array($parts) ? $parts : [], 0, 8);
    }

    /**
     * @return list<array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string}>
     */
    private function recent(): array
    {
        $rows = [];

        foreach ($this->sources() as $source) {
            $models = $this->baseQuery($source)
                ->latest('published_at')
                ->limit(self::EMPTY_LIMIT)
                ->get();

            foreach ($models as $model) {
                $rows[] = $this->present($model, $source);
            }
        }

        usort($rows, fn (array $a, array $b): int => $b['sort'] <=> $a['sort']);

        return $this->withoutSort(array_slice($rows, 0, self::EMPTY_LIMIT));
    }

    /**
     * @param  list<string>  $words
     * @return array{query: string, popular: list<string>, results: list<array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string}>, page: int, per_page: int, total: int, has_more: bool}
     */
    private function paginatedMatches(array $words, int $page): array
    {
        $ranked = $this->rankedCandidates($words);
        $total = count($ranked);
        $offset = ($page - 1) * self::PER_PAGE;
        $slice = array_slice($ranked, $offset, self::PER_PAGE);

        return $this->envelope(
            $this->hydrate($slice),
            $page,
            $total,
            $offset + count($slice) < $total,
        );
    }

    /**
     * @param  list<string>  $words
     * @return list<array{source: int, id: int|string, title: string, sort: int}>
     */
    private function rankedCandidates(array $words): array
    {
        $rows = [];

        foreach ($this->sources() as $index => $source) {
            $modelClass = $source['model'];
            $key = (new $modelClass)->getKeyName();
            $query = $this->listingQuery($source)
                ->select([$key, 'title', 'published_at', 'created_at']);
            $this->constrain($query, $source['columns'], $words, $source['seo']);

            foreach ($query->get() as $model) {
                $rows[] = [
                    'source' => $index,
                    'id' => (int) $model->getKey(),
                    'title' => (string) $model->getAttribute('title'),
                    'sort' => $this->sortKey($model),
                ];
            }
        }

        usort($rows, function (array $a, array $b) use ($words): int {
            $aTitle = $this->titleHasAllWords($a['title'], $words) ? 1 : 0;
            $bTitle = $this->titleHasAllWords($b['title'], $words) ? 1 : 0;

            return [$a['source'], $bTitle, $b['sort'], $b['id']] <=> [$b['source'], $aTitle, $a['sort'], $a['id']];
        });

        return $rows;
    }

    /**
     * @param  list<array{source: int, id: int|string, title: string, sort: int}>  $slice
     * @return list<array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string}>
     */
    private function hydrate(array $slice): array
    {
        if ($slice === []) {
            return [];
        }

        $sources = $this->sources();
        $idsBySource = [];

        foreach ($slice as $row) {
            $idsBySource[$row['source']][] = $row['id'];
        }

        $models = [];

        foreach ($idsBySource as $sourceIndex => $ids) {
            $modelClass = $sources[$sourceIndex]['model'];
            $models[$sourceIndex] = $modelClass::query()
                ->with('seoMeta')
                ->whereKey($ids)
                ->get()
                ->keyBy(fn (Model $model): string => (string) $model->getKey());
        }

        $presented = [];

        foreach ($slice as $row) {
            $model = $models[$row['source']][(string) $row['id']] ?? null;

            if (! $model instanceof Model) {
                continue;
            }

            $presented[] = $this->present($model, $sources[$row['source']]);
        }

        return $this->withoutSort($presented);
    }

    /**
     * @param  array{model: class-string<Model>, category: string, route: string, fallback: string, columns: list<string>, snippet: list<string>, seo: bool, scopes?: list<string>}  $source
     */
    private function baseQuery(array $source): Builder
    {
        return $this->listingQuery($source)->with('seoMeta');
    }

    /**
     * @param  array{model: class-string<Model>, category: string, route: string, fallback: string, columns: list<string>, snippet: list<string>, seo: bool, scopes?: list<string>}  $source
     */
    private function listingQuery(array $source): Builder
    {
        $query = $this->excludeHidden($source['model']::query()->published());

        foreach ($source['scopes'] ?? [] as $scope) {
            $query->{$scope}();
        }

        return $query;
    }

    private function excludeHidden(Builder $query): Builder
    {
        return $query->whereDoesntHave('seoMeta', function (Builder $seo): void {
            $seo->where(function (Builder $hidden): void {
                $hidden->whereRaw('lower(robots_index) = ?', ['noindex'])
                    ->orWhereRaw("lower(coalesce(custom_meta_robots, '')) like ?", ['%noindex%']);
            });
        });
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $words
     */
    private function constrain(Builder $query, array $columns, array $words, bool $includeSeo): void
    {
        foreach ($words as $word) {
            $query->where(function (Builder $match) use ($columns, $word, $includeSeo): void {
                $started = false;

                foreach ($columns as $column) {
                    $this->whereWord($match, $column, $word, $started);
                    $started = true;
                }

                if (! $includeSeo) {
                    return;
                }

                $method = $started ? 'orWhereHas' : 'whereHas';
                $match->{$method}('seoMeta', function (Builder $seo) use ($word): void {
                    $seo->where(function (Builder $inner) use ($word): void {
                        $started = false;

                        foreach (['meta_title', 'meta_description', 'focus_keyword'] as $column) {
                            $this->whereWord($inner, $column, $word, $started);
                            $started = true;
                        }
                    });
                });
            });
        }
    }

    private function whereWord(Builder $query, string $column, string $word, bool $or): void
    {
        if ($this->isShortToken($word)) {
            $this->whereShortWord($query, $column, $word, $or);

            return;
        }

        $method = $or ? 'orWhere' : 'where';
        $query->{$method}($column, 'like', '%'.$this->escapeLike($word).'%');
    }

    private function isShortToken(string $word): bool
    {
        return mb_strlen($word) < 5;
    }

    private function whereShortWord(Builder $query, string $column, string $word, bool $or): void
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $column)) {
            throw new \InvalidArgumentException('Invalid search column.');
        }

        $boolean = $or ? 'or' : 'and';

        if (DB::connection()->getDriverName() === 'mysql') {
            $query->whereRaw(
                'lower('.$column.') regexp ?',
                [$this->regexBoundary($word)],
                $boolean,
            );

            return;
        }

        $expression = $column;
        $bindings = [];

        foreach (self::BOUNDARY_SEPARATORS as $separator) {
            $expression = "replace({$expression}, ?, ' ')";
            $bindings[] = $separator;
        }

        $bindings[] = '% '.mb_strtolower($this->escapeLike($word)).' %';
        $query->whereRaw(
            "(' ' || lower({$expression}) || ' ') like ? escape '\\'",
            $bindings,
            $boolean,
        );
    }

    private function regexBoundary(string $word): string
    {
        return '(^|[^0-9a-z])'.preg_quote(mb_strtolower($word), '/').'([^0-9a-z]|$)';
    }

    /**
     * @param  array{model: class-string<Model>, category: string, route: string, fallback: string, columns: list<string>, snippet: list<string>, seo: bool}  $source
     * @return array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string, sort: int}
     */
    private function present(Model $model, array $source): array
    {
        $url = route($source['route'], ['slug' => $model->getAttribute('slug')]);
        $path = parse_url($url, PHP_URL_PATH);

        return [
            'id' => strtolower(str_replace(' ', '-', $source['category'])).'-'.$model->getKey(),
            'category' => $source['category'],
            'title' => (string) $model->getAttribute('title'),
            'snippet' => $this->snippetFor($model, $source['snippet']),
            'url' => $url,
            'path' => is_string($path) && $path !== '' ? $path : '/',
            'meta' => $this->metaLine($model, $source['fallback']),
            'sort' => $this->sortKey($model),
        ];
    }

    /**
     * @param  list<string>  $fields
     */
    private function snippetFor(Model $model, array $fields): string
    {
        foreach ($fields as $field) {
            $text = $this->plain($model->getAttribute($field));

            if ($text !== '') {
                return $text;
            }
        }

        return $this->plain($model->seoMeta?->meta_description);
    }

    private function plain(mixed $value): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $value)));

        if ($text === '') {
            return '';
        }

        if (mb_strlen($text) <= 160) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, 157)).'…';
    }

    private function metaLine(Model $model, string $fallback): string
    {
        $reading = $model->seoMeta?->reading_time;
        $dateLabel = $this->dateLabel($model);

        if (is_numeric($reading) && (int) $reading > 0) {
            $label = ((int) $reading).' min read';

            return $dateLabel ? $label.' • '.$dateLabel : $label;
        }

        return $dateLabel ?? $fallback;
    }

    private function dateLabel(Model $model): ?string
    {
        $publishedAt = $model->getAttribute('published_at') ?? $model->getAttribute('created_at');

        if (! $publishedAt instanceof CarbonInterface && ! is_string($publishedAt)) {
            return null;
        }

        return Carbon::parse($publishedAt)->timezone((string) config('app.timezone'))->format('M j, Y');
    }

    private function sortKey(Model $model): int
    {
        $publishedAt = $model->getAttribute('published_at') ?? $model->getAttribute('created_at');

        if ($publishedAt instanceof CarbonInterface) {
            return $publishedAt->getTimestamp();
        }

        if (is_string($publishedAt) && $publishedAt !== '') {
            return Carbon::parse($publishedAt)->getTimestamp();
        }

        return 0;
    }

    /**
     * @param  list<string>  $words
     */
    private function titleHasAllWords(string $title, array $words): bool
    {
        foreach ($words as $word) {
            if ($this->isShortToken($word)) {
                if (! $this->containsWord($title, $word)) {
                    return false;
                }

                continue;
            }

            if (mb_stripos($title, $word) === false) {
                return false;
            }
        }

        return true;
    }

    private function containsWord(string $text, string $word): bool
    {
        $pattern = '/(^|[^0-9A-Za-z])'.preg_quote($word, '/').'([^0-9A-Za-z]|$)/iu';

        return preg_match($pattern, $text) === 1;
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    /**
     * @param  list<array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string, sort: int}>  $rows
     * @return list<array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string}>
     */
    private function withoutSort(array $rows): array
    {
        return array_map(function (array $row): array {
            unset($row['sort'], $row['category_rank']);

            return $row;
        }, $rows);
    }

    /**
     * @return list<array{model: class-string<Model>, category: string, route: string, fallback: string, columns: list<string>, snippet: list<string>, seo: bool, scopes?: list<string>}>
     */
    private function sources(): array
    {
        return [
            [
                'model' => Page::class,
                'category' => 'Pages',
                'route' => 'page.show',
                'fallback' => 'Page',
                'columns' => ['title'],
                'snippet' => [],
                'seo' => true,
            ],
            [
                'model' => Industry::class,
                'category' => 'Industries',
                'route' => 'industries.show',
                'fallback' => 'Industry',
                'columns' => ['title'],
                'snippet' => [],
                'seo' => true,
            ],
            [
                'model' => Blog::class,
                'category' => 'Blogs',
                'route' => 'blog.show',
                'fallback' => 'Blog',
                'columns' => ['title', 'search_plain'],
                'snippet' => ['search_plain'],
                'seo' => false,
            ],
            [
                'model' => CaseStudy::class,
                'category' => 'Case Studies',
                'route' => 'case-studies.show',
                'fallback' => 'Case Study',
                'columns' => ['title', 'excerpt'],
                'snippet' => ['excerpt'],
                'seo' => false,
            ],
            [
                'model' => Ebook::class,
                'category' => 'eBooks',
                'route' => 'ebooks.show',
                'fallback' => 'eBook',
                'columns' => ['title', 'excerpt'],
                'snippet' => ['excerpt'],
                'seo' => false,
            ],
            [
                'model' => WhitePaper::class,
                'category' => 'White Papers',
                'route' => 'white-papers.show',
                'fallback' => 'White Paper',
                'columns' => ['title', 'excerpt'],
                'snippet' => ['excerpt'],
                'seo' => false,
            ],
            [
                'model' => Article::class,
                'category' => 'Articles',
                'route' => 'articles.show',
                'fallback' => 'Article',
                'columns' => ['title', 'excerpt', 'summary'],
                'snippet' => ['excerpt', 'summary'],
                'seo' => false,
            ],
            [
                'model' => PressRelease::class,
                'category' => 'Press Releases',
                'route' => 'pressrelease.show',
                'fallback' => 'Press Release',
                'columns' => ['title', 'excerpt'],
                'snippet' => ['excerpt'],
                'seo' => false,
            ],
        ];
    }
}
