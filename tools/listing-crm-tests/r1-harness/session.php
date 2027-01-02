<?php require_once __DIR__ . '/../../app/bootstrap.php'; echo json_encode(['csrf_token' => $_SESSION['csrf_token']]);
