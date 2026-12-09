<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$user = require_login();
redirect(role_dashboard_path($user['role']));
