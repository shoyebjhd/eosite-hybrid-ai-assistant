---
title: WordPress SMTP, wp_mail() Failures & Email Deliverability (SPF, DKIM, DMARC)
url: https://eosite.com/open-source/
tags: smtp, wp_mail, email, spf, dkim, dmarc, contact form 7, wpforms, gravity forms, deliverability, phpmailer, hostinger
---

## Why wp_mail() Fails or Lands in Spam
1. **PHP `mail()` Blocked or Unauthenticated:** Shared/cloud hosts throttle raw `sendmail`; SPF/DKIM alignment fails when `From:` uses a free Gmail/Yahoo address or mismatches the sending server IP.
2. **Silent Form Timeouts:** Contact Form 7, WPForms, or Gravity Forms hang on synchronous SMTP handshake when port 465/587 TLS mismatches or credentials fail.

## Exact Verification & SMTP Configuration
Inspect DNS SPF/DKIM/DMARC records and verify PHPMailer errors safely in staging:
```bash
dig +short TXT example.com
dig +short TXT _dmarc.example.com
```
```php
add_action( 'wp_mail_failed', static function ( WP_Error $error ): void {
	error_log( 'wp_mail_failed: ' . $error->get_error_message() );
} );
```
Configure authenticated SMTP (Hostinger SMTP `smtp.hostinger.com` port `465` SSL or `587` TLS) using a `From:` address on your exact domain (`noreply@example.com`) and store credentials as constants in `wp-config.php`.

## DNS Records & Health Monitoring
Publish a strict SPF record (`v=spf1 include:_spf.mail.hostinger.com ~all`), enable DKIM in hPanel/DNS, and start DMARC with `v=DMARC1; p=quarantine; rua=mailto:dmarc@example.com`. Verify TLS/DNS health at https://eosite.com/tools/speed-audit/ and monitor scheduled `wp_mail` health with **EOSITE CareLedger** (`/open-source/`).
