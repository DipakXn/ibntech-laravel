<?php

namespace Tests\Unit;

use App\Models\MediaLibrary;
use App\Support\Singleton\SingletonRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SingletonRowTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_or_create_returns_the_same_row_when_called_twice(): void
    {
        MediaLibrary::query()->delete();

        $first = SingletonRow::firstOrCreate(MediaLibrary::class);
        $second = SingletonRow::firstOrCreate(MediaLibrary::class);

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(1, MediaLibrary::query()->count());
    }

    public function test_media_library_singleton_helper_returns_same_instance(): void
    {
        $first = MediaLibrary::singleton();
        $second = MediaLibrary::singleton();

        $this->assertSame($first->getKey(), $second->getKey());
    }

    public function test_first_or_create_returns_the_seeded_singleton_without_creating_another_row(): void
    {
        $existing = MediaLibrary::query()->firstOrFail();

        $row = SingletonRow::firstOrCreate(MediaLibrary::class);

        $this->assertSame($existing->getKey(), $row->getKey());
        $this->assertSame(1, MediaLibrary::query()->count());
    }
}
