<?php
// ============================================================
//  SBMS - SMS Configuration
// ============================================================
// Drivers:
// - twilio: sends real SMS via Twilio API
// - log: writes SMS to local log file (development fallback)

define('SMS_DRIVER', 'twilio'); // twilio | log

define('SMS_COUNTRY_CODE', '+91'); // Used when user enters 10-digit Indian numbers

// Twilio settings (required only when SMS_DRIVER = 'twilio')
define('TWILIO_ACCOUNT_SID', '');
define('TWILIO_AUTH_TOKEN', '');
define('TWILIO_FROM_NUMBER', ''); // Example: +14155552671
