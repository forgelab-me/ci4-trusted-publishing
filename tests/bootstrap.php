<?php

declare(strict_types=1);

/*
 * The tests run against the application skeleton the framework itself ships,
 * so nothing here can drift from a stock CodeIgniter install. The working
 * directory stays this package's root on purpose: that is where the bootstrap
 * looks for tests/, writable/ and — the part that matters — the composer
 * autoload map it discovers Shield's migrations through.
 */

require __DIR__ . '/../vendor/codeigniter4/framework/system/Test/bootstrap.php';
