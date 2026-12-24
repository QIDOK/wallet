<?php

declare(strict_types=1);

namespace Wallet\Persistence;

use PDO;

interface Migration
{
    public function up(PDO $pdo): void;

    public function down(PDO $pdo): void;
}
