<?php
/**
 * Login protection, part of the feature Security Settings: captcha.php, limit.php, admin.php (the fields and their
 * cleaning). The hidden login address is in ../login-url-security.php. Docs: docs/login.md.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/limit.php';
require_once __DIR__ . '/captcha.php';
require_once __DIR__ . '/admin.php';

SNN_Login_Limit::init();
SNN_Login_Captcha::init();
SNN_Login_Admin::init();
