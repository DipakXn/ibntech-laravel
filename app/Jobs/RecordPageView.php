<?php

namespace App\Jobs;

use App\Models\PageView;
use App\Services\Analytics\ResolvedPageView;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RecordPageView implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public ResolvedPageView $pageView,
    ) {}

    public function handle(): void
    {
        PageView::query()->create($this->pageView->toAttributes());
    }
}