<?php

/*
 * The environment testing is reserved for PHPUnit testing. It has special
 * conditions built into the framework at various places to assist with that.
 */

error_reporting(
    (! empty($_SERVER['CODEIGNITER_SCREAM_DEPRECATIONS']))
        ? E_ALL
        : (E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED)
);
ini_set('display_errors', '1');

defined('SHOW_DEBUG_BACKTRACE') || define('SHOW_DEBUG_BACKTRACE', true);
defined('CI_DEBUG') || define('CI_DEBUG', true);
