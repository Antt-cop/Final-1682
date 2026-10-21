<?php
require_once __DIR__ . '/../bootstrap.php';
require_once ROOT_PATH . '/app/services/NotificationService.php';

use App\Services\NotificationService;

$service = new NotificationService();

echo "=== TESTING NOTIFICATION SERVICE ON ORDER #13 ===\n";
$result = $service->sendOrderDeliveringEmail(13, true);
print_r($result);
