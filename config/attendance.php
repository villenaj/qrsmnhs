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

    /*
    | Office hours, used on the DTR to work out late arrivals, undertime and
    | absences.
    */
    'schedule' => [
        'am_in' => env('ATTENDANCE_AM_IN', '08:00'),
        'am_out' => env('ATTENDANCE_AM_OUT', '12:00'),
        'pm_in' => env('ATTENDANCE_PM_IN', '13:00'),
        'pm_out' => env('ATTENDANCE_PM_OUT', '17:00'),
    ],

    // Working days: 1 = Monday ... 7 = Sunday.
    /*
    | For the office hours: arrivals up to this many minutes late aren't counted
    | as late, and an optional latest time in for flexible hours (e.g. 09:00).
    | Other schedules set their own on the Schedules page.
    */
    'grace_minutes' => (int) env('ATTENDANCE_GRACE_MINUTES', 0),

    'flex_until' => env('ATTENDANCE_FLEX_UNTIL'),

    'workdays' => array_map('intval', explode(',', env('ATTENDANCE_WORKDAYS', '1,2,3,4,5'))),

    // Dates (YYYY-MM-DD, comma-separated) that are not working days, such as
    // holidays and class suspensions, so they aren't counted as absences.
    // Learners: a first gate scan after this time counts as late (tardy on SF2).
    'learner_start' => env('LEARNER_CLASS_START', '07:30'),

    'holidays' => array_filter(array_map('trim', explode(',', env('ATTENDANCE_HOLIDAYS', '')))),
];
