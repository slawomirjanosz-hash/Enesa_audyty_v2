<?php

namespace App\Services;

use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class DictationTranscriber
{
    public function available(): bool
    {
        return config('dictation.enabled') && is_executable(config('dictation.binary')) && is_file(config('dictation.model'));
    }

    public function directory(string $id): string
    {
        if (! Str::isUuid($id)) {
            throw new \RuntimeException('INVALID_RECORDING');
        }

        return storage_path('app/private/dictation/'.$id);
    }

    public function cleanup(string $id): void
    {
        $path = $this->directory($id);
        foreach (['input.audio', 'recording.wav', 'result.txt'] as $name) {
            if (is_file($path.'/'.$name)) {
                @unlink($path.'/'.$name);
            }
        }
        if (is_dir($path)) {
            @rmdir($path);
        }
    }

    public function transcribe(string $id, string $binary): string
    {
        if (! $this->available()) {
            throw new \RuntimeException('ENGINE_UNAVAILABLE');
        }
        $dir = $this->directory($id);
        if (! is_dir($dir) && ! mkdir($dir, 0700, true)) {
            throw new \RuntimeException('TEMP_UNAVAILABLE');
        }
        try {
            file_put_contents($dir.'/input.audio', $binary);
            chmod($dir.'/input.audio', 0600);
            $formats = 'matroska,webm,mov,mp4,m4a,3gp,3g2,mj2,ogg,wav,mp3,flac,aac';
            $this->run([config('dictation.ffmpeg'), '-nostdin', '-v', 'error', '-protocol_whitelist', 'file,pipe',
                '-format_whitelist', $formats, '-i', $dir.'/input.audio', '-map', '0:a:0', '-vn', '-t', '61',
                '-ar', '16000', '-ac', '1', '-c:a', 'pcm_s16le', '-y', $dir.'/recording.wav'], 30);
            $duration = $this->run([config('dictation.ffprobe'), '-v', 'error', '-show_entries', 'format=duration',
                '-of', 'default=noprint_wrappers=1:nokey=1', $dir.'/recording.wav'], 10);
            if (! is_numeric(trim($duration)) || (float) $duration < 0.3 || (float) $duration > 60.5) {
                throw new \RuntimeException('RECORDING_DURATION');
            }
            $this->run([config('dictation.binary'), '-m', config('dictation.model'), '-f', $dir.'/recording.wav', '-l', 'pl',
                '-t', (string) config('dictation.threads'), '-otxt', '-of', $dir.'/result', '-nt', '-np', '-ng'], 120);
            $text = trim((string) file_get_contents($dir.'/result.txt'));
            if ($text === '' || ! mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > 20000) {
                throw new \RuntimeException('NO_SPEECH');
            }

            return $text;
        } finally {
            $this->cleanup($id);
        }
    }

    private function run(array $arguments, int $timeout): string
    {
        $process = new Process($arguments);
        $process->setTimeout($timeout);
        $process->mustRun();

        return $process->getOutput();
    }
}
