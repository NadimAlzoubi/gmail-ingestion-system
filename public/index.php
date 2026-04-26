<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

use App\Middleware\AuthMiddleware;
use App\Repository\EmailRepository;
use App\Service\LoggerFactory;

AuthMiddleware::requireAuth();

$logger = LoggerFactory::create('dashboard');
$pdo    = (require __DIR__ . '/../config/database.php')->getConnection();
$repo   = new EmailRepository($pdo, $logger);

// ─── Filters ────────────────────────────────────────────────
$requestId = trim($_GET['request_id'] ?? '');
$jobNumber = trim($_GET['job_number'] ?? '');
$dateFrom  = trim($_GET['date_from']  ?? '');
$dateTo    = trim($_GET['date_to']    ?? '');
$status    = trim($_GET['status']     ?? '');
$page      = max(1, (int) ($_GET['page'] ?? 1));
$perPage   = 25;

$result = $repo->search($requestId ?: null, $jobNumber ?: null, $dateFrom ?: null, $dateTo ?: null, $status ?: null, $page, $perPage);
$rows   = $result['rows'];
$total  = $result['total'];
$pages  = (int) ceil($total / $perPage);

$stats = $repo->getStats();

// ─── Helper ─────────────────────────────────────────────────
function esc(mixed $v): string {
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function statusBadge(string $s): string {
    return match ($s) {
        'success' => '<span class="badge bg-success">Success</span>',
        'partial' => '<span class="badge bg-warning text-dark">Partial</span>',
        'failed'  => '<span class="badge bg-danger">Failed</span>',
        default   => '<span class="badge bg-secondary">' . esc($s) . '</span>',
    };
}

function queryString(array $overrides = []): string {
    $params = array_merge($_GET, $overrides);
    return http_build_query(array_filter($params, fn($v) => $v !== '' && $v !== null));
}

?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Customs Ingestion</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --brand-primary: #0ea5e9;
            --brand-dark: #0c1222;
            --surface: #111827;
            --surface-2: #1e293b;
            --text-muted: #64748b;
        }
        body {
            background: var(--brand-dark);
            font-family: 'Segoe UI', system-ui, sans-serif;
            color: #e2e8f0;
        }
        .topbar {
            background: var(--surface);
            border-bottom: 1px solid var(--surface-2);
            padding: .75rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .topbar h1 { font-size: 1.125rem; font-weight: 600; margin: 0; }
        .stat-card {
            background: var(--surface);
            border: 1px solid var(--surface-2);
            border-radius: .75rem;
            padding: 1.25rem;
        }
        .stat-card .label { font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); }
        .stat-card .value { font-size: 1.75rem; font-weight: 700; }
        .filter-bar {
            background: var(--surface);
            border: 1px solid var(--surface-2);
            border-radius: .75rem;
            padding: 1rem 1.25rem;
        }
        .table { --bs-table-bg: transparent; }
        .table thead th {
            background: var(--surface);
            border-color: var(--surface-2);
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: var(--text-muted);
            white-space: nowrap;
        }
        .table tbody td { border-color: var(--surface-2); vertical-align: middle; }
        .table tbody tr:hover { background: rgba(14,165,233,.04); }
        .form-control, .form-select {
            background: #0f172a; border-color: var(--surface-2); color: #e2e8f0;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--brand-primary); box-shadow: 0 0 0 .2rem rgba(14,165,233,.2);
        }
        .btn-outline-primary { border-color: var(--brand-primary); color: var(--brand-primary); }
        .pagination .page-link { background: var(--surface); border-color: var(--surface-2); color: #e2e8f0; }
        .pagination .page-item.active .page-link { background: var(--brand-primary); border-color: var(--brand-primary); }
        a { color: var(--brand-primary); }
        .truncate { max-width: 180px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    </style>
</head>
<body>

<!-- Top bar -->
<div class="topbar">
    <h1><i class="bi bi-inbox-fill me-2"></i>Customs Ingestion Dashboard</h1>
    <div>
        <a href="./logout.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-box-arrow-right me-1"></i>Sign Out</a>
    </div>
</div>

<div class="container-fluid px-4 py-4">

    <!-- Stats row -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3 col-xl-2">
            <div class="stat-card">
                <div class="label">Total Emails</div>
                <div class="value"><?= number_format($stats['total']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="stat-card">
                <div class="label">Today</div>
                <div class="value text-info"><?= number_format($stats['today']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="stat-card">
                <div class="label">Success</div>
                <div class="value text-success"><?= number_format($stats['success']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="stat-card">
                <div class="label">Partial</div>
                <div class="value text-warning"><?= number_format($stats['partial']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="stat-card">
                <div class="label">Failed</div>
                <div class="value text-danger"><?= number_format($stats['failed']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="stat-card">
                <div class="label">Attachments</div>
                <div class="value"><?= number_format($stats['total_attachments']) ?></div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="filter-bar mb-4">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small">Request ID</label>
                <input type="text" class="form-control form-control-sm" name="request_id" value="<?= esc($requestId) ?>" placeholder="REQ_...">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Job Number</label>
                <input type="text" class="form-control form-control-sm" name="job_number" value="<?= esc($jobNumber) ?>" placeholder="JOB-...">
            </div>
            <div class="col-md-2">
                <label class="form-label small">From Date</label>
                <input type="date" class="form-control form-control-sm" name="date_from" value="<?= esc($dateFrom) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">To Date</label>
                <input type="date" class="form-control form-control-sm" name="date_to" value="<?= esc($dateTo) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Status</label>
                <select class="form-select form-select-sm" name="status">
                    <option value="">All</option>
                    <option value="success" <?= $status === 'success' ? 'selected' : '' ?>>Success</option>
                    <option value="partial" <?= $status === 'partial' ? 'selected' : '' ?>>Partial</option>
                    <option value="failed" <?= $status === 'failed' ? 'selected' : '' ?>>Failed</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary flex-grow-1"><i class="bi bi-search me-1"></i>Filter</button>
                <a href="./index.php" class="btn btn-sm btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>

    <!-- Data table -->
    <div class="table-responsive">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Request ID</th>
                    <th>Job Number</th>
                    <th>Subject</th>
                    <th>Importer</th>
                    <th>Consignee</th>
                    <th>Attachments</th>
                    <th>Status</th>
                    <th>Received</th>
                    <th>Processed</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">No records found.</td></tr>
                <?php endif; ?>

                <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="text-muted"><?= (int) $row['id'] ?></td>
                    <td><code><?= esc($row['request_id'] ?? '—') ?></code></td>
                    <td><code><?= esc($row['job_number'] ?? '—') ?></code></td>
                    <td class="truncate" title="<?= esc($row['subject']) ?>"><?= esc($row['subject'] ?? '—') ?></td>
                    <td class="truncate"><?= esc($row['importer_name'] ?? '—') ?></td>
                    <td class="truncate"><?= esc($row['consignee'] ?? '—') ?></td>
                    <td class="text-center">
                        <?php if ((int) ($row['attachment_count'] ?? 0) > 0): ?>
                            <span class="badge bg-info"><?= (int) $row['attachment_count'] ?></span>
                        <?php else: ?>
                            <span class="text-muted">0</span>
                        <?php endif; ?>
                    </td>
                    <td><?= statusBadge($row['status']) ?></td>
                    <td class="text-muted small"><?= esc(substr($row['received_at'] ?? '', 0, 16)) ?></td>
                    <td class="text-muted small"><?= esc(substr($row['processed_at'] ?? '', 0, 16)) ?></td>
                    <td>
                        <a href="./detail.php?id=<?= (int) $row['id'] ?>" class="btn btn-sm btn-outline-primary py-0 px-2">
                            <i class="bi bi-eye"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($pages > 1): ?>
    <nav>
        <ul class="pagination pagination-sm justify-content-center">
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="?<?= queryString(['page' => $page - 1]) ?>">Prev</a>
            </li>
            <?php for ($p = max(1, $page - 3); $p <= min($pages, $page + 3); $p++): ?>
                <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                    <a class="page-link" href="?<?= queryString(['page' => $p]) ?>"><?= $p ?></a>
                </li>
            <?php endfor; ?>
            <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
                <a class="page-link" href="?<?= queryString(['page' => $page + 1]) ?>">Next</a>
            </li>
        </ul>
    </nav>
    <?php endif; ?>

    <p class="text-muted small text-center mt-2"><?= number_format($total) ?> record(s) — Page <?= $page ?> of <?= max(1, $pages) ?></p>
</div>

</body>
</html>
