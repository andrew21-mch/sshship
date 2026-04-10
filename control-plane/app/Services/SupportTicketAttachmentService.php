<?php

namespace App\Services;

use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupportTicketAttachmentService
{
    public const MAX_FILES = 10;

    public const MAX_KB = 10240;

    /** @var list<string> lower-case extensions without dot */
    public const ALLOWED_EXTENSIONS = [
        'pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'txt', 'log', 'csv', 'json', 'xml',
        'zip', 'gz', 'tar', '7z', 'rar', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'md', 'yml', 'yaml', 'bmp', 'svg', 'rtf', 'pem', 'crt', 'key', 'conf', 'cfg', 'ini',
    ];

    /**
     * @param  array<int, UploadedFile|null>  $files
     */
    public function storeUploadedFiles(SupportTicketMessage $message, array $files): void
    {
        $disk = Storage::disk('local');
        $count = 0;
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            if ($count >= self::MAX_FILES) {
                break;
            }
            $orig = $file->getClientOriginalName();
            $base = Str::slug(pathinfo($orig, PATHINFO_FILENAME));
            if ($base === '') {
                $base = 'file';
            }
            $ext = $file->getClientOriginalExtension();
            $filename = Str::uuid().'_'.$base.($ext !== '' ? '.'.$ext : '');
            $dir = 'support-ticket-attachments/'.$message->id;
            $relativePath = $disk->putFileAs($dir, $file, $filename);
            if ($relativePath === false) {
                continue;
            }
            SupportTicketAttachment::create([
                'support_ticket_message_id' => $message->id,
                'original_filename' => $orig,
                'disk' => 'local',
                'path' => $relativePath,
                'size_bytes' => $file->getSize(),
                'mime' => $file->getMimeType(),
            ]);
            $count++;
        }
    }

    /**
     * @param  array<int, UploadedFile|null>  $files
     */
    public function assertValidExtensions(array $files): void
    {
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension());
            if ($ext === '' || ! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                throw ValidationException::withMessages([
                    'attachments' => $ext === ''
                        ? 'Each file must have an extension.'
                        : 'Unsupported file type: .'.$ext,
                ]);
            }
        }
    }

    public static function attachmentRules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'attachments.*' => [
                'file',
                'max:'.self::MAX_KB,
            ],
        ];
    }
}
