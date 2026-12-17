<?php

namespace Database\Factories;

use App\Models\SeoAuditIssueRemark;
use App\Models\User;
use App\Support\Seo\SeoAuditRemarkIssue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeoAuditIssueRemark>
 */
class SeoAuditIssueRemarkFactory extends Factory
{
    protected $model = SeoAuditIssueRemark::class;

    public function definition(): array
    {
        return [
            'audit_key' => 'blog:1',
            'content_type' => 'blog',
            'record_id' => 1,
            'issue_key' => SeoAuditRemarkIssue::MissingMetaDescription,
            'body' => fake()->sentence(),
            'created_by_user_id' => User::factory(),
            'updated_by_user_id' => null,
        ];
    }
}