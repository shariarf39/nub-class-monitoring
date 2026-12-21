<?php

// Optional parts of the app, switched on per deployment in .env.
return [
    // Teacher-wise load report (contact hours per faculty member). Hidden unless switched on.
    'teacher_load' => (bool) env('FEATURE_TEACHER_LOAD', false),
];
