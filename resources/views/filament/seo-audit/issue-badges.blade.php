@php
    use App\Support\Seo\SeoAuditRemarkIssue;

    /** @var \App\Models\SeoAuditRecord $record */
    $remarkIssues = collect($remarkIssues ?? []);
@endphp

<div class="flex flex-wrap gap-1">
    @foreach (\App\Support\Seo\SeoAuditIssue::badges($record) as $label)
        @php
            $issue = match ($label) {
                'Missing meta description' => SeoAuditRemarkIssue::MissingMetaDescription,
                'Missing Open Graph image' => SeoAuditRemarkIssue::MissingOgImage,
                'Unexpected noindex' => SeoAuditRemarkIssue::UnexpectedNoindex,
                'Missing SEO title' => SeoAuditRemarkIssue::MissingSeoTitle,
                'Invalid SEO title' => SeoAuditRemarkIssue::InvalidSeoTitle,
                default => null,
            };
            $hasRemark = $issue !== null && $remarkIssues->has($issue->value);
        @endphp
        <span @class([
            'fi-badge flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset',
            'bg-warning-50 text-warning-700 ring-warning-600/10 dark:bg-warning-400/10 dark:text-warning-400 dark:ring-warning-400/20' => ! in_array($label, ['Unexpected noindex', 'Invalid SEO title'], true),
            'bg-danger-50 text-danger-700 ring-danger-600/10 dark:bg-danger-400/10 dark:text-danger-400 dark:ring-danger-400/20' => in_array($label, ['Unexpected noindex', 'Invalid SEO title'], true),
        ])>
            {{ $label }}
            @if ($hasRemark)
                <span class="opacity-70" title="Has remark">●</span>
            @endif
        </span>
    @endforeach
</div>