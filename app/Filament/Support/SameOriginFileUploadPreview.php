<?php

namespace App\Filament\Support;

use Filament\Forms\Components\FileUpload;
use Closure;

final class SameOriginFileUploadPreview
{
    public static function callback(): Closure
    {
        return static function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
            $upload = $component->getUploadedFile($file, $storedFileNames);

            if ($upload === null) {
                return null;
            }

            // FilePond must fetch previews from the admin origin to avoid CORS with APP_URL.
            $path = parse_url($upload['url'], PHP_URL_PATH);

            return is_string($path) && str_starts_with($path, '/') ? [...$upload, 'url' => $path] : null;
        };
    }
}
