<?php

namespace App\Domain\Moderation\Scanners;

use App\Domain\Moderation\RejectedUpload;
use App\Domain\Moderation\UploadType;
use Illuminate\Support\Facades\File;

/** Only the queue worker and the isolated renderer mount this volume. */
final class OfficeRenderer
{
    public function render(string $source, UploadType $type, string $destination, float $deadline): void
    {
        if (! in_array($type, [UploadType::Word, UploadType::Spreadsheet], true)) {
            throw new RejectedUpload('The Office renderer only accepts DOCX and XLSX.');
        }

        $directory = '/spool/'.bin2hex(random_bytes(16));
        if (! @mkdir($directory, 0770) || ! chmod($directory, 02770)) {
            throw new RejectedUpload('The isolated Office renderer is unavailable.');
        }

        try {
            $request = $directory.'/document.'.$type->value;
            if (! copy($source, $request) || ! chmod($request, 0640) || ! touch($directory.'/ready')) {
                throw new RejectedUpload('The Office file could not be staged for rendering.');
            }

            $output = $directory.'/output.pdf';
            $deadline = min($deadline, hrtime(true) / 1e9 + 45);
            while (hrtime(true) / 1e9 < $deadline) {
                clearstatcache();
                if (is_file($directory.'/failed')) {
                    throw new RejectedUpload('The Office document could not be rendered.');
                }
                if (is_file($output)) {
                    if (is_link($output) || UploadType::verify($output, 'output.pdf') !== UploadType::Pdf
                        || ! copy($output, $destination)) {
                        throw new RejectedUpload('The Office renderer produced an invalid PDF.');
                    }

                    return;
                }

                usleep(200_000);
            }

            throw new RejectedUpload('The Office rendering time limit was exceeded.');
        } finally {
            if (! is_link($directory)) {
                File::deleteDirectory($directory);
            }
        }
    }
}
