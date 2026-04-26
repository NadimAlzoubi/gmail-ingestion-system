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

$id    = (int) ($_GET['id'] ?? 0);
$email = $repo->findById($id);

if ($email === null) {
    http_response_code(404);
    echo 'Record not found.';
    exit;
}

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

function formatBytes(int $bytes): string {
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
    return round($bytes / 1048576, 2) . ' MB';
}

?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email #<?= $id ?> — Customs Ingestion</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root { --brand-primary: #0ea5e9; --brand-dark: #0c1222; --surface: #111827; --surface-2: #1e293b; --text-muted: #64748b; }
        body { background: var(--brand-dark); font-family: 'Segoe UI', system-ui, sans-serif; color: #e2e8f0; }
        .topbar { background: var(--surface); border-bottom: 1px solid var(--surface-2); padding: .75rem 1.5rem; display: flex; align-items: center; gap: 1rem; }
        .topbar h1 { font-size: 1.125rem; font-weight: 600; margin: 0; }
        .detail-card { background: var(--surface); border: 1px solid var(--surface-2); border-radius: .75rem; padding: 1.5rem; margin-bottom: 1.25rem; }
        .detail-card h2 { font-size: 1rem; font-weight: 600; margin-bottom: 1rem; color: var(--brand-primary); }
        .field-row { display: flex; gap: 1rem; padding: .5rem 0; border-bottom: 1px solid var(--surface-2); }
        .field-row:last-child { border-bottom: none; }
        .field-label { width: 140px; flex-shrink: 0; color: var(--text-muted); font-size: .85rem; }
        .field-value { flex: 1; word-break: break-word; }
        .body-preview { background: #0f172a; border: 1px solid var(--surface-2); border-radius: .5rem; padding: 1rem; max-height: 400px; overflow-y: auto; white-space: pre-wrap; font-size: .85rem; color: #cbd5e1; }
        .att-item { display: flex; align-items: center; gap: .75rem; padding: .6rem 0; border-bottom: 1px solid var(--surface-2); }
        .att-item:last-child { border-bottom: none; }
        a { color: var(--brand-primary); }
    </style>
</head>
<body>

<div class="topbar">
    <a href="./index.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
    <h1>Email #<?= $id ?></h1>
    <div class="ms-auto"><?= statusBadge($email['status']) ?></div>
</div>

<div class="container-fluid px-4 py-4" style="max-width: 960px; margin: 0 auto;">

    <!-- Metadata -->
    <div class="detail-card">
        <h2><i class="bi bi-envelope-open me-2"></i>Email Details</h2>
        <div class="field-row"><div class="field-label">Gmail ID</div><div class="field-value"><code><?= esc($email['gmail_message_id']) ?></code></div></div>
        <div class="field-row"><div class="field-label">Sender</div><div class="field-value"><?= esc($email['sender']) ?></div></div>
        <div class="field-row"><div class="field-label">Subject</div><div class="field-value"><?= esc($email['subject']) ?></div></div>
        <div class="field-row"><div class="field-label">Received</div><div class="field-value"><?= esc($email['received_at'] ?? '—') ?></div></div>
        <div class="field-row"><div class="field-label">Processed</div><div class="field-value"><?= esc($email['processed_at']) ?></div></div>
    </div>

    <!-- Extracted Fields -->
    <div class="detail-card">
        <h2><i class="bi bi-clipboard-data me-2"></i>Extracted Data</h2>
        <div class="field-row"><div class="field-label">Request ID</div><div class="field-value"><code><?= esc($email['request_id'] ?? '—') ?></code></div></div>
        <div class="field-row"><div class="field-label">Job Number</div><div class="field-value"><code><?= esc($email['job_number'] ?? '—') ?></code></div></div>
        <div class="field-row"><div class="field-label">Agent</div><div class="field-value"><?= esc($email['agent_name'] ?? '—') ?></div></div>
        <div class="field-row"><div class="field-label">Importer</div><div class="field-value"><?= esc($email['importer_name'] ?? '—') ?></div></div>
        <div class="field-row"><div class="field-label">Consignee</div><div class="field-value"><?= esc($email['consignee'] ?? '—') ?></div></div>
        <div class="field-row"><div class="field-label">Shipper</div><div class="field-value"><?= esc($email['shipper'] ?? '—') ?></div></div>

        <?php if (!empty($email['error_message'])): ?>
        <div class="field-row"><div class="field-label">Error</div><div class="field-value text-danger"><?= esc($email['error_message']) ?></div></div>
        <?php endif; ?>
    </div>

    <!-- Attachments -->
    <?php if (!empty($email['attachments'])): ?>
    <div class="detail-card">
        <h2><i class="bi bi-paperclip me-2"></i>Attachments (<?= count($email['attachments']) ?>)</h2>
        <?php foreach ($email['attachments'] as $att): ?>
        <div class="att-item">
            <i class="bi bi-file-earmark fs-5 text-muted"></i>
            <div class="flex-grow-1">
                <div><?= esc($att['file_name']) ?></div>
                <div class="small text-muted"><?= esc($att['mime_type']) ?> — <?= formatBytes((int) $att['file_size']) ?></div>
            </div>
            <a href="<?= esc($att['azure_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-cloud-download me-1"></i>Open
            </a>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Body preview -->
    <div class="detail-card">
        <h2><i class="bi bi-body-text me-2"></i>Email Body</h2>
        <div class="body-preview"><?= esc($email['body'] ?? '(empty)') ?></div>
    </div>

</div>

</body>
</html>
