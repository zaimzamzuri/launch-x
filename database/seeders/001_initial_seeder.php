<?php

return new class {
    public function run($pdo)
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0;');

        // Table affiliate_earnings is empty, skipped.

        // Table cron_logs is empty, skipped.

        // Table email_logs is empty, skipped.

        echo "Seeding table email_templates...\n";
        $data_email_templates = [
            [
                'id' => 1,
                'slug' => 'email_verification',
                'subject' => 'Verify Your Email Address',
                'body' => '<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: \'Inter\', -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; line-height: 1.6; color: #374151; margin: 0; padding: 0; }
        .wrapper { background-color: #f3f4f6; padding: 40px 20px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
        .header { background: #2563eb; padding: 30px; text-align: center; color: #ffffff; }
        .content { padding: 40px; }
        .footer { padding: 20px; text-align: center; color: #9ca3af; font-size: 12px; }
        .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: #ffffff !important; text-decoration: none; border-radius: 6px; font-weight: 700; margin-top: 20px; }
        .otp-box { background: #f3f4f6; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 15px; font-size: 24px; font-weight: 800; letter-spacing: 4px; text-align: center; color: #1e3a8a; margin: 20px 0; }
    </style>
</head>
<body>
    <div class=\'wrapper\'>
        <div class=\'container\'>
            <div class=\'header\'>
                <h1 style=\'margin:0; font-size: 24px; color:#ffffff;\'>{{app_name}}</h1>
            </div>
            <div class=\'content\'>
                <h2>Welcome, {{name}}!</h2>
                <p>Thanks for joining us. We\'re excited to have you on board! Before we get started, please verify your email address.</p>
                
                <p style=\'margin-bottom: 5px;\'><strong>Your 6-Digit Verification Code:</strong></p>
                <div class=\'otp-box\'>{{otp}}</div>
                <p style=\'font-size: 13px; color: #64748b;\'>Enter this code in your browser, or click the button below to verify automatically:</p>
                
                <div style=\'text-align: center;\'>
                    <a href=\'{{verify_url}}\' class=\'btn\'>Verify Email Address</a>
                </div>
                <p style=\'margin-top: 30px;\'>If you did not create an account, no further action is required.</p>
            </div>
            <div class=\'footer\'>
                &copy; 2026 {{app_name}}. All rights reserved.
            </div>
        </div>
    </div>
</body>
</html>',
                'description' => 'Sent to new users to verify their email address.',
                'placeholders' => 'name, app_name, verify_url, otp',
                'created_at' => '2026-04-29 17:48:40',
                'updated_at' => '2026-05-18 20:09:00',
            ],
            [
                'id' => 2,
                'slug' => 'forgot_password',
                'subject' => 'Reset Password Notification',
                'body' => '<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: \'Inter\', -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; line-height: 1.6; color: #374151; margin: 0; padding: 0; }
        .wrapper { background-color: #f3f4f6; padding: 40px 20px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
        .header { background: #2563eb; padding: 30px; text-align: center; color: #ffffff; }
        .content { padding: 40px; }
        .footer { padding: 20px; text-align: center; color: #9ca3af; font-size: 12px; }
        .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: #ffffff !important; text-decoration: none; border-radius: 6px; font-weight: 700; margin-top: 20px; }
    </style>
</head>
<body>
    <div class=\'wrapper\'>
        <div class=\'container\'>
            <div class=\'header\'>
                <h1 style=\'margin:0; font-size: 24px; color:#ffffff;\'>{{app_name}}</h1>
            </div>
            <div class=\'content\'><h2>Reset Your Password</h2>
                <p>Hello {{name}}, you are receiving this email because we received a password reset request for your account.</p>
                <div style=\'text-align: center;\'>
                    <a href=\'{{reset_url}}\' class=\'btn\'>Reset Password</a>
                </div>
                <p style=\'margin-top: 30px;\'>This password reset link will expire in 60 minutes. If you did not request a password reset, no further action is required.</p></div>
            <div class=\'footer\'>
                &copy; 2026 {{app_name}}. All rights reserved.
            </div>
        </div>
    </div>
</body>
</html>',
                'description' => 'Sent when a user requests a password reset.',
                'placeholders' => 'name, reset_url',
                'created_at' => '2026-04-29 17:48:40',
                'updated_at' => '2026-04-30 10:44:46',
            ],
            [
                'id' => 3,
                'slug' => 'plan_expiry_warning',
                'subject' => 'Your subscription is expiring soon',
                'body' => '<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: \'Inter\', -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; line-height: 1.6; color: #374151; margin: 0; padding: 0; }
        .wrapper { background-color: #f3f4f6; padding: 40px 20px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
        .header { background: #2563eb; padding: 30px; text-align: center; color: #ffffff; }
        .content { padding: 40px; }
        .footer { padding: 20px; text-align: center; color: #9ca3af; font-size: 12px; }
        .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: #ffffff !important; text-decoration: none; border-radius: 6px; font-weight: 700; margin-top: 20px; }
    </style>
</head>
<body>
    <div class=\'wrapper\'>
        <div class=\'container\'>
            <div class=\'header\'>
                <h1 style=\'margin:0; font-size: 24px; color:#ffffff;\'>{{app_name}}</h1>
            </div>
            <div class=\'content\'><h2>Subscription Expiring Soon</h2>
                <p>Hello {{name}}, this is a friendly reminder that your <strong>{{plan_name}}</strong> plan will expire in 3 days.</p>
                <p>To ensure uninterrupted service and keep your features active, please renew your subscription via the billing portal below:</p>
                <div style=\'text-align: center;\'>
                    <a href=\'{{billing_url}}\' class=\'btn\'>Renew Subscription</a>
                </div>
                <p style=\'margin-top: 30px;\'>If you have already renewed, please ignore this email.</p></div>
            <div class=\'footer\'>
                &copy; 2026 {{app_name}}. All rights reserved.
            </div>
        </div>
    </div>
</body>
</html>',
                'description' => 'Sent 3 days before a subscription expires.',
                'placeholders' => 'name, plan_name, app_name, billing_url',
                'created_at' => '2026-04-29 17:48:40',
                'updated_at' => '2026-04-30 10:44:46',
            ],
            [
                'id' => 4,
                'slug' => 'plan_expired',
                'subject' => 'Your subscription has expired',
                'body' => '<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: \'Inter\', -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; line-height: 1.6; color: #374151; margin: 0; padding: 0; }
        .wrapper { background-color: #f3f4f6; padding: 40px 20px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
        .header { background: #2563eb; padding: 30px; text-align: center; color: #ffffff; }
        .content { padding: 40px; }
        .footer { padding: 20px; text-align: center; color: #9ca3af; font-size: 12px; }
        .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: #ffffff !important; text-decoration: none; border-radius: 6px; font-weight: 700; margin-top: 20px; }
    </style>
</head>
<body>
    <div class=\'wrapper\'>
        <div class=\'container\'>
            <div class=\'header\'>
                <h1 style=\'margin:0; font-size: 24px; color:#ffffff;\'>{{app_name}}</h1>
            </div>
            <div class=\'content\'><h2>Your Subscription Has Expired</h2>
                <p>Hello {{name}}, your <strong>{{plan_name}}</strong> plan has officially expired.</p>
                <p>Your account features have been limited. You can restore your access at any time by choosing a new plan in your dashboard:</p>
                <div style=\'text-align: center;\'>
                    <a href=\'{{billing_url}}\' class=\'btn\'>View Plans & Pricing</a>
                </div></div>
            <div class=\'footer\'>
                &copy; 2026 {{app_name}}. All rights reserved.
            </div>
        </div>
    </div>
</body>
</html>',
                'description' => 'Sent immediately when a subscription expires.',
                'placeholders' => 'name, plan_name, app_name, billing_url',
                'created_at' => '2026-04-29 17:48:40',
                'updated_at' => '2026-04-30 10:44:46',
            ],
        ];

        $stmt_email_templates = $pdo->prepare("INSERT IGNORE INTO `email_templates` (`id`, `slug`, `subject`, `body`, `description`, `placeholders`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($data_email_templates as $row) {
            $stmt_email_templates->execute([
                $row['id'],
                $row['slug'],
                $row['subject'],
                $row['body'],
                $row['description'],
                $row['placeholders'],
                $row['created_at'],
                $row['updated_at'],
            ]);
        }

        echo "Seeding table migrations...\n";
        $data_migrations = [
            [
                'id' => 1,
                'migration' => '001_initial_schema',
                'batch' => 1,
                'created_at' => '2026-04-30 15:17:14',
            ],
        ];

        $stmt_migrations = $pdo->prepare("INSERT IGNORE INTO `migrations` (`id`, `migration`, `batch`, `created_at`) VALUES (?, ?, ?, ?)");
        foreach ($data_migrations as $row) {
            $stmt_migrations->execute([
                $row['id'],
                $row['migration'],
                $row['batch'],
                $row['created_at'],
            ]);
        }

        // Table notification_reads is empty, skipped.

        // Table notifications is empty, skipped.

        // Table payouts is empty, skipped.

        // Table push_tokens is empty, skipped.

        echo "Seeding table settings...\n";
        $data_settings = [
            [
                'id' => 1,
                'key' => 'theme_color',
                'value' => '#ea580c',
            ],
            [
                'id' => 2,
                'key' => 'app_name',
                'value' => 'LaunchX',
            ],
            [
                'id' => 5,
                'key' => 'daily_price',
                'value' => '1',
            ],
            [
                'id' => 6,
                'key' => 'seo_title',
                'value' => 'LaunchX - SaaS launcher',
            ],
            [
                'id' => 7,
                'key' => 'seo_description',
                'value' => 'A powerful white label SaaS subscription management platform.',
            ],
            [
                'id' => 8,
                'key' => 'discount_enabled',
                'value' => '1',
            ],
            [
                'id' => 9,
                'key' => 'discount_30_89',
                'value' => '5',
            ],
            [
                'id' => 10,
                'key' => 'discount_90_179',
                'value' => '10',
            ],
            [
                'id' => 11,
                'key' => 'discount_180_364',
                'value' => '15',
            ],
            [
                'id' => 14,
                'key' => 'discount_365',
                'value' => '20',
            ],
            [
                'id' => 15,
                'key' => 'affiliate_rate_pro',
                'value' => '30',
            ],
            [
                'id' => 16,
                'key' => 'affiliate_rate_free',
                'value' => '10',
            ],
            [
                'id' => 17,
                'key' => 'affiliate_payout_day',
                'value' => '15',
            ],
            [
                'id' => 18,
                'key' => 'announcement_enabled',
                'value' => '0',
            ],
            [
                'id' => 19,
                'key' => 'announcement_text',
                'value' => 'Welcome to our platform! Check out the new features.',
            ],
            [
                'id' => 20,
                'key' => 'announcement_btn_text',
                'value' => 'Learn more',
            ],
            [
                'id' => 21,
                'key' => 'announcement_btn_url',
                'value' => '/subscription',
            ],
            [
                'id' => 22,
                'key' => 'announcement_bg_color',
                'value' => '#fef9c3',
            ],
            [
                'id' => 23,
                'key' => 'announcement_text_color',
                'value' => '#854d0e',
            ],
            [
                'id' => 24,
                'key' => 'announcement_btn_color',
                'value' => '#ca8a04',
            ],
            [
                'id' => 25,
                'key' => 'promo_enabled',
                'value' => '0',
            ],
            [
                'id' => 26,
                'key' => 'promo_link',
                'value' => '/subscription',
            ],
            [
                'id' => 27,
                'key' => 'promo_image',
                'value' => 'assets/promo_banner.png',
            ],
            [
                'id' => 28,
                'key' => 'maintenance_enabled',
                'value' => '0',
            ],
            [
                'id' => 29,
                'key' => 'maintenance_until',
                'value' => '',
            ],
            [
                'id' => 30,
                'key' => 'maintenance_secret',
                'value' => 'admin-only',
            ],
            [
                'id' => 31,
                'key' => 'campaign_enabled',
                'value' => '0',
            ],
            [
                'id' => 32,
                'key' => 'campaign_start',
                'value' => '',
            ],
            [
                'id' => 33,
                'key' => 'campaign_end',
                'value' => '',
            ],
            [
                'id' => 34,
                'key' => 'campaign_text',
                'value' => 'Sale: up to 50% off for a limited time.',
            ],
            [
                'id' => 35,
                'key' => 'campaign_discount_30_89',
                'value' => '10',
            ],
            [
                'id' => 36,
                'key' => 'campaign_discount_90_179',
                'value' => '20',
            ],
            [
                'id' => 37,
                'key' => 'campaign_discount_180_364',
                'value' => '30',
            ],
            [
                'id' => 39,
                'key' => 'campaign_discount_365',
                'value' => '50',
            ],
            [
                'id' => 40,
                'key' => 'campaign_bg_color',
                'value' => '#db5629',
            ],
            [
                'id' => 41,
                'key' => 'campaign_text_color',
                'value' => '#ffffff',
            ],
            [
                'id' => 42,
                'key' => 'campaign_accent_color',
                'value' => '#ffffff',
            ],
            [
                'id' => 43,
                'key' => 'campaign_btn_text',
                'value' => 'GO!',
            ],
            [
                'id' => 44,
                'key' => 'campaign_btn_url',
                'value' => '/subscription',
            ],
            [
                'id' => 45,
                'key' => 'bayarcash_sandbox',
                'value' => '0',
            ],
            [
                'id' => 46,
                'key' => 'payment_debug',
                'value' => '0',
            ],
            [
                'id' => 47,
                'key' => 'bayarcash_channel_1',
                'value' => '0',
            ],
            [
                'id' => 48,
                'key' => 'bayarcash_channel_12',
                'value' => '0',
            ],
            [
                'id' => 49,
                'key' => 'bayarcash_channel_16',
                'value' => '0',
            ],
            [
                'id' => 50,
                'key' => 'bayarcash_channel_18',
                'value' => '0',
            ],
            [
                'id' => 51,
                'key' => 'bayarcash_channel_21',
                'value' => '0',
            ],
            [
                'id' => 52,
                'key' => 'bayarcash_channel_6',
                'value' => '0',
            ],
            [
                'id' => 53,
                'key' => 'bayarcash_channel_17',
                'value' => '0',
            ],
            [
                'id' => 54,
                'key' => 'mail_mailer',
                'value' => 'smtp',
            ],
            [
                'id' => 55,
                'key' => 'mail_host',
                'value' => '',
            ],
            [
                'id' => 56,
                'key' => 'mail_port',
                'value' => '587',
            ],
            [
                'id' => 57,
                'key' => 'mail_username',
                'value' => '',
            ],
            [
                'id' => 58,
                'key' => 'mail_password',
                'value' => '',
            ],
            [
                'id' => 59,
                'key' => 'mail_encryption',
                'value' => 'tls',
            ],
            [
                'id' => 2056,
                'key' => 'mail_from_address',
                'value' => '',
            ],
            [
                'id' => 61,
                'key' => 'mail_from_name',
                'value' => 'LaunchX',
            ],
            [
                'id' => 62,
                'key' => 'privacy_policy',
                'value' => '1. Introduction

This Privacy Policy explains how information is collected, used, disclosed, and protected when using this platform and its related services ("Services").

By accessing or using the Services, users agree to the terms of this Privacy Policy.

2. Scope of This Policy

This Privacy Policy applies to users of the platform, customers using white-label or resold versions of the Services, and visitors interacting with any related websites or applications.

The platform may be provided under different branding by independent operators. In such cases, those operators may act as data controllers, while the underlying platform acts as a data processor.

3. Information Collected
3.1 Personal Information

Personal information may include name, contact details such as email address or phone number, account credentials, billing and transaction information, and any information voluntarily provided by users.

3.2 Usage Data

Usage data may include IP address, device and browser information, pages visited, actions performed, and access times and dates.

3.3 Customer Data

Customers of the platform may collect and store data from their own users through the Services, including messages, contacts, files, and other content. Such data is processed on behalf of those customers.

3.4 Cookies and Tracking Technologies

Cookies and similar technologies may be used to enhance functionality, analyze usage, and improve overall user experience.

4. Use of Information
4.1 Service Operation

Information is used to provide, operate, and maintain the Services, process transactions, manage accounts, authenticate users, and ensure security.

4.2 Improvement and Analytics

Information is used to monitor and analyze usage patterns and to improve features, performance, and reliability.

4.3 Communication

Information may be used to send service-related notices, respond to inquiries and support requests, and send updates or promotional content where permitted.

4.4 Legal and Security Purposes

Information may be used to comply with applicable laws and regulations, enforce terms and policies, and detect or prevent fraud, abuse, or security issues.

5. Legal Basis for Processing

Information may be processed based on contractual necessity, legitimate interests, user consent, or legal obligations, depending on applicable laws.

6. Data Sharing and Disclosure

Personal information is not sold. Information may be shared with third-party providers who assist in operating the Services, including hosting, payment processing, and analytics providers.

If the Services are accessed through a white-labeled or resold version, data may be accessible to the operator of that version.

Information may also be disclosed when required to comply with laws, regulations, or legal processes, or to protect rights, safety, and property.

In the event of a merger, acquisition, or asset sale, information may be transferred as part of the business.

7. Data Retention

Information is retained only as long as necessary to provide the Services, comply with legal obligations, resolve disputes, and enforce agreements.

8. Data Security

Reasonable technical and organizational measures are implemented to protect information, including encryption, secure infrastructure, and access controls. However, no method of transmission or storage is completely secure.

9. User Rights

Depending on applicable laws, users may have rights to access, correct, delete, or restrict the processing of their personal data. Requests may be made through available support channels.

10. Responsibilities of Customers

Customers using the platform, particularly in a white-label context, are responsible for obtaining necessary user consents, providing their own privacy notices where required, and complying with applicable data protection laws.

11. International Data Transfers

Information may be processed in different countries where data protection laws may vary. Appropriate safeguards are applied where required.

12. Third-Party Services

The Services may integrate with third-party tools or platforms. Those services operate independently and may have their own privacy policies.

13. Children\'s Privacy

The Services are not intended for use by children under the applicable minimum age in their jurisdiction.

14. Changes to This Policy

This Privacy Policy may be updated from time to time. Continued use of the Services constitutes acceptance of any updates.

15. Contact

For questions or concerns regarding this Privacy Policy, users may contact the platform operator through available support or communication channels.

16. General Compliance

This Privacy Policy is intended to align broadly with commonly applicable data protection principles, including those found in regulations such as GDPR, CCPA, and similar laws.',
            ],
            [
                'id' => 63,
                'key' => 'terms_conditions',
                'value' => '1. Acceptance of Terms

These Terms and Conditions govern access to and use of this platform and its related services ("Services").

By accessing or using the Services, users agree to be bound by these Terms and Conditions. If a user does not agree, they should not use the Services.

2. Description of Services

The Services provide software functionality that may be offered directly or through white-label or resold versions operated by independent parties.

The platform may include features such as messaging tools, automation, integrations, analytics, and other related functions. The availability of features may vary.

3. User Accounts

Users may be required to create an account to access certain features. Users are responsible for maintaining the confidentiality of their account credentials and for all activities that occur under their account.

The platform is not liable for any loss or damage arising from unauthorized use of an account.

4. Acceptable Use

Users agree to use the Services only for lawful purposes and in compliance with all applicable laws and regulations.

Users must not use the Services to engage in activities that are illegal, harmful, abusive, fraudulent, misleading, or that violate the rights of others.

Users must not attempt to interfere with the proper functioning of the platform, including attempting to gain unauthorized access to systems or data.

5. User Content

Users may upload, transmit, or otherwise make available content through the Services. Users retain ownership of their content but grant the platform a limited right to process and store such content for the purpose of providing the Services.

Users are solely responsible for the content they provide and must ensure that it does not violate any laws or third-party rights.

6. White-Label and Third-Party Use

The Services may be provided under different branding by independent operators. In such cases, those operators may impose additional terms and may control certain aspects of the user experience.

The platform is not responsible for the actions, policies, or practices of independent operators.

7. Payments and Billing

Certain features of the Services may require payment. Users agree to pay all applicable fees and charges associated with their use of the Services.

All payments are non-refundable unless otherwise required by law. The platform reserves the right to modify pricing at any time.

Failure to make required payments may result in suspension or termination of access.

8. Service Availability

The Services are provided on an "as is" and "as available" basis. There is no guarantee that the Services will be uninterrupted, secure, or error-free.

The platform may modify, suspend, or discontinue any part of the Services at any time without prior notice.

9. Limitation of Liability

To the maximum extent permitted by law, the platform shall not be liable for any indirect, incidental, special, consequential, or punitive damages arising from the use of or inability to use the Services.

This includes, but is not limited to, loss of data, loss of profits, business interruption, or unauthorized access.

10. Disclaimer of Warranties

The Services are provided without warranties of any kind, whether express or implied. This includes warranties of merchantability, fitness for a particular purpose, and non-infringement.

Use of the Services is at the user’s own risk.

11. Termination

Access to the Services may be suspended or terminated at any time, with or without notice, if a user violates these Terms and Conditions or engages in behavior that may harm the platform or others.

Upon termination, the right to use the Services will immediately cease.

12. Data and Privacy

Use of the Services is also governed by the Privacy Policy. By using the Services, users acknowledge and agree to the collection and use of information as described in that policy.

13. Compliance with Laws

Users are responsible for ensuring that their use of the Services complies with all applicable laws and regulations, including those related to data protection, communications, and marketing.

14. Third-Party Services

The platform may integrate with third-party services. Those services are provided independently, and the platform is not responsible for their performance or practices.

15. Changes to Terms

These Terms and Conditions may be updated from time to time. Continued use of the Services after changes are made constitutes acceptance of the updated Terms.

16. Governing Principles

These Terms are intended to comply broadly with commonly accepted legal standards and principles applicable to online services.

17. Contact

For questions or concerns regarding these Terms and Conditions, users may contact the platform operator through available support or communication channels.',
            ],
            // The starter legal texts count as written on the day of install (the pages show this date)
            [
                'id' => 9101,
                'key' => 'privacy_policy_updated',
                'value' => date('Y-m-d'),
            ],
            [
                'id' => 9102,
                'key' => 'terms_conditions_updated',
                'value' => date('Y-m-d'),
            ],
            [
                'id' => 125,
                'key' => 'last_payout_run',
                'value' => '2026-04',
            ],
            [
                'id' => 130,
                'key' => 'pricing_model',
                'value' => 'fixed',
            ],
            [
                'id' => 164,
                'key' => 'bayarcash_api_token_live',
                'value' => '',
            ],
            [
                'id' => 165,
                'key' => 'bayarcash_api_secret_live',
                'value' => '',
            ],
            [
                'id' => 166,
                'key' => 'bayarcash_portal_key_live',
                'value' => '',
            ],
            [
                'id' => 167,
                'key' => 'bayarcash_api_token_sandbox',
                'value' => '',
            ],
            [
                'id' => 168,
                'key' => 'bayarcash_api_secret_sandbox',
                'value' => '',
            ],
            [
                'id' => 169,
                'key' => 'bayarcash_portal_key_sandbox',
                'value' => '',
            ],
            [
                'id' => 14001,
                'key' => 'bayarcash_base_uri_live',
                'value' => 'https://api.console.bayar.cash/v3/',
            ],
            [
                'id' => 14002,
                'key' => 'bayarcash_base_uri_sandbox',
                'value' => 'https://api.console.bayarcash-sandbox.com/v3/',
            ],
            [
                'id' => 1060,
                'key' => 'gateway_bayarcash_enabled',
                'value' => '0',
            ],
            [
                'id' => 1061,
                'key' => 'gateway_stripe_enabled',
                'value' => '0',
            ],
            [
                'id' => 1065,
                'key' => 'stripe_methods',
                'value' => '',
            ],
            [
                'id' => 1077,
                'key' => 'affiliate_minimum_payout',
                'value' => '100',
            ],
            [
                'id' => 1949,
                'key' => 'currency_code',
                'value' => 'USD',
            ],
            [
                'id' => 1950,
                'key' => 'currency_symbol',
                'value' => '$',
            ],
            [
                'id' => 2352,
                'key' => 'stripe_sandbox',
                'value' => '0',
            ],
            [
                'id' => 2353,
                'key' => 'stripe_pk_live',
                'value' => '',
            ],
            [
                'id' => 2354,
                'key' => 'stripe_sk_live',
                'value' => '',
            ],
            [
                'id' => 2355,
                'key' => 'stripe_webhook_secret_live',
                'value' => '',
            ],
            [
                'id' => 2356,
                'key' => 'stripe_pk_test',
                'value' => '',
            ],
            [
                'id' => 2357,
                'key' => 'stripe_sk_test',
                'value' => '',
            ],
            [
                'id' => 2358,
                'key' => 'stripe_webhook_secret_test',
                'value' => '',
            ],
            [
                'id' => 2470,
                'key' => 'currency_position',
                'value' => 'prefix',
            ],
            [
                'id' => 2854,
                'key' => 'backup_db_interval_hours',
                'value' => '1',
            ],
            [
                'id' => 2855,
                'key' => 'backup_db_interval_type',
                'value' => 'hours',
            ],
            [
                'id' => 2856,
                'key' => 'backup_db_keep',
                'value' => '48',
            ],
            [
                'id' => 2857,
                'key' => 'backup_files_interval_days',
                'value' => '1',
            ],
            [
                'id' => 2858,
                'key' => 'backup_files_interval_type',
                'value' => 'days',
            ],
            [
                'id' => 2859,
                'key' => 'backup_files_keep',
                'value' => '14',
            ],
            [
                'id' => 2860,
                'key' => 'backup_files_exclude',
                'value' => 'backups,tmp,node_modules,vendor,.git,scratch',
            ],
            [
                'id' => 3108,
                'key' => 'ipinfo_token',
                'value' => '',
            ],
            [
                'id' => 3322,
                'key' => 'pwa_enabled',
                'value' => '0',
            ],
            [
                'id' => 3323,
                'key' => 'pwa_name',
                'value' => 'LaunchX',
            ],
            [
                'id' => 3324,
                'key' => 'pwa_short_name',
                'value' => 'LaunchX',
            ],
            [
                'id' => 3325,
                'key' => 'pwa_description',
                'value' => 'A powerful white label SaaS subscription management platform.',
            ],
            [
                'id' => 3326,
                'key' => 'pwa_theme_color',
                'value' => '#13151f',
            ],
            [
                'id' => 3327,
                'key' => 'pwa_bg_color',
                'value' => '#0f1117',
            ],
            [
                'id' => 3425,
                'key' => 'pwa_icon_512',
                'value' => 'assets/icon_512.png',
            ],
            [
                'id' => 3426,
                'key' => 'pwa_icon_192',
                'value' => 'assets/icon_192.png',
            ],
            [
                'id' => 3512,
                'key' => 'pwa_screenshot_desktop',
                'value' => 'assets/ss_desktop.webp',
            ],
            [
                'id' => 3513,
                'key' => 'pwa_screenshot_mobile',
                'value' => 'assets/ss_mobile.webp',
            ],
            [
                'id' => 4025,
                'key' => 'app_favicon',
                'value' => 'assets/favicon.webp',
            ],
            [
                'id' => 4280,
                'key' => 'app_sharing_banner',
                'value' => 'assets/og_banner.webp',
            ],
            [
                'id' => 5373,
                'key' => 'fcm_vapid_key',
                'value' => '',
            ],
            [
                'id' => 5374,
                'key' => 'fcm_api_key',
                'value' => '',
            ],
            [
                'id' => 5375,
                'key' => 'fcm_project_id',
                'value' => '',
            ],
            [
                'id' => 5376,
                'key' => 'fcm_sender_id',
                'value' => '',
            ],
            [
                'id' => 5377,
                'key' => 'fcm_auth_domain',
                'value' => '',
            ],
            [
                'id' => 5378,
                'key' => 'fcm_storage_bucket',
                'value' => '',
            ],
            [
                'id' => 5379,
                'key' => 'fcm_app_id',
                'value' => '',
            ],
            [
                'id' => 5843,
                'key' => 'app_timezone',
                'value' => 'UTC',
            ],
            [
                'id' => 5929,
                'key' => 'og_locale',
                'value' => 'en_US',
            ],
            [
                'id' => 6116,
                'key' => 'meta_pixel_id_cold',
                'value' => '',
            ],
            [
                'id' => 6117,
                'key' => 'meta_capi_token_cold',
                'value' => '',
            ],
            [
                'id' => 6118,
                'key' => 'meta_test_event_cold',
                'value' => '',
            ],
            [
                'id' => 6119,
                'key' => 'meta_pixel_id_registered',
                'value' => '',
            ],
            [
                'id' => 6120,
                'key' => 'meta_capi_token_registered',
                'value' => '',
            ],
            [
                'id' => 6121,
                'key' => 'meta_test_event_registered',
                'value' => '',
            ],
            [
                'id' => 6122,
                'key' => 'tiktok_pixel_id_cold',
                'value' => '',
            ],
            [
                'id' => 6123,
                'key' => 'tiktok_access_token_cold',
                'value' => '',
            ],
            [
                'id' => 6124,
                'key' => 'tiktok_test_event_cold',
                'value' => '',
            ],
            [
                'id' => 6125,
                'key' => 'tiktok_pixel_id_registered',
                'value' => '',
            ],
            [
                'id' => 6126,
                'key' => 'tiktok_access_token_registered',
                'value' => '',
            ],
            [
                'id' => 6127,
                'key' => 'tiktok_test_event_registered',
                'value' => '',
            ],
            [
                'id' => 6128,
                'key' => 'custom_script_cold',
                'value' => '',
            ],
            [
                'id' => 6129,
                'key' => 'custom_script_registered',
                'value' => '',
            ],
            [
                'id' => 6130,
                'key' => 'meta_domain_verification',
                'value' => '',
            ],
            [
                'id' => 6134,
                'key' => 'meta_pixel_paid_enabled',
                'value' => '0',
            ],
            [
                'id' => 6135,
                'key' => 'meta_pixel_id_paid',
                'value' => '',
            ],
            [
                'id' => 6136,
                'key' => 'meta_capi_token_paid',
                'value' => '',
            ],
            [
                'id' => 6137,
                'key' => 'meta_test_event_paid',
                'value' => '',
            ],
            [
                'id' => 6138,
                'key' => 'tiktok_pixel_id_paid',
                'value' => '',
            ],
            [
                'id' => 6139,
                'key' => 'tiktok_access_token_paid',
                'value' => '',
            ],
            [
                'id' => 6140,
                'key' => 'tiktok_test_event_paid',
                'value' => '',
            ],
            [
                'id' => 6141,
                'key' => 'custom_script_paid',
                'value' => '',
            ],
            [
                'id' => 11740,
                'key' => 'fcm_enabled',
                'value' => '0',
            ],
            [
                'id' => 13575,
                'key' => 'affiliate_enabled',
                'value' => '0',
            ],
            [
                'id' => 13830,
                'key' => 'affiliate_cookies_enabled',
                'value' => '0',
            ],
            [
                'id' => 13831,
                'key' => 'affiliate_cookie_duration',
                'value' => '7',
            ],
            [
                'id' => 13832,
                'key' => 'billing_enabled',
                'value' => '0',
            ],
            [
                'id' => 13833,
                'key' => 'extension_hide',
                'value' => '1',
            ],
            [
                'id' => 13834,
                'key' => 'extension_enabled',
                'value' => '0',
            ],
            [
                'id' => 13835,
                'key' => 'home_enabled',
                'value' => '1',
            ],
        ];

        $stmt_settings = $pdo->prepare("INSERT IGNORE INTO `settings` (`id`, `key`, `value`) VALUES (?, ?, ?)");
        foreach ($data_settings as $row) {
            $stmt_settings->execute([
                $row['id'],
                $row['key'],
                $row['value'],
            ]);
        }

        echo "Seeding table subscription_plans...\n";
        $data_subscription_plans = [
            [
                'id' => 1,
                'name' => 'Lite',
                'amount' => '29.00',
                'normal_discount_type' => 'none',
                'normal_discount_value' => '0.00',
                'campaign_discount_type' => 'percentage',
                'campaign_discount_value' => '0.00',
                'duration_days' => 30,
                'features' => '✅ Essential features to get started quickly
✅Limited usage, perfect for beginners
✅ Basic support to keep you running',
                'is_active' => 1,
                'created_at' => '2026-04-20 11:30:15',
                'updated_at' => '2026-04-30 16:11:52',
            ],
            [
                'id' => 2,
                'name' => 'Pro',
                'amount' => '99.00',
                'normal_discount_type' => 'none',
                'normal_discount_value' => '0.00',
                'campaign_discount_type' => 'percentage',
                'campaign_discount_value' => '0.00',
                'duration_days' => 30,
                'features' => '✅ Advanced features for growing users
✅ Higher limits & better performance
✅ Priority support for faster help',
                'is_active' => 1,
                'created_at' => '2026-04-20 12:00:22',
                'updated_at' => '2026-04-30 16:12:17',
            ],
            [
                'id' => 3,
                'name' => 'Biz',
                'amount' => '299.00',
                'normal_discount_type' => 'none',
                'normal_discount_value' => '0.00',
                'campaign_discount_type' => 'percentage',
                'campaign_discount_value' => '0.00',
                'duration_days' => 30,
                'features' => '✅ Full access to all premium features
✅ Unlimited or high-tier usage capacity
✅ Dedicated support & business-level reliability',
                'is_active' => 1,
                'created_at' => '2026-04-20 12:01:48',
                'updated_at' => '2026-04-30 16:12:36',
            ],
        ];

        $stmt_subscription_plans = $pdo->prepare("INSERT IGNORE INTO `subscription_plans` (`id`, `name`, `amount`, `normal_discount_type`, `normal_discount_value`, `campaign_discount_type`, `campaign_discount_value`, `duration_days`, `features`, `is_active`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($data_subscription_plans as $row) {
            $stmt_subscription_plans->execute([
                $row['id'],
                $row['name'],
                $row['amount'],
                $row['normal_discount_type'],
                $row['normal_discount_value'],
                $row['campaign_discount_type'],
                $row['campaign_discount_value'],
                $row['duration_days'],
                $row['features'],
                $row['is_active'],
                $row['created_at'],
                $row['updated_at'],
            ]);
        }

        // Table subscriptions is empty, skipped.

        // Table support_tickets is empty, skipped.

        // Table traffic_logs is empty, skipped.

        // No user accounts are seeded: every install would share the same sign-in.
        // Make the first admin with: php create-admin.php

        $pdo->exec('SET FOREIGN_KEY_CHECKS=1;');
        echo "All tables seeded successfully!\n";
    }
};
