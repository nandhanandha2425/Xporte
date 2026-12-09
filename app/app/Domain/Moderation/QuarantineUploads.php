<?php

namespace App\Domain\Moderation;

use App\Enums\ScanStatus;
use App\Jobs\ScanUpload;
use App\Models\Media;
use App\Models\ModerationScan;
use App\Support\Database\DatabaseContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;

final class QuarantineUploads
{
    public function __construct(private readonly DatabaseContext $context) {}

    /** The caller authorizes the upload against the owning record. */
    public function store(Model&HasMedia $owner, UploadedFile $file, string $collection): Media
    {
        $type = UploadType::verify($file->getPathname(), $file->getClientOriginalName());

        return DB::transaction(function () use ($owner, $file, $collection, $type): Media {
            /** @var Media $media */
            $media = $owner->addMedia($file)
                ->usingName('Uploaded file')
                ->usingFileName(Str::uuid().'.'.$type->value)
                ->toMediaCollection($collection, 'quarantine');

            $scan = $this->context->asSystem(fn () => ModerationScan::query()->create([
                'scannable_type' => $media->getMorphClass(),
                'scannable_id' => $media->getKey(),
                'scanner' => 'upload',
                'status' => ScanStatus::Queued,
            ]));
            ScanUpload::dispatch((int) $scan->getKey())->afterCommit();

            return $media;
        });
    }
}
