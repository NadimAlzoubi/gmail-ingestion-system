# AD Customs — Gmail-to-Azure Ingestion System

Automated system that monitors Gmail for emails from `adcustoms.gov.ae`, extracts structured customs data via regex, uploads attachments to Azure Blob Storage, and provides an admin dashboard for record management.

---

## Architecture

```
┌──────────────┐     ┌───────────────┐     ┌──────────────┐
│  Gmail API   │────▶│  Worker (CLI) │────▶│  MySQL 8.0   │
│  (OAuth2)    │     │  bin/worker   │     │  emails +    │
└──────────────┘     │               │     │  attachments │
                     │  ParserSvc    │     └──────────────┘
                     │  AzureSvc     │
                     │  GmailSvc     │──────▶ Azure Blob
                     └───────────────┘       Storage
                            ▲
                            │ cron (*/5)
                     ┌──────┴────────┐
                     │ Admin Dashboard│
                     │ public/       │
                     └───────────────┘
```

## Directory Structure

```
├── bin/
│   └── worker.php              # Cron-triggered ingestion worker
├── config/
│   ├── bootstrap.php           # Autoloader + env + timezone
│   └── database.php            # PDO connection factory
├── public/                     # Web root (point Apache/Nginx here)
│   ├── .htaccess
│   ├── index.php               # Dashboard — datatable + filters
│   ├── detail.php              # Single email detail view
│   ├── login.php               # Session-based auth
│   └── logout.php
├── scripts/
│   └── schema.sql              # MySQL migration
├── src/
│   ├── Middleware/
│   │   └── AuthMiddleware.php  # Session auth + IP whitelist
│   ├── Repository/
│   │   └── EmailRepository.php # PDO data-access layer
│   └── Service/
│       ├── AzureBlobService.php
│       ├── GmailService.php
│       ├── LoggerFactory.php
│       └── ParserService.php
├── logs/                       # Rotating daily logs
├── composer.json
├── .env.example
└── .gitignore
```

## Prerequisites

- PHP 8.2+ with extensions: `curl`, `mbstring`, `openssl`, `pdo_mysql`, `json`
- MySQL 8.0+
- Composer 2.x
- A Google Cloud project with Gmail API enabled
- An Azure Storage account

## Installation

### 1. Clone & install dependencies

```bash
git clone <repo-url> customs-ingestion
cd customs-ingestion
composer install --no-dev --optimize-autoloader
```

### 2. Configure environment

```bash
cp .env.example .env
# Edit .env with your credentials
```

Generate the admin password hash:
```bash
php -r "echo password_hash('YourSecurePassword', PASSWORD_BCRYPT) . PHP_EOL;"
```

Paste the output into `ADMIN_PASSWORD_HASH` in `.env`.

### 3. Create the database

```bash
mysql -u root -p < scripts/schema.sql
```

### 4. Set up Gmail OAuth2

1. Go to [Google Cloud Console](https://console.cloud.google.com/)
2. Enable the **Gmail API**
3. Create OAuth 2.0 credentials (Web app type)
4. Use the OAuth playground or a one-time script to obtain a **refresh token** with the `gmail.readonly` scope
5. Add `GMAIL_CLIENT_ID`, `GMAIL_CLIENT_SECRET`, and `GMAIL_REFRESH_TOKEN` to `.env`

### 5. Configure Azure Blob Storage

1. Create a Storage Account in Azure Portal
2. Copy the **Connection String** from Access Keys
3. Add it to `AZURE_STORAGE_CONNECTION_STRING` in `.env`
4. The container is created automatically on first run

### 6. Set up the cron job

```bash
# Run the worker every 5 minutes
*/5 * * * * /usr/bin/php /path/to/customs-ingestion/bin/worker.php >> /dev/null 2>&1
```

### 7. Configure the web server

Point your web server's document root to the `public/` directory.

**Apache** — ensure `mod_rewrite` is enabled; the `.htaccess` file handles routing.

**Nginx** example:
```nginx
server {
    listen 80;
    server_name customs.example.com;
    root /var/www/customs-ingestion/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

## Dashboard

Access the dashboard at `https://your-domain.com/`. Features:

- **Stats cards** — total emails, today's count, success/partial/failed breakdown, attachment count
- **Searchable datatable** — filter by Request ID, Job Number, date range, or status
- **Detail view** — full extracted data, email body preview, and direct links to Azure-hosted attachments
- **Session-based auth** with optional IP whitelisting

## Data Extraction Patterns

The `ParserService` extracts these fields from email bodies:

| Field         | Example Pattern              |
|---------------|------------------------------|
| Request ID    | `REQ_12345`, `REQ-67890`     |
| Job Number    | `Job No: ABC-123/456`        |
| Agent         | `Agent: Dubai Clearing LLC`  |
| Importer      | `Importer Name: ACME Corp`   |
| Consignee     | `Consignee: Global Trade FZ` |
| Shipper       | `Shipper: Shanghai Exports`  |

Patterns are configurable in `ParserService::PATTERNS`. Each field supports multiple regex alternatives tried in order.

## Logging

Logs are written to `logs/` with daily rotation (30-day retention). Set `LOG_LEVEL` in `.env` to control verbosity (`debug`, `info`, `warning`, `error`).

Enable `APP_DEBUG=true` to additionally stream logs to stderr.

## Security Considerations

- All database queries use prepared statements (no SQL injection)
- Dashboard uses `httpOnly`, `secure`, and `SameSite=Strict` session cookies
- HTML output is escaped with `htmlspecialchars`
- Optional IP whitelisting via `ALLOWED_IPS`
- Credentials stored in `.env` (never committed to version control)
- Attachment uploads use streams to prevent memory exhaustion

## License

Proprietary — internal use only.
