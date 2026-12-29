<?php
declare(strict_types=1);

// Creates the tables and seeds any missing sample courses and lesson files.
// Safe to re-run: existing courses, orders and progress are left untouched.
// Run: php server/setup.php

require __DIR__ . '/src/bootstrap.php';

use App\Database;

Database::migrate();
echo "Tables are ready.\n";

require __DIR__ . '/seed.php';
