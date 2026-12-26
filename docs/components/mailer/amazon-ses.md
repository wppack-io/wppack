# Sending with Amazon SES

English | [日本語](../../ja/components/mailer/amazon-ses.md)

## Set it up

### 1. Install

```bash
composer require wppack/amazon-mailer
```

### 2. Set the permissions

Verify the sending domain or address in SES and allow sending. This policy limits `Resource` to a verified identity.

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "ses:SendEmail",
                "ses:SendRawEmail"
            ],
            "Resource": "arn:aws:ses:ap-northeast-1:123456789012:identity/example.com"
        }
    ]
}
```

### 3. Set the transport

```php
use WPPack\Component\Mailer\Mailer;

// Credentials come from the standard sources of AWS, such as the IAM role
$mailer = new Mailer('ses://default?region=ap-northeast-1');
$mailer->boot();
```

Every `wp_mail()` after that is sent through SES.

To use an access key, put it in the DSN.

```text
ses://ACCESS_KEY_ID:SECRET_ACCESS_KEY@default?region=ap-northeast-1
```

The access key and the secret key are both required. Convert the secret key with `rawurlencode()`.

## Choosing how to send

Normally use `ses://`. To send custom headers or the priority, use `ses+https://`.

| DSN | How it sends | Attachments and images | Custom headers and priority |
|---|---|---|---|
| `ses://`, `ses+api://` | Passes each field to the SES API | Yes | — |
| `ses+https://` | Passes the whole email in MIME format to the API | Yes | Yes |
| `ses+smtp://` | SMTP (port 587) | Yes | Yes |
| `ses+smtps://` | SMTP (port 465) | Yes | Yes |

SMTP needs the SMTP user name and password created in SES.

```text
ses+smtp://SMTP_USER:SMTP_PASSWORD@default?region=ap-northeast-1
```

## DSN options

| Option | Default | Description |
|-----------|-----------|------|
| `region` | `us-east-1` | AWS region |
| `session_token` | -- | STS session token (not for SMTP) |
| `configuration_set` | -- | SES configuration set name (not for SMTP) |

Except with SMTP, a host other than `default` connects to `https://{host}[:port]`. With SMTP, the host follows from `region` and only the port can be changed.

## Bounce and complaint notifications

They are handled with the [Amazon Mailer plugin](../../plugins/amazon-mailer-plugin.md#handling-bouncecomplaint-notifications). Set `configuration_set` to the name of the configuration set that sends the notifications.

## Classes

| Class | Description |
|-------|------|
| `Transport\SesApiTransport` | Structured API transport (`ses://`, `ses+api://`) |
| `Transport\SesHttpTransport` | Raw MIME transport (`ses+https://`) |
| `Transport\SesSmtpTransport` | SMTP transport (`ses+smtp://`, `ses+smtps://`) |
| `Transport\SesTransportFactory` | DSN factory |
