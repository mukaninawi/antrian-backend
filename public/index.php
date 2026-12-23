<?php

use DI\Container;
use Slim\Factory\AppFactory;
use App\Database\Connection;

require __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

$container = new Container();

$container->set(PDO::class, function () {
    return Connection::connect();
});

AppFactory::setContainer($container);

$app = AppFactory::create();

// Add this if your project is in a subfolder like /backend/
// Slim\Factory\ServerRequestCreatorFactory::create();
// $app->setBasePath('/backend');

// 1. Body Parsing & Routing
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

// 2. Error Middleware (diatur debug true agar pesan error aslinya terlihat)
$app->addErrorMiddleware(true, true, true);

// 3. CORS Middleware (Ditaruh paling bawah agar menjadi lapisan terluar / outermost layer)
// Tambahkan CORS Middleware
$app->add(function ($request, $handler) {
    $response = $handler->handle($request);
    return $response
        ->withHeader('Access-Control-Allow-Origin', '*')
        ->withHeader('Access-Control-Allow-Headers', 'X-Requested-With, Content-Type, Accept, Origin, Authorization')
        ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, PATCH, OPTIONS')
        ->withHeader('Access-Control-Allow-Credentials', 'true');
});

// Tes Koneksi Database
try {
    $pdo = Connection::connect();
} catch (\Exception $e) {
    die("Koneksi Database Gagal: " . $e->getMessage());
}

// Muat Routes
(require __DIR__ . '/../routes/api-v3.php')($app, $container);

// Tangani preflight request (OPTIONS) secara global
$app->options('/{routes:.+}', function ($request, $response, $args) {
    return $response;
});

$app->run();