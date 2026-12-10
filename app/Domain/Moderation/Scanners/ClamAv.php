<?php

namespace App\Domain\Moderation\Scanners;

use App\Domain\Moderation\RejectedUpload;
use App\Domain\Moderation\UploadType;

/** Streams a quarantined file over the private ClamAV connection. */
final class ClamAv
{
    /**
     * @param  int  $maxBytes  backstop for a stream that never ends; the per-format limit is enforced earlier by
     *                         UploadType::verify(). Injectable so the backstop can be exercised without moving
     *                         fifty megabytes through a test socket.
     */
    public function requireClean(string $path, int $maxBytes = UploadType::MAX_VIDEO_BYTES): void
    {
        $file = @fopen($path, 'rb');
        if ($file === false) {
            throw new RejectedUpload('The scanner could not read the file.');
        }

        $socket = @stream_socket_client(
            'tcp://'.config('marketplace.clamav.host').':'.config('marketplace.clamav.port'),
            timeout: 3,
        );
        if ($socket === false) {
            fclose($file);

            throw new RejectedUpload('The malware scan could not connect to ClamAV.');
        }

        try {
            stream_set_timeout($socket, 125);
            $this->write($socket, "zINSTREAM\0");
            $size = 0;
            while (! feof($file)) {
                $chunk = fread($file, 8192);
                if ($chunk === false) {
                    throw new RejectedUpload('The scanner could not read the file.');
                }
                if ($chunk === '') {
                    break;
                }

                $size += strlen($chunk);
                // UploadType::verify() has already enforced the per-format limit (10 MB documents, 50 MB video), so
                // this is only a backstop against a stream that never ends.
                if ($size > $maxBytes) {
                    throw new RejectedUpload('The file exceeded the size limit for its type.');
                }
                $this->write($socket, pack('N', strlen($chunk)).$chunk);
            }
            $this->write($socket, pack('N', 0));
            $reply = stream_get_line($socket, 4096, "\0");
            if ($reply === 'stream: OK' && ! stream_get_meta_data($socket)['timed_out']) {
                return;
            }
            if (is_string($reply) && str_ends_with($reply, ' FOUND')) {
                throw new RejectedUpload('ClamAV flagged this file.');
            }

            throw new RejectedUpload('ClamAV did not return a complete scan result.');
        } finally {
            fclose($socket);
            fclose($file);
        }
    }

    /** @param resource $socket */
    private function write($socket, string $record): void
    {
        while ($record !== '') {
            $written = @fwrite($socket, $record);
            if ($written === false || $written === 0) {
                throw new RejectedUpload('ClamAV did not receive the complete file.');
            }
            $record = substr($record, $written);
        }
    }
}
