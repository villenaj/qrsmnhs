<?php

/*
| Only the scanner app uses API tokens. Browser sessions are never accepted on
| the API, so a signed-in admin's browser can't be used to post scans.
*/
return [
    'stateful' => [],
    'guard' => [],
    'expiration' => null,
    'token_prefix' => '',
    'middleware' => [],
];
