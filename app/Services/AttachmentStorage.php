<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class AttachmentStorage
{
    public static function root(): string
    {
        return rtrim((string) config('filesystems.uploads_root', public_path('uploads')), '/\\');
    }

    /**
     * Đổi đường dẫn tương đối "uploads/..." sang đường dẫn tuyệt đối trong thư mục gốc hiện hành.
     */
    public static function path(string $relative): string
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');

        if (str_starts_with($relative, 'uploads/')) {
            $relative = substr($relative, strlen('uploads/'));
        }

        return self::root().'/'.$relative;
    }

    /**
     * Lưu tệp vào thư mục riêng của đơn: uploads/attachments/{module}/{code}-{ten-nguoi-gui}/
     */
    public function store(UploadedFile $file, string $module, string $code, User $owner): string
    {
        $ownerSlug = Str::slug($owner->name) ?: 'user-'.$owner->id;
        $directory = self::path("uploads/attachments/{$module}/{$code}-{$ownerSlug}");

        File::ensureDirectoryExists($directory);

        $filename = now()->format('YmdHis').'_'.Str::random(8).'.'.$file->getClientOriginalExtension();
        $file->move($directory, $filename);

        return "uploads/attachments/{$module}/{$code}-{$ownerSlug}/{$filename}";
    }
}
