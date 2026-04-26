<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

use App\Middleware\AuthMiddleware;

AuthMiddleware::logout();
header('Location: ./login.php');
exit;
