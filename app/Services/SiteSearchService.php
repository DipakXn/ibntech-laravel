<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Blog;
use App\Models\CaseStudy;
use App\Models\Industry;
use App\Models\Page;
use App\Models\WhitePaper;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class SiteSearchService
{
    public const POPULAR = [
        'VAPT Audit',
        'ISO 27001',
        'SOC Services',
        'Cloud Migration',
        'Accounts Payable',
        'Hedge Fund BPO',
    ];

    private const EMPTY_LIMIT = 12;

    private const SEARCH_LIMIT = 20;

    /**
     * @return array{query: string, popular: list<string>, results: list<array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string}>}
     */
    public function search(?string $query): array
    {
        $query = trim((string) $query);
        $words = $this->words($query);

        return [
            'query' => $query,
            'popular' => self::POPULAR,
            'results' => $words === [] ? $this->recent() : $this->matches($words),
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
            $models = $this->baseQuery($source['model'])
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
     * @return list<array{id: string, category: string, title: string, snippet: string, url: string, path: string, meta: string}>
     */
    private function matches(array $words): array
    {
        $rows = [];

        foreach ($this->sources() as $source) {
            $query = $this->baseQuery($source['model']);
            $this->constrain($query, $source['columns'], $words, $source['seo']);

            foreach ($query->latest('published_at')->limit(self::SEARCH_LIMIT)->get() as $model) {
                $rows[] = $this->present($model, $source);
            }
        }

        usort($rows, function (array $a, array $b) use ($words): int {
            $aTitle = $this->titleHasAllWords($a['title'], $words);
            $bTitle = $this->titleHasAllWords($b['title'], $words);

            if ($aTitle !== $bTitle) {
                return $aTitle ? -1 : 1;
            }

            return $b['sort'] <=> $a['sort'];
        });

        return $this->withoutSort(array_slice($rows, 0, self::SEARCH_LIMIT));
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function baseQuery(string $modelClass): Builder
    {
        return $this->excludeHidden($modelClass::query()->published())->with('seoMeta');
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
            $like = '%'.$this->escapeLike($word).'%';

            $query->where(function (Builder $match) use ($columns, $like, $includeSeo): void {
                $started = false;

                foreach ($columns as $column) {
                    if ($started) {
                        $match->orWhere($column, 'like', $like);
                    } else {
                        $match->where($column, 'like', $like);
                        $started = true;
                    }
                }

                if (! $includeSeo) {
                    return;
                }

                $method = $started ? 'orWhereHas' : 'whereHas';
                $match->{$method}('seoMeta', function (Builder $seo) use ($like): void {
                    $seo->where('meta_title', 'like', $like)
                        ->orWhere('meta_description', 'like', $like)
                        ->orWhere('focus_keyword', 'like', $like);
                });
            });
        }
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

        return 0;
    }

    /**
     * @param  list<string>  $words
     */
    private function titleHasAllWords(string $title, array $words): bool
    {
        foreach ($words as $word) {
            if (mb_stripos($title, $word) === false) {
                return false;
            }
        }

        return true;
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
            unset($row['sort']);

            return $row;
        }, $rows);
    }

    /**
     * @return list<array{model: class-string<Model>, category: string, route: string, fallback: string, columns: list<string>, snippet: list<string>, seo: bool}>
     */
    private function sources(): array
    {
        return [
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
                'model' => Article::class,
                'category' => 'Articles',
                'route' => 'articles.show',
                'fallback' => 'Article',
                'columns' => ['title', 'excerpt', 'summary'],
                'snippet' => ['excerpt', 'summary'],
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
                'model' => WhitePaper::class,
                'category' => 'White Papers',
                'route' => 'white-papers.show',
                'fallback' => 'White Paper',
                'columns' => ['title', 'excerpt'],
                'snippet' => ['excerpt'],
                'seo' => false,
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
                'model' => Page::class,
                'category' => 'Pages',
                'route' => 'page.show',
                'fallback' => 'Page',
                'columns' => ['title'],
                'snippet' => [],
                'seo' => true,
            ],
        ];
    }
}
