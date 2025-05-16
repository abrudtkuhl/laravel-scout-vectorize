<?php

/*
|--------------------------------------------------------------------------
| Register The Auto Loader
|--------------------------------------------------------------------------
|
| Composer provides a convenient, automatically generated class loader for
| this application. We just need to utilize it! We'll simply require it
| into the script here so we don't need to manually load our classes.
|
*/

require dirname(__DIR__).'/vendor/autoload.php';

/*
|--------------------------------------------------------------------------
| Set Up Testing Environment
|--------------------------------------------------------------------------
|
| This file serves as a bootstrap for running the package's tests.
|
*/

// Ensure Pest functions are available
if (!function_exists('test')) {
    function test() {
        // This will be defined by Pest
    }
}

if (!function_exists('expect')) {
    function expect() {
        // This will be defined by Pest
    }
}

if (!function_exists('uses')) {
    function uses() {
        // This will be defined by Pest
    }
} 