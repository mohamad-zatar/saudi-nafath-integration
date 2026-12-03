<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Tests\Laravel\TestCase;

// Laravel-bridge tests boot Testbench; Core tests run as plain unit tests.
uses(TestCase::class)->in('Laravel');

require_once __DIR__.'/Support/DriverTestSupport.php';
