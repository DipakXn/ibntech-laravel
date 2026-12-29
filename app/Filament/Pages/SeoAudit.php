<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\SeoAuditOverviewWidget;
use App\Models\SeoAuditRecord;
use App\Models\User;
use App\Support\Seo\SeoAuditCatalog;
use App\Support\Seo\SeoAuditIssue;
use App\Support\Seo\SeoAuditRemarkIssue;
use App\Support\Seo\SeoAuditRemarkService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

class SeoAudit extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'SEO audit';

    protected static ?string $navigationLabel = 'SEO audit';

    protected static ?string $slug = 'seo-audit';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 20;

    protected ?string $subheading = 'Read-only list of published content with missing or unexpected SEO metadata. Remarks are administrative notes only and do not change SEO settings or content.';

    protected Width|string|null $maxContentWidth = 'full';

    /**
     * @var array<string, mixed>|null
     */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    #[Url(as: 'scope')]
    public string $scope = 'issues';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->isAdministrator();
    }

    /**
     * @return array<class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            SeoAuditOverviewWidget::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    public static function pageUrl(string $scope = 'issues', ?array $filters = null): string
    {
        $parameters = ['scope' => $scope];

        if ($filters !== null) {
            $parameters['filters'] = $filters;
        }

        return static::getUrl($parameters);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function getTableRecordKey($record): string
    {
        return (string) $record->audit_key;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->scopedAuditQuery())
            ->columns([
                TextColumn::make('content_label')
                    ->label('Content type')
                    ->sortable(),
                TextColumn::make('title')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                ViewColumn::make('issues')
                    ->label('Issues')
                    ->view('filament.seo-audit.issue-badges')
                    ->viewData(fn (SeoAuditRecord $record): array => [
                        'record' => $record,
                        'remarkIssues' => $this->remarkIssueKeysFor($record),
                    ]),
                TextColumn::make('remarks')
                    ->label('Remarks')
                    ->state(fn (SeoAuditRecord $record): string => $this->remarksColumnLabel($record))
                    ->tooltip(fn (SeoAuditRecord $record): ?string => $this->remarksColumnTooltip($record))
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('content_type')
                    ->label('Content type')
                    ->options(SeoAuditCatalog::typeOptions())
                    ->placeholder('All content types'),
                SelectFilter::make('issue')
                    ->label('SEO issue')
                    ->options(SeoAuditIssue::options())
                    ->placeholder('Any issue')
                    ->query(function (Builder $query, array $data): void {
                        $value = $data['value'] ?? null;

                        if (! is_string($value) || $value === '') {
                            return;
                        }

                        $issue = SeoAuditIssue::tryFrom($value);

                        if ($issue === null) {
                            return;
                        }

                        $issue->constrain($query);
                    }),
                TernaryFilter::make('has_remark')
                    ->label('Has remark')
                    ->placeholder('Any')
                    ->trueLabel('With remarks')
                    ->falseLabel('Without remarks')
                    ->queries(
                        true: fn (Builder $query): Builder => $this->constrainHasActiveRemark($query, true),
                        false: fn (Builder $query): Builder => $this->constrainHasActiveRemark($query, false),
                    ),
            ])
            ->recordActions([
                Action::make('remarks')
                    ->label('Remarks')
                    ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                    ->color('gray')
                    ->slideOver()
                    ->modalWidth(Width::Large)
                    ->modalHeading(fn (SeoAuditRecord $record): string => 'Remarks: '.$record->title)
                    ->schema(fn (SeoAuditRecord $record): array => $this->remarkFormSchema($record))
                    ->action(function (SeoAuditRecord $record, array $data, SeoAuditRemarkService $remarks): void {
                        $actor = auth()->user();

                        if (! $actor instanceof User) {
                            abort(403);
                        }

                        $payload = [];

                        foreach (SeoAuditRemarkIssue::activeOn($record) as $issue) {
                            $payload[$issue->value] = $data[$issue->value] ?? null;
                        }

                        $remarks->upsertMany($record, $payload, $actor);

                        Notification::make()
                            ->title('Remarks saved')
                            ->success()
                            ->send();
                    }),
                Action::make('edit')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencil)
                    ->color('gray')
                    ->url(fn (SeoAuditRecord $record): ?string => SeoAuditCatalog::editUrl($record))
                    ->openUrlInNewTab(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('content_label')->orderBy('title'))
            ->defaultKeySort(false)
            ->recordUrl(null)
            ->deferFilters(false)
            ->striped()
            ->searchPlaceholder('Search by title')
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No records match the current view')
            ->emptyStateDescription('Try another summary card, scope, or filter.')
            ->pluralModelLabel('published records')
            ->modelLabel('published record');
    }

    protected function scopedAuditQuery(): Builder
    {
        $query = SeoAuditRecord::audited();

        return match ($this->scope) {
            'all' => $query,
            'clean' => $query->where('seo_audit_records.has_issue', 0),
            default => $query->where('seo_audit_records.has_issue', 1),
        };
    }

  protected function constrainHasActiveRemark(Builder $query, bool $hasRemark): Builder
    {
        $table = $query->getModel()->getTable();
        $exists = $this->activeRemarkExistsSubquery($table);

        return $hasRemark ? $query->whereExists($exists) : $query->whereNotExists($exists);
    }

    /**
     * @return \Closure(\Illuminate\Database\Query\Builder): void
     */
    protected function activeRemarkExistsSubquery(string $auditTable): \Closure
    {
        return function ($sub) use ($auditTable): void {
            $sub->from('seo_audit_issue_remarks as seo_audit_remarks_filter')
                ->whereColumn('seo_audit_remarks_filter.audit_key', $auditTable.'.audit_key')
                ->whereRaw("TRIM(COALESCE(seo_audit_remarks_filter.body, '')) <> ''")
                ->where(function ($sub) use ($auditTable): void {
                    $sub->where(function ($sub) use ($auditTable): void {
                        $sub->where('seo_audit_remarks_filter.issue_key', SeoAuditRemarkIssue::MissingMetaDescription->value)
                            ->where($auditTable.'.missing_meta_description', 1);
                    })->orWhere(function ($sub) use ($auditTable): void {
                        $sub->where('seo_audit_remarks_filter.issue_key', SeoAuditRemarkIssue::MissingOgImage->value)
                            ->where($auditTable.'.missing_og_image', 1);
                    })->orWhere(function ($sub) use ($auditTable): void {
                        $sub->where('seo_audit_remarks_filter.issue_key', SeoAuditRemarkIssue::UnexpectedNoindex->value)
                            ->where($auditTable.'.unexpected_noindex', 1);
                    })->orWhere(function ($sub) use ($auditTable): void {
                        $sub->where('seo_audit_remarks_filter.issue_key', SeoAuditRemarkIssue::MissingSeoTitle->value)
                            ->where($auditTable.'.missing_seo_title', 1);
                    })->orWhere(function ($sub) use ($auditTable): void {
                        $sub->where('seo_audit_remarks_filter.issue_key', SeoAuditRemarkIssue::InvalidSeoTitle->value)
                            ->where($auditTable.'.invalid_seo_title', 1);
                    });
                });
        };
    }

    /**
     * @return list<\Filament\Forms\Components\Component>
     */
    protected function remarkFormSchema(SeoAuditRecord $record): array
    {
        $remarks = app(SeoAuditRemarkService::class)->forAuditKey((string) $record->audit_key)->keyBy(
            fn ($remark) => $remark->issue_key instanceof SeoAuditRemarkIssue
                ? $remark->issue_key->value
                : (string) $remark->issue_key
        );

        $fields = [];

        foreach (SeoAuditRemarkIssue::activeOn($record) as $issue) {
            $existing = $remarks->get($issue->value);
            $helper = null;

            if ($existing?->updatedBy !== null && $existing->updated_at !== null) {
                $helper = 'Last updated by '.$existing->updatedBy->name.' · '.$existing->updated_at->toDayDateTimeString();
            } elseif ($existing?->createdBy !== null && $existing->created_at !== null) {
                $helper = 'Added by '.$existing->createdBy->name.' · '.$existing->created_at->toDayDateTimeString();
            }

            $fields[] = Textarea::make($issue->value)
                ->label($issue->label())
                ->rows(3)
                ->helperText($helper)
                ->default($existing?->body);
        }

        if ($fields === []) {
            $fields[] = Textarea::make('noop')
                ->label('Issues')
                ->default('This record has no active SEO issues in the current audit.')
                ->disabled()
                ->dehydrated(false);
        }

        return $fields;
    }

    /**
     * @return array<string, true>
     */
    protected function remarkIssueKeysFor(SeoAuditRecord $record): array
    {
        $remarks = app(SeoAuditRemarkService::class)->activeForRecord($record);

        $keys = [];

        foreach ($remarks as $remark) {
            if ($remark->issue_key instanceof SeoAuditRemarkIssue) {
                $keys[$remark->issue_key->value] = true;
            }
        }

        return $keys;
    }

    protected function remarksColumnLabel(SeoAuditRecord $record): string
    {
        $count = app(SeoAuditRemarkService::class)->activeRemarkCount($record);

        if ($count === 0) {
            return '';
        }

        return $count === 1 ? '1 note' : "{$count} notes";
    }

    protected function remarksColumnTooltip(SeoAuditRecord $record): ?string
    {
        $active = app(SeoAuditRemarkService::class)->activeForRecord($record);

        if ($active->isEmpty()) {
            return null;
        }

        return $active
            ->map(function ($remark): string {
                $label = $remark->issue_key instanceof SeoAuditRemarkIssue
                    ? $remark->issue_key->label()
                    : (string) $remark->issue_key;
                $body = mb_strlen((string) $remark->body) > 80
                    ? mb_substr((string) $remark->body, 0, 77).'...'
                    : (string) $remark->body;

                return $label.': '.$body;
            })
            ->implode("\n");
    }
}