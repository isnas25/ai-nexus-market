<?php
/**
 * Common Bootstrap for Public Pages
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/repositories.php';

start_secure_session();
