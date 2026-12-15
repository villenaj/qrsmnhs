<?php

/*
| Rules the QR scanner uses to decide which slot (AM in/out, PM in/out) a scan
| fills. Times are in the app timezone (APP_TIMEZONE).
*/

return [
    // Before this time a scan is a morning scan.
    'noon' => env('ATTENDANCE_NOON', '12:00'),

    // From noon until this time, someone who checked in this morning and has
    // not checked out yet is checked out (AM out). Anyone else checks in (PM in).
    'pm_start' => env('ATTENDANCE_PM_START', '13:00'),

    // A second scan of the same person within this many minutes is ignored,
    // so holding a card in front of the camera doesn't check them out.
    'duplicate_minutes' => (int) env('ATTENDANCE_DUPLICATE_MINUTES', 5),
];
