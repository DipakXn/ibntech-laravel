<?php

namespace App\Observers;

use App\Models\Blog;
use App\Support\BlockContent;

class BlogSearchPlainObserver
{
    public function saving(Blog $blog): void
    {
        if (! $blog->isDirty('content') && filled($blog->search_plain)) {
            return;
        }

        $blog->search_plain = BlockContent::toPlainText($blog->getAttribute('content'));
    }
}