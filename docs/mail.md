# Enquiry email

GV Suite saves each enquiry in **GV Suite → Enquiries** before trying to notify the address configured for that form. A notification contains the enquiry type and a link to the saved entry. The reader must sign in and have permission to manage site options. The visitor’s name, address and answers stay out of the email.

## Use the site’s existing mail service

WordPress mail is the default. If another plugin already handles your site’s mail, start here. That plugin may route, queue or log notifications according to its settings.

1. Open **GV Suite → Email setup** and choose **Use WordPress mail**.
2. Select **Save email service**, then **Send me a test**. This sends one real message to the signed-in administrator’s WordPress account email. It never uses a visitor’s address.
3. Check your inbox and spam folder. A test confirms the path to your account only. Check the recipient saved on each form as well.

Turning Mail off restores WordPress mail for enquiries. It keeps the saved service choice for when you turn Mail back on.

## Use a dedicated SMTP service

Use this option if GV Suite needs a separate sender. Other WordPress messages keep their existing route. The host must support password authentication over TLS with a trusted certificate. PHP needs OpenSSL.

Ask the site operator to provide the following constants in `wp-config.php`, before WordPress loads. This example reads values from the server environment. Keep credentials out of source control and logs.

```php
define( 'GV_SUITE_SMTP_HOST', getenv( 'GV_SUITE_SMTP_HOST' ) );
define( 'GV_SUITE_SMTP_USERNAME', getenv( 'GV_SUITE_SMTP_USERNAME' ) );
define( 'GV_SUITE_SMTP_PASSWORD', getenv( 'GV_SUITE_SMTP_PASSWORD' ) );
define( 'GV_SUITE_SMTP_FROM', getenv( 'GV_SUITE_SMTP_FROM' ) );
define( 'GV_SUITE_SMTP_PORT', 587 );
```

- Use a single fully qualified DNS name for the host. Leave off the protocol and port.
- Use one sender address authorised by the provider.
- Port 587 requires STARTTLS and is the default. For implicit TLS choose 465.
- On a multisite network also define `GV_SUITE_SMTP_BLOG_ID` as the numeric ID shown in **Email setup → How to set up SMTP**. Only that site can use the connection.

Select **Use custom SMTP**, save the service and send a test. Enabling the option checks the configuration format. Only a send attempt connects to the provider. GV Suite stores the service choice in WordPress and reads credentials from the constants at send time. If the SMTP configuration stops working, GV Suite keeps saving enquiries. It will not send a second copy through another service.

## Check a notification

Open **Enquiries** and select the saved entry. The status describes the last attempt.

| Status | What to do |
| --- | --- |
| Pending or Sending | Allow the current attempt to finish, then refresh the page. |
| Handed to mailer | The service accepted the message. Check the destination mailbox or provider records to confirm delivery. |
| Failed | Check the original recipient and the saved email service. After correcting the service, you can retry manually. The retry still goes to the original address, even if you edit the form. |
| Outcome unknown | The service may have received the message before the connection failed. Check provider records. GV Suite blocks retries to avoid duplicates. |

GV Suite does not keep a second copy of outgoing messages or record raw SMTP errors. When investigating a failure, use the attempt time to check your provider’s activity.
