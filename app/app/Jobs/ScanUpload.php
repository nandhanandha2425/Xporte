<?php

namespace App\Jobs;

use App\Domain\Moderation\ModerationPipeline;
use App\Domain\Moderation\RejectedUpload;
use App\Enums\ModerationStatus;
use App\Enums\ScanStatus;
use App\Models\Media;
use App\Models\ModerationScan;
use App\Support\Database\DatabaseContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class ScanUpload implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public int $timeout = 290;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $scanId) {}

    public function uniqueId(): string
    {
        return (string) $this->scanId;
    }

    public function handle(ModerationPipeline $pipeline): void
    {
        $scan = ModerationScan::query()->find($this->scanId);
        if ($scan === null || in_array($scan->status, [ScanStatus::Completed, ScanStatus::Failed], true)) {
            return;
        }

        $media = $scan->scannable;
        if (! $media instanceof Media || $media->disk !== 'quarantine') {
            $scan->update(['status' => ScanStatus::Failed, 'outcome' => 'rejected', 'error' => 'The quarantined upload is missing.', 'finished_at' => now()]);

            return;
        }

        $scan->update(['status' => ScanStatus::Running, 'started_at' => now()]);
        $quarantine = Storage::disk('quarantine');
        $source = $media->getPathRelativeToRoot();
        $directory = sys_get_temp_dir().'/marketplace-scan-'.bin2hex(random_bytes(16));
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Could not create a private scan workspace.');
        }

        try {
            $result = $pipeline->scan($quarantine->path($source), $media->file_name, $directory);
            $status = $result['findings'] === [] ? ModerationStatus::Clean : ModerationStatus::Flagged;
            $fileName = $media->uuid.'.'.$result['extension'];
            $target = dirname($source).'/'.$fileName;
            $stream = fopen($result['path'], 'rb');
            if ($stream === false) {
                throw new RuntimeException('The checked file could not be read.');
            }
            try {
                if (! Storage::disk('local')->put($target, $stream)) {
                    throw new RuntimeException('The checked file could not be saved.');
                }
            } finally {
                fclose($stream);
            }

            DB::transaction(function () use ($scan, $media, $result, $status, $fileName): void {
                $media->forceFill([
                    'disk' => 'local',
                    'conversions_disk' => 'local',
                    'file_name' => $fileName,
                    'mime_type' => File::mimeType($result['path']),
                    'size' => filesize($result['path']),
                    'moderation_status' => $status,
                ])->saveQuietly(); // The checked file is already on its destination disk.
                $scan->update([
                    'status' => ScanStatus::Completed,
                    'outcome' => $status->value,
                    'findings' => $result['findings'],
                    'finished_at' => now(),
                ]);
            });
            $quarantine->delete($source);
        } catch (RejectedUpload $exception) {
            $this->reject($scan, $media, $exception->getMessage());
            $quarantine->delete($source);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function failed(): void
    {
        app(DatabaseContext::class)->asSystem(function (): void {
            $scan = ModerationScan::query()->find($this->scanId);
            if ($scan === null || $scan->status === ScanStatus::Completed || $scan->status === ScanStatus::Failed) {
                return;
            }

            $media = $scan->scannable;
            $this->reject($scan, $media instanceof Media ? $media : null, 'The file scan could not complete.');
            if ($media instanceof Media && $media->disk === 'quarantine') {
                Storage::disk('quarantine')->delete($media->getPathRelativeToRoot());
            }
        });
    }

    private function reject(ModerationScan $scan, ?Media $media, string $reason): void
    {
        DB::transaction(function () use ($scan, $media, $reason): void {
            $media?->forceFill(['moderation_status' => ModerationStatus::Rejected])->save();
            $scan->update(['status' => ScanStatus::Failed, 'outcome' => 'rejected', 'error' => $reason, 'finished_at' => now()]);
        });
    }
}
