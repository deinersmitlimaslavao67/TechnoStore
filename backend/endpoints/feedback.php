<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';

use App\Controllers\FeedbackController;

FeedbackController::handle();
