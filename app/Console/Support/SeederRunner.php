<?php

declare(strict_types=1);

namespace App\Console\Support;

use App\Console\Seeders\UserSeeder;
use App\Foundation\Database;

final readonly class SeederRunner
{
    public function __construct(
        private Database $database,
    ) {}

    public function run(): void
    {
        (new UserSeeder($this->database))->run();
    }
}