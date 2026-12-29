<?php

namespace App\Models;

use App\Support\Seo\SeoAuditRemarkIssue;
use Database\Factories\SeoAuditIssueRemarkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeoAuditIssueRemark extends Model
{
    /** @use HasFactory<SeoAuditIssueRemarkFactory> */
    use HasFactory;

    protected $fillable = [
        'audit_key',
        'content_type',
        'record_id',
        'issue_key',
        'body',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'record_id' => 'integer',
            'issue_key' => SeoAuditRemarkIssue::class,
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function hasBody(): bool
    {
        return trim((string) $this->body) !== '';
    }
}