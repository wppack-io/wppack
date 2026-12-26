# Supported Infrastructure

English | [日本語](../ja/architecture/infrastructure.md)

The cloud services that WPPack supports, and how it runs in serverless environments.

## Supported services

| Feature | Component | AWS | Google Cloud | Azure | Other |
|---|---|---|---|---|---|
| Email | Mailer | Amazon SES (API, SMTP) | — | Azure Communication Services (API) | SendGrid (API, SMTP) |
| Cache | Cache | Amazon DynamoDB, Amazon ElastiCache (Redis/Valkey, Memcached; IAM authentication for Redis/Valkey) | — | — | Redis/Valkey, Memcached, APCu |
| Messaging | Messenger | Amazon SQS with AWS Lambda | — | — | — |
| Schedules | Scheduler | Amazon EventBridge | — | — | WP-Cron, Action Scheduler |
| Storage | Storage | Amazon S3 | Google Cloud Storage | Azure Blob Storage | Local file system |
| Database | Database | Aurora MySQL / PostgreSQL (Data API), Aurora DSQL | — | — | MySQL, PostgreSQL, SQLite |
| Monitoring | Monitoring | Amazon CloudWatch | — | — | Cloudflare |

## Design principles

- The interfaces of the components do not depend on a particular cloud
- The implementation for each cloud is a separate Bridge package
- AWS comes first, and support for Google Cloud and Azure is added step by step
- The structure follows the transports and adapters of Symfony

### Names of Bridge packages

| Type | Format | Example |
|---|---|---|
| Cloud service | `wppack/{provider}-{component}` | `wppack/amazon-mailer`, `wppack/s3-storage`, `wppack/sqs-messenger` |
| Product that does not depend on a cloud | `wppack/{product}-{component}` | `wppack/redis-cache`, `wppack/memcached-cache` |

## Serverless environments

WPPack mainly targets serverless environments such as AWS Lambda, Cloud Functions and Azure Functions. At present, only AWS Lambda has dedicated support (the SQS event handler and the environment detection of Handler). WPPack also runs on servers and local machines with the alternatives below.

| Feature | Serverless | Servers and local machines |
|---|---|---|
| Asynchronous messages | SQS → Lambda (Bref) | Synchronous execution |
| Schedules | EventBridge → SQS → Lambda | WP-Cron or Action Scheduler |
| Storage | S3 (presigned POST form) | Local file system |
| Email | SES | `wp_mail()` of WordPress |

DSNs (`DATABASE_DSN`, `CACHE_DSN`, `STORAGE_DSN`, `MAILER_DSN`) select the services. Set them as constants or environment variables.

See [AWS serverless architecture](serverless.md) for the flows and how to implement them.
