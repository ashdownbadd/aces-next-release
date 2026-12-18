<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);

require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';

use App\Features\Ledger\Controllers\LedgerController;

function assertRouteCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$routesPath = $root . '/routes/web.php';
$controllerPath = $root . '/app/Features/Ledger/Controllers/LedgerController.php';
$viewPath = $root . '/resources/views/ledger/general.php';

$routesSource = file_get_contents($routesPath);
$controllerSource = file_get_contents($controllerPath);

assertRouteCheck($routesSource !== false, 'Could not read routes/web.php.');
assertRouteCheck($controllerSource !== false, 'Could not read LedgerController.php.');

$routePattern = '~\$router->get\(\s*[\'\"]/ledger/general[\'\"]\s*,\s*\[\s*LedgerController::class\s*,\s*[\'\"]general[\'\"]\s*\]\s*,\s*\[\s*AuthMiddleware::class\s*,?\s*\]\s*,?\s*\)\s*;~s';

assertRouteCheck(
    preg_match($routePattern, $routesSource) === 1,
    'GET /ledger/general route, controller action, or authentication middleware was not found.'
);

assertRouteCheck(
    class_exists(LedgerController::class) && method_exists(LedgerController::class, 'general'),
    'LedgerController::general is missing.'
);


assertRouteCheck(
    is_file($viewPath),
    'General Ledger view resources/views/ledger/general.php is missing.'
);

assertRouteCheck(
    str_contains($controllerSource, "'ledger.general'") ||
    str_contains($controllerSource, '"ledger.general"'),
    'LedgerController::general does not reference the ledger.general view.'
);

echo PHP_EOL;
echo "==============================================" . PHP_EOL;
echo "ACES GENERAL LEDGER ROUTE TEST" . PHP_EOL;
echo "==============================================" . PHP_EOL;
echo "GET /ledger/general route and auth middleware ✓" . PHP_EOL;
echo "LedgerController::general exists               ✓" . PHP_EOL;
echo "General Ledger view exists                     ✓" . PHP_EOL;
echo "Controller references ledger.general view      ✓" . PHP_EOL;
echo "==============================================" . PHP_EOL;
echo "ACES GENERAL LEDGER ROUTE TEST: PASS" . PHP_EOL;
echo "==============================================" . PHP_EOL;
