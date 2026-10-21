<?php
$urls = [
    "http://localhost/dongkhoistore/admin/disputes.php",
    "http://localhost/dongkhoistore/admin/orders.php",
    "http://localhost/dongkhoistore/admin/dashboard.php",
    "http://localhost/dongkhoistore/public/messages.php?tab=tickets",
    "http://localhost/dongkhoistore/public/tracking.php",
    "http://localhost/dongkhoistore/public/my-account.php"
];
foreach ($urls as $u) {
    $h = @get_headers($u);
    echo $u . " => " . ($h ? $h[0] : "FAILED") . PHP_EOL;
}
