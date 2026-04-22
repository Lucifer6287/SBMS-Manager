<?php
// ============================================================
//  SBMS - Mail Configuration (SMTP)
// ============================================================
// Gmail SMTP setup:
// 1) Enable 2-Step Verification on your Google account.
// 2) Create an App Password (Google Account -> Security -> App Passwords).
// 3) Set MAIL_USERNAME to your Gmail address.
// 4) Set MAIL_PASSWORD to the 16-character App Password (letters only, no spaces).

define('MAIL_DRIVER', 'smtp'); // smtp | auto | mail

define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_ENCRYPTION', 'tls'); // tls | ssl | none

define('MAIL_USERNAME', ''); // ex: yourname@gmail.com
define('MAIL_PASSWORD', ''); // Gmail App Password (not normal Gmail password)

define('MAIL_FROM_ADDRESS', ''); // usually same as MAIL_USERNAME
define('MAIL_FROM_NAME', 'SBMS Support');

// auto mode behavior:
// - If SMTP credentials are provided, SMTP will be used.
// - Otherwise PHP mail() will be used.
