<?php
require_once __DIR__ . '/../app/bootstrap.php';

logout_account();
flash('info', 'You have been logged out of your alumni account.');
redirect('index.php');
