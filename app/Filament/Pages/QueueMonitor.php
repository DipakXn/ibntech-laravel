<?php

namespace App\Filament\Pages;

use App\Support\Queue\DatabaseQueueMonitor;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class QueueMonitor extends Page
{
    protected static ?string $title = 'Queue monitor';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Queue monitor';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.queue-monitor';

    protected ?string $subheading = 'Track database queue backlog, failed jobs, and the active monitoring threshold.';

    protected Width|string|null $maxContentWidth = 'full';

    public string $lastUpdatedAt = '';

    public ?string $expandedFailedJobUuid = null;

    public function mount(): void
    {
        $this->markUpdated();
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdministrator() ?? false;
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->refreshAction(),
            $this->restartQueueWorkersAction(),
            $this->retryAllFailedJobsAction(),
            $this->flushFailedJobsAction(),
            $this->clearPendingJobsAction(),
        ];
    }

    protected function refreshAction(): Action
    {
        return Action::make('refresh')
            ->label('Refresh')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('primary')
            ->action(function (): void {
                $this->expandedFailedJobUuid = null;
                $this->markUpdated();
            });
    }

    protected function restartQueueWorkersAction(): Action
    {
        return Action::make('restartQueueWorkers')
            ->label('Restart workers')
            ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Restart queue workers?')
            ->modalDescription('This sets Laravel’s queue restart signal. Long-running workers finish their current job, then exit so cron or a process supervisor can start them again with fresh code. Pending jobs, failed jobs, and CMS data stay in place. This does not start or stop workers on the server by itself.')
            ->modalSubmitActionLabel('Signal restart')
            ->action(function (): void {
                try {
                    $this->monitor()->restartWorkers();
                    $this->markUpdated();

                    Notification::make()
                        ->success()
                        ->title('Queue restart signaled')
                        ->body('Workers will restart after they finish their current job.')
                        ->send();
                } catch (Throwable $exception) {
                    Log::error('Failed to signal a queue restart from the Queue Monitor.', [
                        'exception' => $exception,
                    ]);

                    Notification::make()
                        ->danger()
                        ->title('Could not signal restart')
                        ->body('Queue workers could not be signaled to restart. Please try again or check the application logs.')
                        ->send();
                }
            });
    }

    protected function retryAllFailedJobsAction(): Action
    {
        return Action::make('retryAllFailedJobs')
            ->label('Retry all failed')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading('Retry all failed jobs?')
            ->modalDescription(function (): string {
                $count = (int) $this->monitor()->snapshot()['failed_jobs_count'];

                if ($count === 0) {
                    return 'There are no failed jobs to retry.';
                }

                return 'Every failed job will be pushed back onto its original queue and removed from the failed jobs table'
                    .' ('.number_format($count).' recorded now).'
                    .' Queued jobs, sessions, cache, and CMS content are not changed.';
            })
            ->modalSubmitActionLabel('Retry all failed')
            ->disabled(fn (): bool => (int) $this->monitor()->snapshot()['failed_jobs_count'] === 0)
            ->action(function (): void {
                try {
                    $retried = $this->monitor()->retryAllFailedJobs();
                    $this->expandedFailedJobUuid = null;
                    $this->markUpdated();

                    if ($retried === 0) {
                        Notification::make()
                            ->info()
                            ->title('No failed jobs to retry')
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Failed jobs re-queued')
                        ->body(number_format($retried).' failed job(s) were pushed back onto their queues.')
                        ->send();
                } catch (Throwable $exception) {
                    Log::error('Failed to retry all failed queue jobs from the Queue Monitor.', [
                        'exception' => $exception,
                    ]);

                    Notification::make()
                        ->danger()
                        ->title('Could not retry failed jobs')
                        ->body('Failed jobs could not be retried. Please try again or check the application logs.')
                        ->send();
                }
            });
    }

    public function retryFailedJobAction(): Action
    {
        return Action::make('retryFailedJob')
            ->label('Retry')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Retry failed job?')
            ->modalDescription('This job will be pushed back onto its original queue. Laravel then removes that single failed-job record. Other jobs, sessions, cache, and CMS data are not changed.')
            ->modalSubmitActionLabel('Retry job')
            ->action(function (array $arguments): void {
                $uuid = isset($arguments['uuid']) && is_string($arguments['uuid'])
                    ? $arguments['uuid']
                    : '';

                try {
                    $this->monitor()->retryFailedJob($uuid);

                    if ($this->expandedFailedJobUuid === $uuid) {
                        $this->expandedFailedJobUuid = null;
                    }

                    $this->markUpdated();

                    Notification::make()
                        ->success()
                        ->title('Failed job re-queued')
                        ->body('The job was pushed back onto its original queue.')
                        ->send();
                } catch (Throwable $exception) {
                    Log::error('Failed to retry a queue job from the Queue Monitor.', [
                        'uuid' => $uuid,
                        'exception' => $exception,
                    ]);

                    Notification::make()
                        ->danger()
                        ->title('Could not retry job')
                        ->body('The failed job could not be retried. Please try again or check the application logs.')
                        ->send();
                }
            });
    }

    public function forgetFailedJobAction(): Action
    {
        return Action::make('forgetFailedJob')
            ->label('Delete')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Delete failed job?')
            ->modalDescription('This permanently removes the failed-job record. The job will not be retried. Other failed jobs, queued jobs, and CMS data are not changed.')
            ->modalSubmitActionLabel('Delete record')
            ->action(function (array $arguments): void {
                $uuid = isset($arguments['uuid']) && is_string($arguments['uuid'])
                    ? $arguments['uuid']
                    : '';

                try {
                    $this->monitor()->forgetFailedJob($uuid);

                    if ($this->expandedFailedJobUuid === $uuid) {
                        $this->expandedFailedJobUuid = null;
                    }

                    $this->markUpdated();

                    Notification::make()
                        ->success()
                        ->title('Failed job deleted')
                        ->body('The failed-job record was removed.')
                        ->send();
                } catch (Throwable $exception) {
                    Log::error('Failed to delete a failed queue job from the Queue Monitor.', [
                        'uuid' => $uuid,
                        'exception' => $exception,
                    ]);

                    Notification::make()
                        ->danger()
                        ->title('Could not delete job')
                        ->body('The failed job could not be deleted. Please try again or check the application logs.')
                        ->send();
                }
            });
    }

    public function flushFailedJobsAction(): Action
    {
        return Action::make('flushFailedJobs')
            ->label('Flush failed jobs')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Flush all failed jobs?')
            ->modalDescription(function (): string {
                $count = (int) $this->monitor()->snapshot()['failed_jobs_count'];

                return 'This permanently deletes every row in the failed jobs table'
                    .($count > 0 ? ' ('.number_format($count).' recorded now)' : '')
                    .'. Queued jobs, sessions, cache, and CMS content are not changed.';
            })
            ->modalSubmitActionLabel('Flush failed jobs')
            ->disabled(fn (): bool => (int) $this->monitor()->snapshot()['failed_jobs_count'] === 0)
            ->action(function (): void {
                try {
                    $this->monitor()->flushFailedJobs();
                    $this->expandedFailedJobUuid = null;
                    $this->markUpdated();

                    Notification::make()
                        ->success()
                        ->title('Failed jobs flushed')
                        ->body('All failed-job records were removed.')
                        ->send();
                } catch (Throwable $exception) {
                    Log::error('Failed to flush failed queue jobs from the Queue Monitor.', [
                        'exception' => $exception,
                    ]);

                    Notification::make()
                        ->danger()
                        ->title('Could not flush failed jobs')
                        ->body('Failed jobs could not be flushed. Please try again or check the application logs.')
                        ->send();
                }
            });
    }

    protected function clearPendingJobsAction(): Action
    {
        return Action::make('clearPendingJobs')
            ->label('Clear pending jobs')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Clear all pending queue jobs?')
            ->modalDescription(function (): string {
                $snapshot = $this->monitor()->snapshot();
                $total = (int) $snapshot['total_queued_jobs'];

                if ($total === 0) {
                    return 'There are no pending, delayed, or reserved jobs in the database queue table.';
                }

                $queueNames = $snapshot['queues']
                    ->filter(fn (array $queue): bool => (int) ($queue['total_jobs'] ?? 0) > 0)
                    ->pluck('name')
                    ->implode(', ');

                return 'This permanently deletes '.number_format($total).' queued job(s)'
                    .($queueNames !== '' ? ' on: '.$queueNames.'.' : '.')
                    .' Failed jobs, uploaded media files, and CMS content are not changed. This cannot be undone.';
            })
            ->modalSubmitActionLabel('Clear pending jobs')
            ->disabled(fn (): bool => (int) $this->monitor()->snapshot()['total_queued_jobs'] === 0)
            ->action(function (): void {
                try {
                    $cleared = $this->monitor()->clearAllPendingJobs();
                    $this->markUpdated();

                    if ($cleared === 0) {
                        Notification::make()
                            ->info()
                            ->title('No pending jobs to clear')
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Pending jobs cleared')
                        ->body(number_format($cleared).' queued job(s) were removed from all queues.')
                        ->send();
                } catch (Throwable $exception) {
                    Log::error('Failed to clear pending queue jobs from the Queue Monitor.', [
                        'exception' => $exception,
                    ]);

                    Notification::make()
                        ->danger()
                        ->title('Could not clear pending jobs')
                        ->body('Pending jobs could not be cleared. Please try again or check the application logs.')
                        ->send();
                }
            });
    }

    public function clearQueueAction(): Action
    {
        return Action::make('clearQueue')
            ->label('Clear queue')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Clear queue?')
            ->modalDescription(function (array $arguments): string {
                $queue = isset($arguments['queue']) && is_string($arguments['queue'])
                    ? trim($arguments['queue'])
                    : 'this queue';

                return 'This permanently deletes every pending, delayed, and reserved job on the '.$queue.' queue. Failed jobs, CMS content, sessions, and cache are not changed. This cannot be undone.';
            })
            ->modalSubmitActionLabel('Clear queue')
            ->action(function (array $arguments): void {
                $queue = isset($arguments['queue']) && is_string($arguments['queue'])
                    ? $arguments['queue']
                    : '';

                try {
                    $this->monitor()->clearQueue($queue);
                    $this->markUpdated();

                    Notification::make()
                        ->success()
                        ->title('Queue cleared')
                        ->body('All jobs were removed from the '.$queue.' queue.')
                        ->send();
                } catch (Throwable $exception) {
                    Log::error('Failed to clear a queue from the Queue Monitor.', [
                        'queue' => $queue,
                        'exception' => $exception,
                    ]);

                    Notification::make()
                        ->danger()
                        ->title('Could not clear queue')
                        ->body('The queue could not be cleared. Please try again or check the application logs.')
                        ->send();
                }
            });
    }

    public function toggleFailedJobException(string $uuid): void
    {
        $uuid = trim($uuid);

        if ($this->expandedFailedJobUuid === $uuid) {
            $this->expandedFailedJobUuid = null;

            return;
        }

        if (! $this->monitor()->hasFailedJob($uuid)) {
            return;
        }

        $this->expandedFailedJobUuid = $uuid;
    }

    protected function getViewData(): array
    {
        $snapshot = $this->monitor()->snapshot();

        $expandedException = $this->expandedFailedJobUuid
            ? $this->monitor()->failedJobException($this->expandedFailedJobUuid)
            : null;

        return [
            ...$snapshot,
            'expandedException' => $expandedException,
            'lastUpdatedLabel' => $this->lastUpdatedAt !== ''
                ? Carbon::parse($this->lastUpdatedAt)
                    ->timezone((string) config('app.timezone'))
                    ->format('M j, Y g:i:s A')
                : null,
        ];
    }

    protected function markUpdated(): void
    {
        $this->lastUpdatedAt = now()->toIso8601String();
    }

    protected function monitor(): DatabaseQueueMonitor
    {
        return app(DatabaseQueueMonitor::class);
    }
}