<?php
$license = getenv('WHMCS_LICENSE_KEY') ?: '';

$db_host = 'mysql-server';
$db_port = '3306';
$db_username = 'whmcs_user';
$db_password = getenv('WHMCS_DB_PASSWORD') ?: '';
$db_name = 'whmcs_db';

$mysql_charset = 'utf8mb4';
$templates_compiledir = 'templates_c';

$cc_encryption_hash = getenv('WHMCS_CC_ENCRYPTION_HASH') ?: '';

$systemurl = 'http://47.84.242.200/billing/';

$display_errors = false;
