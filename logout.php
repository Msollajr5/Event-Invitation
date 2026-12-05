<?php
require_once __DIR__ . '/config/db.php';
sec_log_event('AUTH_LOGOUT', 'success');
sec_destroy_session(true);
header('Location: login.php');
exit;
