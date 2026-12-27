<?php

return [
    'x_accel' => (bool) env('AUDIO_X_ACCEL', false),
    'handoff_root' => env('AUDIO_HANDOFF_ROOT', public_path('audio-handoff')),
    'handoff_uri' => env('AUDIO_HANDOFF_URI', '/audio-handoff'),
];
