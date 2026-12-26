# MonitoringPlugin

English | [日本語](../ja/plugins/monitoring-plugin.md)

Shows metrics from AWS CloudWatch and Cloudflare in the WordPress admin. AWS services are detected automatically from the configuration of the site.

```mermaid
flowchart LR
    config["Site configuration<br/>DATABASE_DSN, CACHE_DSN, ..."] -->|"auto-discovery"| providers["Providers<br/>(what to monitor)"]
    admin["Added from a template"] --> providers
    providers --> dash["Dashboard"]
    aws["AWS CloudWatch"] --> dash
    cf["Cloudflare"] --> dash
```

| Goal | How |
|---|---|
| See the metrics | [**Monitoring**](#viewing-the-metrics) |
| Add a monitoring target | Choose a template at [**Monitoring > Settings**](#adding-a-target) |
| Look up what is detected automatically | [Auto-discovery](#auto-discovery) |
| Look up the metrics of the templates | [CloudWatch](../components/monitoring/cloudwatch-monitoring.md#templates), [Cloudflare](../components/monitoring/cloudflare-monitoring.md#templates) |
| Add a monitoring target from code | [Monitoring component](../components/monitoring/README.md#adding-a-target) |

## Setting up

PHP 8.2 or later and WordPress 7.2 or later are required.

### 1. Install

Install the bridges of the services you use as well. They are not dependencies of the plugin.

```bash
composer require wppack/monitoring-plugin wppack/cloudwatch-monitoring wppack/cloudflare-monitoring
```

| Package | Feature |
|---|---|
| `wppack/cloudwatch-monitoring` | Metrics from AWS CloudWatch, and auto-discovery of AWS services |
| `wppack/cloudflare-monitoring` | Metrics from Cloudflare |

Once the plugin is active, **Monitoring** is in the admin menu. On a multisite, it is in the network admin.

### 2. Grant the AWS permission

Allow `cloudwatch:GetMetricData` for the IAM role or IAM user that is used. For the policy, see [Setting up the IAM policy](../components/monitoring/cloudwatch-monitoring.md#setting-up-the-iam-policy). **AWS IAM Policy** on the settings page shows it too.

### 3. Create a Cloudflare API token

1. Open **My Profile > API Tokens** in the Cloudflare dashboard.
2. Choose **Create Custom Token**.
3. Set the [required permissions](../components/monitoring/cloudflare-monitoring.md#creating-an-api-token).
4. Select **Account Resources** and **Zone Resources**, and create the token.

One token can be used by several providers, for example for a zone and its WAF. **Cloudflare API Token** on the settings page shows the steps too.

## Viewing the metrics

**Monitoring** shows a card per provider, with the values and charts of its metrics. The period can be 1, 3, 6 or 12 hours, or 1, 3 or 7 days.

Results are cached for 5 minutes. To fetch them at once, choose **Refresh**.

If `wp_get_environment_type()` is `local`, sample providers and data are shown as well.

## Adding a target

At **Monitoring > Settings**, choose **Add Provider**, choose a template, and enter the ID of the resource and the connection settings. Each template defines the recommended metrics.

| Action | Content |
|---|---|
| **Add Provider** | Create a provider from a template |
| **Edit** | Change the name and the connection settings |
| **Delete** | Delete the provider |
| **View Details** | Show a provider that was detected automatically |
| **Sync Templates** | Update the metrics of the added providers to the current templates |

- Without an AWS access key, the [default credentials](../components/monitoring/cloudwatch-monitoring.md#provider-settings), such as an IAM role, are used.
- The metrics of CloudFront are only stored in `us-east-1`. Set the region to `us-east-1`.
- With the **Hostname Filter** of Cloudflare, only the data of that host name is fetched. Separate several with commas. Wildcards are not supported.

Added providers are stored in the network option `wppack_monitoring_providers`. On a multisite, the whole network shares them.

## Auto-discovery

With `wppack/cloudwatch-monitoring` installed, AWS services are detected from the following configuration and registered as providers. Their source is shown as "Plugin", and they cannot be edited or deleted.

| Service | Detected from |
|---|---|
| RDS, Aurora | The host of `DATABASE_DSN`, or `DB_HOST` if there is no DSN |
| Aurora DSQL | `DATABASE_DSN` or `DB_HOST` |
| ElastiCache, DynamoDB | `CACHE_DSN` |
| SES | `MAILER_DSN` |
| S3 | The settings of [S3StoragePlugin](s3-storage-plugin.md), or `S3_BUCKET` and `S3_REGION` if there are none |

For the conditions, see [auto-discovery of the CloudWatch bridge](../components/monitoring/cloudwatch-monitoring.md#auto-discovery).

`DB_HOST` is read from the constant, the others from constants or environment variables. A DSN saved on the settings page of the cache or mail plugin is not used.

The region comes from the host name or the DSN. For SES and S3, these values are used if it does not:

| Service | Region |
|---|---|
| SES | The `region` option of the DSN; otherwise that of the host `email.{region}.amazonaws.com`, then `AWS_DEFAULT_REGION`, then `us-east-1` |
| S3 (from `S3_BUCKET`) | `S3_REGION`; otherwise `AWS_DEFAULT_REGION`, then `us-east-1` |

If no metrics can be fetched, add a provider with the correct region from a template.

## Permissions and REST API

The dashboard and the REST API require the `manage_options` capability. On a multisite, `manage_network_options` is required too, and the administrators of a site can neither see nor change anything.

For the endpoints, see [Design](../components/monitoring/architecture.md#rest-api).

## Related documentation

- [Monitoring component](../components/monitoring/README.md)
- [Specification](../components/monitoring/requirements.md): the fields of providers and metrics, and the admin screens
- [Design](../components/monitoring/architecture.md): how it works, the packages and directories
