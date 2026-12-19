<?php

namespace App\Services;

use App\Models\Expense;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ReceiptStorage
{
    public static function mimeForExtension(string $extension): ?string
    {
        return match (strtolower($extension)) {
            'jpg','jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'pdf' => 'application/pdf',
            default => null,
        };
    }

    public static function matchesUpload(UploadedFile $file): bool
    {
        $mime=self::mimeForExtension($file->getClientOriginalExtension());
        if (!$mime || !$file->isValid() || $file->getMimeType() !== $mime) {
            return false;
        }
        $path=$file->getPathname();
        if ($mime === 'application/pdf') {
            return file_get_contents($path,false,null,0,5) === '%PDF-';
        }
        $info=@getimagesize($path);
        return is_array($info) && ($info['mime'] ?? null) === $mime;
    }

    /** @return array{receipt_path:string,receipt_original_name:string} */
    public function store(UploadedFile $file): array
    {
        if (!self::matchesUpload($file) || $file->getSize() > 2 * 1024 * 1024) {
            throw ValidationException::withMessages(['receipt'=>'Bukti nota harus JPG, PNG atau PDF asli dengan ukuran maksimal 2 MB.']);
        }
        $extension=strtolower($file->getClientOriginalExtension());
        $name=(string)Str::uuid().'.'.$extension;
        $path='receipts/'.$name;
        $original=basename(str_replace('\\','/',$file->getClientOriginalName()));
        $original=trim((string)preg_replace('/[\x00-\x1F\x7F]/u','',$original));
        $original=mb_substr($original ?: 'nota.'.$extension,0,200);

        try {
            $saved=Storage::disk('local')->putFileAs('receipts',$file,$name);
            if ($saved !== $path) {
                throw ValidationException::withMessages(['receipt'=>'Bukti nota gagal disimpan. Coba lagi.']);
            }
        } catch (Throwable $exception) {
            $this->cleanupUnreferenced($path);
            if ($exception instanceof ValidationException) {
                throw $exception;
            }
            report($exception);
            throw ValidationException::withMessages(['receipt'=>'Bukti nota gagal disimpan. Coba lagi.']);
        }

        return ['receipt_path'=>$path,'receipt_original_name'=>$original];
    }

    /** Only current expenses' safe, private receipt path may be streamed. */
    public function info(string $path): ?array
    {
        if (!preg_match('~\Areceipts/(?:demo/)?[A-Za-z0-9._-]+\.(?:jpe?g|png|pdf)\z~i',$path)) {
            return null;
        }
        $extension=strtolower(pathinfo($path,PATHINFO_EXTENSION));
        $expected=self::mimeForExtension($extension);
        try {
            $disk=Storage::disk('local');
            if (!$disk->exists($path) || $disk->size($path)>2*1024*1024) {
                return null;
            }
            // The configured local disk is storage/app/private. Inspect real content, not the extension alone.
            $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($disk->path($path));
            if ($mime !== $expected) {
                return null;
            }
            return ['path'=>$path,'extension'=>$extension,'mime'=>$mime];
        } catch (Throwable $exception) {
            report($exception);
            return null;
        }
    }

    /** Cleanup only a newly allocated path after a failed operation. Never delete historic receipts. */
    public function cleanupUnreferenced(string $path): void
    {
        try {
            // If DB commit status is uncertain, do not remove an existing referenced file.
            if (!Expense::where('receipt_path',$path)->exists()) {
                Storage::disk('local')->delete($path);
            }
        } catch (Throwable $exception) {
            report($exception); // Preserve the file if DB availability cannot be verified.
        }
    }
}
