<?php

namespace App\Console\Commands;

use App\Support\BlockContent\BlockContentMediaMaintenance;
use App\Support\MediaLibrary\MediaLibraryUsage;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;

class SyncBlockContentMediaCommand extends Command
{
    protected $signature = 'content-blocks:sync-media
                            {--model= : Fully-qualified model class (e.g. App\\Models\\Blog)}
                            {--id= : Primary key when --model is set}
                            {--all : Run for every editorial content model}';

    protected $description = 'Run block-content media prune and library reference sync (synchronous)';

    public function handle(BlockContentMediaMaintenance $maintenance): int
    {
        $modelClass = $this->option('model');
        $id = $this->option('id');
        $all = (bool) $this->option('all');

        if ($all) {
            foreach (MediaLibraryUsage::contentModels() as $class) {
                $count = $this->syncModelClass($class, $maintenance);
                $this->line("{$class}: {$count} record(s)");
            }

            return self::SUCCESS;
        }

        if (! is_string($modelClass) || $modelClass === '') {
            $this->error('Pass --model and --id, or --all.');

            return self::INVALID;
        }

        if (! is_numeric($id)) {
            $this->error('--id is required when --model is set.');

            return self::INVALID;
        }

        $model = $this->findModel($modelClass, (int) $id);

        if (! $model instanceof HasMedia) {
            $this->error('Model not found or does not use Spatie media.');

            return self::FAILURE;
        }

        $maintenance->maintain($model);
        $this->info('Maintenance completed for '.$modelClass.' #'.$id);

        return self::SUCCESS;
    }

    /**
     * @param  class-string<Model>  $class
     */
    private function syncModelClass(string $class, BlockContentMediaMaintenance $maintenance): int
    {
        $count = 0;
        $query = $class::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->withTrashed();
        }

        $query->orderBy('id')->chunkById(50, function ($records) use ($maintenance, &$count): void {
            foreach ($records as $record) {
                if ($record instanceof HasMedia && method_exists($record, 'getMedia')) {
                    $maintenance->maintain($record);
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * @param  class-string<Model>  $class
     */
    private function findModel(string $class, int $id): ?Model
    {
        if (! class_exists($class)) {
            return null;
        }

        $query = $class::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->withTrashed();
        }

        $model = $query->find($id);

        return $model instanceof Model ? $model : null;
    }
}
