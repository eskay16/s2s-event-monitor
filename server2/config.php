<?php
define('SERVER1_BASE_URL', 'http://93.115.28.110');
define('API_KEY',          'APIKey12345');   // Must match server1/config.php

define('ARCHIVE_BASE_DIR', __DIR__ . '/archives/');
define('STATE_FILE',       __DIR__ . '/state/processed.json');
define('LOG_FILE',         __DIR__ . '/logs/monitor.log');

// Email settings (PHPMailer via Gmail SMTP)
define('SMTP_HOST',    'smtp.gmail.com');
define('SMTP_PORT',    465);
define('SMTP_USER',    'aalmantass1112@gmail.com');
define('SMTP_PASS',    'zqlq aazg zslt umze');
define('NOTIFY_EMAILS', ['santausng@gmail.com', 'quwamodefemi@gmail.com']);
define('FROM_NAME',    'S2S Monitor');