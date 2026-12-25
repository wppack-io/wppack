# wppack/eventbridge-scheduler-plugin

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=eventbridge_scheduler_plugin)](https://codecov.io/github/wppack-io/wppack)

WordPress plugin that runs the events of WP-Cron and Action Scheduler with Amazon EventBridge Scheduler and AWS Lambda.

## Installation

```bash
composer require wppack/eventbridge-scheduler-plugin
```

## Requirements

- PHP 8.2+
- WordPress 7.2 or higher
- An SQS queue, a Lambda function that it triggers, and an IAM role for EventBridge

## Usage

1. Deploy a Lambda function with the handler `vendor/bin/consumer`
2. Set the queue and the role, here or at **Settings > Scheduler**:

```php
// wp-config.php
define('SCHEDULER_QUEUE_ARN', 'arn:aws:sqs:ap-northeast-1:123456789012:wppack');
define('SCHEDULER_ROLE_ARN', 'arn:aws:iam::123456789012:role/EventBridgeSchedulerRole');
```

3. Check the events at **Tools > Scheduled Events**, or with WP-CLI:

```bash
wp wppack scheduler list
wp wppack scheduler sync
```

## Documentation

See [full documentation](../../../docs/plugins/eventbridge-scheduler-plugin.md).

## License

MIT
