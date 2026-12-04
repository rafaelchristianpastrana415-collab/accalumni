<?php
require_once __DIR__ . '/../../app/bootstrap.php';

logout_admin();
flash('success', 'You have been logged out of the admin panel.');
redirect('admin/login.php');
