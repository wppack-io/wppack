# wppack/eventbridge-scheduler-plugin

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=eventbridge_scheduler_plugin)](https://codecov.io/github/wppack-io/wppack)

> **Not implemented yet.** This package is a definition only (`composer.json`) and contains no PHP code. Installing it does not give you a working WordPress plugin.

It is reserved for a WordPress plugin for EventBridge-based scheduling.

## What to use today

Use the bridge package [`wppack/eventbridge-scheduler`](../../Component/Scheduler/Bridge/EventBridge/), which registers WP-Cron events, Action Scheduler actions and your own messages with Amazon EventBridge Scheduler:

```bash
composer require wppack/eventbridge-scheduler wppack/sqs-messenger
```

## Documentation

See [full documentation](../../../docs/plugins/eventbridge-scheduler-plugin.md) for how to set up the bridge in your own code, the preparation on AWS, and the limitations.

## License

MIT
