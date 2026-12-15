<?php

namespace App\Rules;

use App\Support\MediaLibrary\MediaLibraryFileValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ValidMediaLibraryUpload implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        if (! $value instanceof UploadedFile && ! $value instanceof TemporaryUploadedFile) {
            $fail('Choose a JPG, PNG, GIF, WebP, or PDF file.');

            return;
        }

        $path = $value->getRealPath();
        $mime = strtolower((string) $value->getMimeType());

        if (is_string($path) && is_file($path)) {
            $detected = mime_content_type($path);

            if (is_string($detected) && $detected !== '' && $detected !== 'application/octet-stream') {
                $mime = strtolower($detected);
            }
        }

        $message = MediaLibraryFileValidator::rejectionMessage(
            originalName: $value->getClientOriginalName(),
            extension: (string) $value->getClientOriginalExtension(),
            mime: $mime,
            bytes: (int) $value->getSize(),
            path: is_string($path) ? $path : null,
        );

        if ($message !== null) {
            $fail($message);
        }
    }
}
