<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (user()) audit_log('logout', 'auth', (int)user()['id'], (string)(user()['email'] ?? ''), 'Logout');
sec_logout_and_go('bye');
