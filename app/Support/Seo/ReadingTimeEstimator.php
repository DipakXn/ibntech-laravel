<?php

namespace App\Support\Seo;

use App\Models\Industry;
use App\Models\LandingPage;
use App\Models\Newsletter;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class ReadingTimeEstimator
{
    private const WORDS_PER_MINUTE = 220;

    public function estimateForModel(Model $model): ?int
    {
        if (method_exists($model, 'estimatedReadTime')) {
            $estimated = $this->positiveInt($model->estimatedReadTime());

            if ($estimated !== null) {
                return $estimated;
            }
        }

        return $this->estimateFromPlainText($this->plainTextForModel($model));
    }

    public function plainTextForModel(Model $model): string
    {
        $segments = [];

        foreach (['excerpt', 'summary', 'content'] as $attribute) {
            $value = $model->getAttribute($attribute);

            if (is_string($value) && trim($value) !== '') {
                $segments[] = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        $templateText = $this->templatePlainText($model);

        if ($templateText !== '') {
            $segments[] = $templateText;
        }

        return trim(preg_replace('/\s+/', ' ', implode(' ', $segments)) ?? '');
    }

    public function estimateFromPlainText(string $plainText): ?int
    {
        $wordCount = str_word_count($plainText);

        if ($wordCount < 1) {
            return null;
        }

        return max(1, (int) ceil($wordCount / self::WORDS_PER_MINUTE));
    }

    protected function templatePlainText(Model $model): string
    {
        $viewName = $this->modelViewName($model);

        if ($viewName === null) {
            return '';
        }

        try {
            if (! view()->exists($viewName)) {
                return '';
            }

            $path = view()->getFinder()->find($viewName);
            $source = is_string($path) && is_file($path) ? (string) file_get_contents($path) : '';
        } catch (\Throwable $e) {
            Log::warning('SEO reading time: could not read Blade template.', [
                'view' => $viewName,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return '';
        }

        $source = preg_replace('/\{\{--.*?--\}\}/s', ' ', $source) ?? $source;
        $source = preg_replace('/@\w+/', ' ', $source) ?? $source;
        $source = str_replace(['{{', '}}', '{!!', '!!}', '<?php', '<?=', '?>'], ' ', $source);

        return trim(html_entity_decode(strip_tags($source), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    protected function modelViewName(Model $model): ?string
    {
        $template = $this->nonEmptyString($model->getAttribute('template'));

        if ($template === null) {
            return null;
        }

        $prefix = match ($model::class) {
            Page::class => 'pages.',
            Industry::class => 'industries.',
            LandingPage::class => 'landing-pages.',
            Newsletter::class => 'newsletters.',
            default => null,
        };

        return $prefix ? $prefix.$template : null;
    }

    protected function nonEmptyString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }

    protected function positiveInt(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $value = (int) $value;

        return $value > 0 ? $value : null;
    }
}