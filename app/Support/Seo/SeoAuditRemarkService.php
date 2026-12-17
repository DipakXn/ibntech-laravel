<?php

namespace App\Support\Seo;

use App\Filament\Pages\SeoAudit;
use App\Models\SeoAuditIssueRemark;
use App\Models\SeoAuditRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final class SeoAuditRemarkService
{
    /**
     * @return Collection<int, SeoAuditIssueRemark>
     */
    public function forAuditKey(string $auditKey): Collection
    {
        return SeoAuditIssueRemark::query()
            ->where('audit_key', $auditKey)
            ->with(['createdBy', 'updatedBy'])
            ->orderBy('issue_key')
            ->get();
    }

    /**
     * @param  list<string>  $auditKeys
     * @return Collection<string, Collection<int, SeoAuditIssueRemark>>
     */
    public function forAuditKeys(array $auditKeys): Collection
    {
        if ($auditKeys === []) {
            return collect();
        }

        return SeoAuditIssueRemark::query()
            ->whereIn('audit_key', $auditKeys)
            ->with(['createdBy', 'updatedBy'])
            ->get()
            ->groupBy('audit_key');
    }

    /**
     * Remarks for currently flagged issues on one record.
     *
     * @return Collection<int, SeoAuditIssueRemark>
     */
    public function activeForRecord(SeoAuditRecord $record): Collection
    {
        return $this->forAuditKey((string) $record->audit_key)
            ->filter(function (SeoAuditIssueRemark $remark) use ($record): bool {
                $issue = $remark->issue_key;

                return $issue instanceof SeoAuditRemarkIssue
                    && $issue->isActiveOn($record)
                    && $remark->hasBody();
            })
            ->values();
    }

    public function activeRemarkCount(SeoAuditRecord $record): int
    {
        return $this->activeForRecord($record)->count();
    }

    public function upsert(
        SeoAuditRecord $record,
        SeoAuditRemarkIssue $issue,
        ?string $body,
        User $actor,
    ): ?SeoAuditIssueRemark {
        abort_unless(SeoAudit::canAccess(), 403);

        if (! $issue->isActiveOn($record)) {
            return null;
        }

        $normalizedBody = trim((string) $body);
        $existing = SeoAuditIssueRemark::query()
            ->where('audit_key', $record->audit_key)
            ->where('issue_key', $issue->value)
            ->first();

        if ($normalizedBody === '') {
            if ($existing instanceof SeoAuditIssueRemark) {
                $existing->update([
                    'body' => null,
                    'updated_by_user_id' => $actor->id,
                ]);
            }

            return $existing;
        }

        if ($existing instanceof SeoAuditIssueRemark) {
            $existing->update([
                'body' => $normalizedBody,
                'updated_by_user_id' => $actor->id,
            ]);

            return $existing->fresh(['createdBy', 'updatedBy']);
        }

        return SeoAuditIssueRemark::query()->create([
            'audit_key' => $record->audit_key,
            'content_type' => $record->content_type,
            'record_id' => $record->record_id,
            'issue_key' => $issue->value,
            'body' => $normalizedBody,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ])->load(['createdBy', 'updatedBy']);
    }

    /**
     * @param  array<string, string|null>  $bodiesByIssueKey
     */
    public function upsertMany(SeoAuditRecord $record, array $bodiesByIssueKey, User $actor): void
    {
        foreach (SeoAuditRemarkIssue::activeOn($record) as $issue) {
            $this->upsert($record, $issue, $bodiesByIssueKey[$issue->value] ?? null, $actor);
        }
    }
}