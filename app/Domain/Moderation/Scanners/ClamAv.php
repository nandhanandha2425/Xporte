<?php

namespace App\Domain\Moderation\Scanners;

use App\Domain\Moderation\RejectedUpload;
use App\Domain\Moderation\UploadType;

/** Streams a quarantined file over the private ClamAV connection. */
final class ClamAv
{
    public function requireClean(string $path): void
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
                if ($size > UploadType::MAX_BYTES) {
                    throw new RejectedUpload('Files must be no larger than 10 MB.');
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
