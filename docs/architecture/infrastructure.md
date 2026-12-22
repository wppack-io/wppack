# Target Infrastructure

English | [日本語](../ja/architecture/infrastructure.md)

## Multi-Cloud Support (AWS / GCP / Azure)

### Design Policy

- Core interfaces (the base abstractions in Data / Substrate) are cloud-agnostic
- Provider-specific implementations are separated into Bridge packages
- Development is AWS-first and expands to GCP and Azure step by step
- It follows Symfony's Transport / Adapter patterns

### Bridge Package Naming

- `wppack/{provider}-{component}` (e.g. amazon-mailer, azure-mailer, s3-storage, sqs-messenger)
- Cloud-agnostic backends use the product name (e.g. redis-cache, memcached-cache)

### Support Status

| Feature | Core interface | AWS | GCP | Azure | Other |
|------|---------------------|-----|-----|-------|--------|
| Email | Mailer | Amazon SES (API, SMTP) | — | Azure Communication Services (API) | SendGrid (API, SMTP) |
| Cache | Cache | Amazon DynamoDB, Amazon ElastiCache (Redis/Valkey, Memcached; IAM authentication available for Redis/Valkey) | — | — | Redis/Valkey, Memcached, APCu |
| Messaging | Messenger | Amazon SQS + AWS Lambda | — | — | — |
| Scheduler | Scheduler | Amazon EventBridge | — | — | — |
| Storage | Storage | Amazon S3 | Google Cloud Storage | Azure Blob Storage | Local filesystem |
| Database | Database | Aurora MySQL / PostgreSQL (Data API), Aurora DSQL | — | — | MySQL, PostgreSQL, SQLite |
| Monitoring | Monitoring | Amazon CloudWatch | — | — | Cloudflare |

### AWS SDK

WPPack uses AsyncAWS as its AWS SDK. See [serverless.md](serverless.md) for details.

## Serverless Support

### Design Policy

- Serverless environments such as Lambda, Cloud Functions, and Azure Functions are primary targets. Dedicated support currently exists for AWS Lambda (the SQS event handler, and environment detection in Handler)
- It also works in local and server-based environments (graceful fallback)
- The services in use are switched with DSNs (`DATABASE_DSN`, `CACHE_DSN`, `STORAGE_DSN`, `MAILER_DSN`). `DATABASE_DSN` must be a constant; the others can be a constant or an environment variable

### Support Status

| Feature | Serverless (production) | Fallback (development / server-based) |
|------|---------------------|-----------------------------------|
| Asynchronous messages | SQS → Lambda (Bref) | Synchronous execution |
| Schedules | EventBridge → SQS → Lambda | WP-Cron or Action Scheduler |
| Storage | S3 (signed POST form) | Local filesystem |
| Email | SES | Default wp_mail() |

### AWS Serverless Details

See [serverless.md](serverless.md) for flow diagrams and implementation details of each service.
