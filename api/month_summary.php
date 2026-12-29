<?php
// GET month_summary.php   with header   X-API-Key: <your key>
// Returns the current month's target and sales as JSON, in total and per AR.

ini_set('display_errors', '0');
header('Content-Type: application/json');
header('Cache-Control: no-store, private');
header('Vary: X-API-Key');

function respond($status, array $body)
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

// The config file sits OUTSIDE the web root:
//   Cloudways: private_html/nas_api_config.php (private_html is next to public_html)
//   WAMP:      C:\wamp64\nas_api_config.php
$aboveWebRoot = dirname($_SERVER['DOCUMENT_ROOT']);
$configFile = $aboveWebRoot . '/private_html/nas_api_config.php';
if (!is_file($configFile)) {
    $configFile = $aboveWebRoot . '/nas_api_config.php';
}
if (!is_file($configFile)) {
    error_log('month_summary: config not found at ' . $configFile);
    respond(500, ['error' => 'Server not configured']);
}
$config = require $configFile;

if (strlen($config['api_key']) < 32) {
    error_log('month_summary: api_key is not set or is shorter than 32 characters');
    respond(500, ['error' => 'Server not configured']);
}
// Cloudways handles HTTPS in a proxy in front of PHP, which reports it in X-Forwarded-Proto
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
if ($config['require_https'] && !$isHttps) {
    respond(403, ['error' => 'HTTPS required']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}
$sentKey = isset($_SERVER['HTTP_X_API_KEY']) ? $_SERVER['HTTP_X_API_KEY'] : '';
if (!hash_equals($config['api_key'], $sentKey)) {
    respond(401, ['error' => 'Unauthorized']);
}

$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
$start = $today->modify('first day of this month');
$next  = $start->modify('+1 month');

try {
    $db = new PDO($config['db_dsn'], $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $q = $db->prepare('SELECT ar_id, SUM(target) AS target FROM target_ultra
                       WHERE `year` = ? AND `month` = ?
                       GROUP BY ar_id ORDER BY ar_id');
    $q->execute([(int) $start->format('Y'), (int) $start->format('n')]);
    $targetByAr = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $targetByAr[] = ['ar_id' => (int) $row['ar_id'], 'target' => (int) $row['target']];
    }

    // deleted is NULL on live rows and 1 on deleted ones
    $q = $db->prepare('SELECT ar_id, COALESCE(SUM(qty), 0) AS qty FROM nas_sale
                       WHERE entry_date >= ? AND entry_date < ? AND COALESCE(deleted, 0) = 0
                       GROUP BY ar_id ORDER BY ar_id');
    $q->execute([$start->format('Y-m-d'), $next->format('Y-m-d')]);
    $salesByAr = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $salesByAr[] = ['ar_id' => (int) $row['ar_id'], 'qty' => (int) $row['qty']];
    }
} catch (PDOException $e) {
    error_log('month_summary: ' . $e->getMessage());
    respond(500, ['error' => 'Database error']);
}

respond(200, [
    'month'       => $start->format('Y-m'),
    'as_of'       => $today->format('Y-m-d'),
    // null means no targets have been entered for this month
    'target'      => $targetByAr ? array_sum(array_column($targetByAr, 'target')) : null,
    'sales_qty'   => array_sum(array_column($salesByAr, 'qty')),
    'target_by_ar' => $targetByAr,
    'sales_by_ar' => $salesByAr,
]);
