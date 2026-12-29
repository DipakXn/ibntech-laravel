<?php

namespace Tests\Unit;

use App\Filament\Support\ValidationErrorNotifier;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ValidationErrorNotifierTest extends TestCase
{
    public function test_it_formats_validation_messages_with_field_labels(): void
    {
        $exception = ValidationException::withMessages([
            'data.featured_image' => ['The file is larger than 4 MB.'],
            'data.status' => ['Publish is blocked until these files exist.'],
        ]);

        $body = ValidationErrorNotifier::formatBody($exception);

        $this->assertStringContainsString('Featured Image: The file is larger than 4 MB.', $body);
        $this->assertStringContainsString('Status: Publish is blocked until these files exist.', $body);
    }
}