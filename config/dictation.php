<?php

return [
    'enabled' => env('DICTATION_ENABLED', true),
    'binary' => env('DICTATION_BINARY', base_path('.runtime/dictation/whisper-cli')),
    'model' => env('DICTATION_MODEL', base_path('.runtime/dictation/ggml-base.bin')),
    'ffmpeg' => env('DICTATION_FFMPEG', 'ffmpeg'),
    'ffprobe' => env('DICTATION_FFPROBE', 'ffprobe'),
    'seconds' => 60,
    'max_kilobytes' => 5120,
    'threads' => 2,
];
