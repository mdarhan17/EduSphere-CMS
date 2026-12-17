<?php
// Convenience entry point: sends each user to their role dashboard.
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
redirect(dashboard_url());
