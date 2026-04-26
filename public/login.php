<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

use App\Middleware\AuthMiddleware;

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (AuthMiddleware::login($username, $password)) {
        header('Location: ./index.php');
        exit;
    }

    $error = 'Invalid credentials.';
}

if (AuthMiddleware::isAuthenticated()) {
    header('Location: ./index.php');
    exit;
}

?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Customs Ingestion</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --brand-primary: #0ea5e9;
            --brand-dark: #0c1222;
        }
        body {
            background: var(--brand-dark);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', system-ui, sans-serif;
        }
        .login-card {
            background: #111827;
            border: 1px solid #1e293b;
            border-radius: 1rem;
            padding: 2.5rem;
            width: 100%;
            max-width: 420px;
            box-shadow: 0 20px 60px rgba(0,0,0,.5);
        }
        .login-card h1 {
            font-size: 1.5rem;
            font-weight: 600;
            color: #f1f5f9;
            margin-bottom: .25rem;
        }
        .login-card .subtitle {
            color: #64748b;
            font-size: .875rem;
            margin-bottom: 1.75rem;
        }
        .form-control {
            background: #0f172a;
            border-color: #1e293b;
            color: #e2e8f0;
        }
        .form-control:focus {
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 .2rem rgba(14,165,233,.25);
        }
        .btn-primary {
            background: var(--brand-primary);
            border-color: var(--brand-primary);
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <h1>AD Customs Ingestion</h1>
        <p class="subtitle">Admin Dashboard — Sign In</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <div class="mb-3">
                <label class="form-label" for="username">Username</label>
                <input type="text" class="form-control" id="username" name="username" required autofocus>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input type="password" class="form-control" id="password" name="password" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Sign In</button>
        </form>
    </div>
</body>
</html>
