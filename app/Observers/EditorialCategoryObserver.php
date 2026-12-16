<?php

namespace App\Observers;

use App\Models\Category;
use App\Support\EditorialPublication;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditorialCategoryObserver
{
    public function saving(Model $model): void
    {
        if (! EditorialPublication::appliesTo($model)) {
            return;
        }

        $categoryId = $model->getAttribute('category_id');

        if ($categoryId === null) {
            return;
        }

        $expectedModule = Category::moduleForEditorialModel($model::class);

        if ($expectedModule === null) {
            return;
        }

        $module = Category::query()->whereKey($categoryId)->value('module');

        if ($module !== $expectedModule) {
            throw ValidationException::withMessages([
                'category_id' => 'The selected category does not belong to this content type.',
            ]);
        }
    }
}