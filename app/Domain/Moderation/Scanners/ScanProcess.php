<?php

namespace App\Domain\Moderation\Scanners;

use App\Domain\Moderation\RejectedUpload;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

final class ScanProcess
{
    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $environment
     * @return array{status: int, output: string}
     */
    public function run(array $command, float $deadline, int $maxOutput = 1_048_576, array $environment = []): array
    {
        $remaining = $deadline - hrtime(true) / 1e9;
        if ($remaining <= 0) {
            throw new RejectedUpload('The document scan exceeded its time limit.');
        }

        $process = new Process($command, env: $environment, timeout: min($remaining, 15));
        $process->disableOutput();
        $output = '';
        $total = 0;
        $overflow = false;
        try {
            $status = $process->run(function (string $type, string $chunk) use (&$output, &$total, &$overflow, $maxOutput): void {
                if ($overflow) {
                    return;
                }
                $total += strlen($chunk);
                if ($total > $maxOutput) {
                    $overflow = true;
                    throw new RejectedUpload('A scanner exceeded its output limit.');
                }
                if ($type === Process::OUT) {
                    $output .= $chunk;
                }
            });
        } catch (ExceptionInterface) {
            throw new RejectedUpload('A required scanner timed out or failed to run.');
        } finally {
            $process->stop(0);
        }

        return ['status' => $status, 'output' => $output];
    }
}
