<?php

namespace App\Models;

use App\Support\Seo\SeoAuditQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Read-only projection of the SEO audit union. This model has no table and must not persist anything.
 */
class SeoAuditRecord extends Model
{
    protected $table = 'seo_audit_records';

    protected $primaryKey = 'audit_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'record_id' => 'integer',
            'missing_meta_description' => 'boolean',
            'missing_og_image' => 'boolean',
            'unexpected_noindex' => 'boolean',
            'missing_seo_title' => 'boolean',
            'invalid_seo_title' => 'boolean',
            'has_issue' => 'boolean',
            'no_seo_meta' => 'boolean',
            'stored_remark_count' => 'integer',
        ];
    }

    public static function qualifiedColumn(string $column): string
    {
        return (new static)->getTable().'.'.$column;
    }

    public static function audited(): Builder
    {
        return self::auditedWithRemarks();
    }

    public static function auditedWithRemarks(): Builder
    {
        $model = new static;
        $table = $model->getTable();
        $builder = $model->newQuery();
        $builder->getQuery()->fromSub(SeoAuditQuery::union(), $table);

        $remarkAggregate = DB::table('seo_audit_issue_remarks')
            ->select('audit_key')
            ->selectRaw("COUNT(CASE WHEN TRIM(COALESCE(body, '')) <> '' THEN 1 END) as stored_remark_count")
            ->groupBy('audit_key');

        $builder->leftJoinSub($remarkAggregate, 'remark_agg', function ($join) use ($table): void {
            $join->on('remark_agg.audit_key', '=', $table.'.audit_key');
        });

        $builder->select($table.'.*', DB::raw('COALESCE(remark_agg.stored_remark_count, 0) as stored_remark_count'));

        return $builder;
    }

    public function save(array $options = []): bool
    {
        throw new LogicException('SEO audit records are read-only.');
    }

    public function delete(): ?bool
    {
        throw new LogicException('SEO audit records are read-only.');
    }

    public function touch($attribute = null): bool
    {
        return false;
    }
}
