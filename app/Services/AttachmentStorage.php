<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class AttachmentStorage
{
    /**
     * Lưu tệp vào thư mục riêng của đơn: uploads/attachments/{module}/{code}-{ten-nguoi-gui}/
     */
    public function store(UploadedFile $file, string $module, string $code, User $owner): string
    {
        $ownerSlug = Str::slug($owner->name) ?: 'user-'.$owner->id;
        $directory = public_path("uploads/attachments/{$module}/{$code}-{$ownerSlug}");

        File::ensureDirectoryExists($directory);

        $filename = now()->format('YmdHis').'_'.Str::random(8).'.'.$file->getClientOriginalExtension();
        $file->move($directory, $filename);

        return "uploads/attachments/{$module}/{$code}-{$ownerSlug}/{$filename}";
    }
}
