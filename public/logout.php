<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/index.php');
}

verify_csrf();
logout_user();
set_flash('success', 'You have been signed out.');
redirect('/login.php');
