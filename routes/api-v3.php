<?php
// Set timezone ke Asia/Jakarta (WIB - UTC+7)
date_default_timezone_set('Asia/Jakarta');

use Slim\App;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Container\ContainerInterface;

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\FilePrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\EscposImage;

return function (App $app, ContainerInterface $container) {   

    // Helper function untuk menulis data event ke sse_event.json beserta timestamp otomatis
    $writeEvent = function(array $data) {
        $storageFile = __DIR__ . '/../storage/sse_event.json';
        if (!is_dir(dirname($storageFile))) {
            mkdir(dirname($storageFile), 0777, true);
        }
        // Tambahkan timestamp saat event ditulis agar frontend polling mendeteksi perubahan
        $data['timestamp'] = microtime(true) * 1000; 
        file_put_contents($storageFile, json_encode($data));
    };

    // Helper function untuk mencatat riwayat status antrian ke tabel queue_logs
    $logQueueStatus = function(\PDO $pdo, int $queueId, ?int $counterId, ?int $userId, string $status, ?string $notes = null) {
        // Tutup log sebelumnya yang masih terbuka (ended_at IS NULL)
        $stmtClose = $pdo->prepare("UPDATE queue_logs SET ended_at = NOW() WHERE queue_id = ? AND ended_at IS NULL");
        $stmtClose->execute([$queueId]);

        // Jika status akhir (completed / skipped), langsung set ended_at = NOW() sebagai timestamp akhir
        if (in_array($status, ['completed', 'skipped'], true)) {
            $stmtInsert = $pdo->prepare("
                INSERT INTO queue_logs (queue_id, counter_id, user_id, status, started_at, ended_at, notes)
                VALUES (?, ?, ?, ?, NOW(), NOW(), ?)
            ");
            $stmtInsert->execute([$queueId, $counterId, $userId, $status, $notes]);
        } else {
            // Untuk status berjalan (calling / serving), biarkan ended_at NULL sampai berpindah status
            $stmtInsert = $pdo->prepare("
                INSERT INTO queue_logs (queue_id, counter_id, user_id, status, started_at, ended_at, notes)
                VALUES (?, ?, ?, ?, NOW(), NULL, ?)
            ");
            $stmtInsert->execute([$queueId, $counterId, $userId, $status, $notes]);
        }
    };

    // Fungsi helper tanggal Indonesia
    function formatTanggalIndonesian($datetime = 'now') {
        $timestamp = is_numeric($datetime) ? $datetime : strtotime($datetime);
        
        // Inisialisasi IntlDateFormatter untuk Bahasa Indonesia
        $formatter = new \IntlDateFormatter(
            'id_ID', 
            \IntlDateFormatter::LONG, 
            \IntlDateFormatter::NONE,
            'Asia/Jakarta',
            \IntlDateFormatter::GREGORIAN,
            'EEEE, d MMMM yyyy' // Contoh hasil: Senin, 9 November 2026
        );

        return $formatter->format($timestamp);
    }

    function resetQueues(PDO $pdo, string $timezone = 'Asia/Jakarta', bool $deleteOldRows = false): int
    {
        $tz = new DateTimeZone($timezone);
        $today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');

        if ($deleteOldRows) {
            // Hapus seluruh baris antrian dari hari-hari sebelumnya
            $stmt = $pdo->prepare("DELETE FROM queues WHERE DATE(created_at) < :today");
            $stmt->execute(['today' => $today]);
            return $stmt->rowCount();
        }

        // Lebih aman untuk laporan/histori: selesaikan antrian hari lalu yang masih menggantung
        $stmt = $pdo->prepare("
            UPDATE queues
            SET status = 'completed',
                completed_at = COALESCE(completed_at, NOW())
            WHERE DATE(created_at) < :today
            AND status IN ('waiting', 'calling', 'serving')
        ");
        $stmt->execute(['today' => $today]);

        return $stmt->rowCount();
    }

    $app->post('/api/queue/reset-daily', function (Request $request, Response $response, array $args) use ($container) {
        try {
            /** @var PDO $pdo */
            $pdo = $container->get(PDO::class);

            $affected = resetQueues($pdo, 'Asia/Jakarta', false);

            $payload = json_encode([
                'success' => true,
                'message' => 'Pengecekan/reset antrian harian selesai',
                'affected_rows' => $affected
            ]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            $payload = json_encode(['success' => false, 'message' => $e->getMessage()]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // 1. Endpoint Ambil Tiket (Dipanggil oleh Display Touchscreen)
    $app->post('/api/queue/take', function (Request $request, Response $response, array $args) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true);
        $categoryId = $data['category_id'] ?? null;

        if (!$categoryId) {
            $payload = json_encode(['success' => false, 'message' => 'Category ID diperlukan']);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            $pdo = $container->get(PDO::class);
            $stmtCat = $pdo->prepare("SELECT code, name FROM categories WHERE id = ?");
            $stmtCat->execute([$categoryId]);
            $category = $stmtCat->fetch(\PDO::FETCH_ASSOC);

            if (!$category) {
                throw new \Exception('Kategori tidak ditemukan');
            }

            $stmtMax = $pdo->prepare("SELECT MAX(queue_number) as max_num FROM queues WHERE category_id = ? AND DATE(created_at) = CURDATE()");
            $stmtMax->execute([$categoryId]);
            $resultMax = $stmtMax->fetch(\PDO::FETCH_ASSOC);
            
            $nextNumber = ($resultMax['max_num'] ?? 0) + 1;
            $fullCode = $category['code'] . '-' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

            $stmtInsert = $pdo->prepare("INSERT INTO queues (category_id, queue_number, full_code, status, created_at) VALUES (?, ?, ?, 'waiting', NOW())");
            $stmtInsert->execute([$categoryId, $nextNumber, $fullCode]);

            $ticketId = $pdo->lastInsertId();

            $payload = json_encode([
                'success' => true,
                'message' => 'Berhasil mengambil tiket',
                'ticket' => [
                    'id' => $ticketId,
                    'full_code' => $fullCode,
                    'category_name' => $category['name'],
                    'number' => $nextNumber
                ]
            ]);

            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(201);

        } catch (\Exception $e) {
            $payload = json_encode(['success' => false, 'message' => $e->getMessage()]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // 2. Endpoint Panggil Antrian Selanjutnya (Dipanggil Web Loket)
    $app->post('/api/queue/call-next', function (Request $request, Response $response, array $args) use ($container, $writeEvent, $logQueueStatus) {
        $data = json_decode($request->getBody()->getContents(), true) ?? [];
        $counterId = $data['counter_id'] ?? null;

        if (!$counterId) {
            $payload = json_encode(['success' => false, 'message' => 'Counter ID diperlukan']);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            $pdo = $container->get(PDO::class);
            $pdo->beginTransaction();

            // 1. Ambil info loket, petugas, dan kategori yang di-assign ke loket ini
            $stmtCounter = $pdo->prepare("
                SELECT cnt.name, cnt.user_id, cnt.category_id, cat.code AS category_code
                FROM counters cnt
                LEFT JOIN categories cat ON cnt.category_id = cat.id
                WHERE cnt.id = ?
            ");
            $stmtCounter->execute([$counterId]);
            $counter = $stmtCounter->fetch(\PDO::FETCH_ASSOC);

            if (!$counter) {
                $pdo->rollBack();
                $payload = json_encode(['success' => false, 'message' => 'Loket tidak ditemukan']);
                $response->getBody()->write($payload);
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $counterName = $counter['name'] ?? 'Loket';
            $counterUserId = !empty($counter['user_id']) ? (int)$counter['user_id'] : null;
            $assignedCategoryId = !empty($counter['category_id']) ? (int)$counter['category_id'] : null;
            $assignedCategoryCode = $counter['category_code'] ?? null;

            // 2. Selesaikan otomatis antrian aktif sebelumnya di loket ini (jika masih calling/serving)
            $stmtActive = $pdo->prepare("SELECT id FROM queues WHERE counter_id = ? AND status IN ('calling', 'serving')");
            $stmtActive->execute([$counterId]);
            $activeQueues = $stmtActive->fetchAll(\PDO::FETCH_ASSOC);

            foreach ($activeQueues as $activeQueue) {
                $stmtComplete = $pdo->prepare("UPDATE queues SET status = 'completed', completed_at = NOW() WHERE id = ?");
                $stmtComplete->execute([$activeQueue['id']]);
                $logQueueStatus($pdo, (int)$activeQueue['id'], (int)$counterId, $counterUserId, 'completed', 'Auto-completed saat memanggil antrian berikutnya');
            }

            // 3. Ambil antrian 'waiting' hari ini — dikunci ke category_id loket jika sudah di-set
            $sql = "
                SELECT q.*, c.name AS category_name, c.code AS category_code
                FROM queues q
                JOIN categories c ON q.category_id = c.id
                WHERE q.status = 'waiting'
                AND DATE(q.created_at) = CURDATE()
            ";
            $params = [];

            if ($assignedCategoryId !== null) {
                $sql .= " AND q.category_id = ?";
                $params[] = $assignedCategoryId;
            }

            $sql .= " ORDER BY q.created_at ASC LIMIT 1";

            $stmtNext = $pdo->prepare($sql);
            $stmtNext->execute($params);
            $nextQueue = $stmtNext->fetch(\PDO::FETCH_ASSOC);

            if (!$nextQueue) {
                $pdo->commit();
                $payload = json_encode([
                    'success' => true,
                    'message' => $assignedCategoryCode
                        ? "Antrian kategori {$assignedCategoryCode} sudah habis"
                        : 'Antrian sudah habis',
                    'queue' => null
                ]);
                $response->getBody()->write($payload);
                return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
            }

            $stmtUpdate = $pdo->prepare("
                UPDATE queues 
                SET status = 'calling', counter_id = ?, called_at = NOW() 
                WHERE id = ?
            ");
            $stmtUpdate->execute([$counterId, $nextQueue['id']]);

            // Catat log status 'calling'
            $logQueueStatus($pdo, (int)$nextQueue['id'], (int)$counterId, $counterUserId, 'calling', 'Panggilan pertama');

            $pdo->commit();

            // Tulis event NEW_CALL dengan timestamp
            $writeEvent([
                'type' => 'NEW_CALL',
                'code' => $nextQueue['full_code'],
                'counter_id' => (int)$counterId,
                'counter_name' => $counterName,
                'category_name' => $nextQueue['category_name'],
                'category_code' => $nextQueue['category_code']
            ]);

            $payload = json_encode([
                'success' => true,
                'message' => 'Berhasil memanggil antrian selanjutnya',
                'queue' => [
                    'id' => $nextQueue['id'],
                    'full_code' => $nextQueue['full_code'],
                    'category_name' => $nextQueue['category_name'],
                    'category_code' => $nextQueue['category_code'],
                    'status' => 'calling'
                ]
            ]);

            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $payload = json_encode(['success' => false, 'message' => 'Gagal memanggil antrian: ' . $e->getMessage()]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Endpoint Opsional: Ubah Status ke Serving (Mulai Melayani Pelanggan)
    $app->post('/api/queue/serve', function (Request $request, Response $response, array $args) use ($container, $logQueueStatus) {
        $data = json_decode($request->getBody()->getContents(), true);
        $queueId = $data['queue_id'] ?? null;

        if (!$queueId) {
            $payload = json_encode(['success' => false, 'message' => 'Queue ID diperlukan']);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            $pdo = $container->get(PDO::class);
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT q.*, cnt.user_id as counter_user_id
                FROM queues q
                LEFT JOIN counters cnt ON q.counter_id = cnt.id
                WHERE q.id = ?
                LIMIT 1
            ");
            $stmt->execute([$queueId]);
            $queue = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$queue) {
                $pdo->rollBack();
                $payload = json_encode(['success' => false, 'message' => 'Antrian tidak ditemukan.']);
                $response->getBody()->write($payload);
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $stmtUpdate = $pdo->prepare("UPDATE queues SET status = 'serving' WHERE id = ?");
            $stmtUpdate->execute([$queueId]);

            $counterId = !empty($queue['counter_id']) ? (int)$queue['counter_id'] : null;
            $userId = !empty($queue['counter_user_id']) ? (int)$queue['counter_user_id'] : null;
            $logQueueStatus($pdo, (int)$queueId, $counterId, $userId, 'serving', 'Mulai melayani pelanggan');

            $pdo->commit();

            $payload = json_encode([
                'success' => true,
                'message' => 'Status antrian ' . $queue['full_code'] . ' berubah menjadi serving.',
                'queue' => ['id' => $queue['id'], 'full_code' => $queue['full_code'], 'status' => 'serving']
            ]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $payload = json_encode(['success' => false, 'message' => 'Gagal mengubah status ke serving: ' . $e->getMessage()]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // 3. Handle Preflight OPTIONS untuk SSE
    $app->options('/api/events', function (Request $request, Response $response, array $args) {
        return $response
            ->withHeader('Access-Control-Allow-Origin', '*')
            ->withHeader('Access-Control-Allow-Headers', 'X-Requested-With, Content-Type, Accept, Origin, Authorization')
            ->withHeader('Access-Control-Allow-Methods', 'GET, OPTIONS')
            ->withStatus(200);
    });

    // Real-time Event Stream (SSE) - FrankenPHP Optimized
    $app->get('/api/events', function (Request $request, Response $response, array $args) use ($container) {
        
        if (!headers_sent()) {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
            header('Content-Type: text/event-stream');
            header('Cache-Control: no-cache');
            header('Connection: keep-alive');
            header('X-Accel-Buffering: no');
        }

        set_time_limit(0);
        @ini_set('display_errors', '0');

        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        flush();

        $eventFile = __DIR__ . '/../storage/sse_event.json';
        $storageDir = dirname($eventFile);
        if (!is_dir($storageDir)) {
            mkdir($storageDir, 0777, true);
        }

        // Kirim sinyal koneksi awal berhasil
        echo "data: " . json_encode(['type' => 'CONNECTED']) . "\n\n";
        flush();

        $lastHash = '';
        if (file_exists($eventFile)) {
            $lastHash = md5(file_get_contents($eventFile));
        }

        $timeout = 25; // Batas waktu siklus worker FrankenPHP
        $start = time();

        while (time() - $start < $timeout) {
            if (connection_aborted()) {
                break;
            }

            try {
                if (file_exists($eventFile)) {
                    $content = file_get_contents($eventFile);
                    $hash = md5($content);

                    if ($hash !== $lastHash) {
                        $lastHash = $hash;
                        echo "data: " . $content . "\n\n";
                        flush();
                    }
                }

                // Kirim ping berkala
                echo ": ping\n\n";
                flush();
            } catch (\Exception $e) {
                echo "data: " . json_encode(['error' => $e->getMessage()]) . "\n\n";
                flush();
            }

            usleep(1000000);
        }

        exit;
    });

    // Endpoint Polling Short Extended Display
    $app->get('/api/latest-call', function (Request $request, Response $response, array $args) {
        $eventFile = __DIR__ . '/../storage/sse_event.json';

        if (file_exists($eventFile)) {
            $content = file_get_contents($eventFile);
            $data = json_decode($content, true);
            
            if (!isset($data['timestamp'])) {
                $data['timestamp'] = filemtime($eventFile) * 1000;
            }
        } else {
            $data = [
                'type' => 'IDLE',
                'code' => null,
                'counter_id' => null,
                'counter_name' => null,
                'timestamp' => time() * 1000
            ];
        }

        $response->getBody()->write(json_encode($data));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    });

    // Endpoint: Recall
    $app->post('/api/queue/recall', function (Request $request, Response $response, array $args) use ($container, $writeEvent, $logQueueStatus) {
        $data = json_decode($request->getBody()->getContents(), true);
        $queueId = $data['queue_id'] ?? null;

        if (!$queueId) {
            $payload = json_encode(['success' => false, 'message' => 'Queue ID diperlukan']);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            $pdo = $container->get(PDO::class);
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT q.*, c.name as category_name, cnt.name as counter_name, cnt.user_id as counter_user_id
                FROM queues q
                JOIN categories c ON q.category_id = c.id
                JOIN counters cnt ON q.counter_id = cnt.id
                WHERE q.id = ?
                LIMIT 1
            ");
            $stmt->execute([$queueId]);
            $queue = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$queue) {
                $pdo->rollBack();
                $payload = json_encode(['success' => false, 'message' => 'Antrian tidak ditemukan.']);
                $response->getBody()->write($payload);
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $stmtUpdate = $pdo->prepare("UPDATE queues SET called_at = NOW() WHERE id = ?");
            $stmtUpdate->execute([$queue['id']]);

            // Catat log recall (menutup interval sebelumnya & membuka interval calling baru)
            $counterId = !empty($queue['counter_id']) ? (int)$queue['counter_id'] : null;
            $userId = !empty($queue['counter_user_id']) ? (int)$queue['counter_user_id'] : null;
            $logQueueStatus($pdo, (int)$queue['id'], $counterId, $userId, 'calling', 'Recall / Panggil ulang');

            $pdo->commit();

            // Tulis event RECALL dengan timestamp
            $writeEvent([
                'type' => 'RECALL',
                'code' => $queue['full_code'],
                'counter_id' => (int)$queue['counter_id'],
                'counter_name' => $queue['counter_name'],
                'category_name' => $queue['category_name']
            ]);

            $payload = json_encode([
                'success' => true,
                'message' => 'Berhasil memanggil ulang antrian ' . $queue['full_code'],
                'queue' => [
                    'id' => $queue['id'],
                    'full_code' => $queue['full_code'],
                    'category_name' => $queue['category_name'],
                    'status' => $queue['status']
                ]
            ]);

            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $payload = json_encode(['success' => false, 'message' => 'Gagal memanggil ulang: ' . $e->getMessage()]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Endpoint: Categories
    $app->get('/api/categories', function (Request $request, Response $response, array $args) use ($container) {
        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->query("SELECT id, code, name, description FROM categories WHERE is_active = 1  ORDER BY id ASC");
            $categories = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $payload = json_encode(['success' => true, 'data' => $categories]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $errorPayload = json_encode(['success' => false, 'message' => 'Gagal memuat kategori: ' . $e->getMessage(), 'data' => []]);
            $response->getBody()->write($errorPayload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Endpoint: Active Queue
    $app->get('/api/counters/{id}/active-queue', function (Request $request, Response $response, array $args) use ($container) {
        $counterId = $args['id'];

        try {
            $pdo = $container->get(PDO::class);

            $stmt = $pdo->prepare("
                SELECT q.*, c.name as category_name 
                FROM queues q
                JOIN categories c ON q.category_id = c.id
                WHERE q.counter_id = ? AND q.status IN ('calling', 'serving')
                ORDER BY q.called_at DESC
                LIMIT 1
            ");
            $stmt->execute([$counterId]);
            $queue = $stmt->fetch(\PDO::FETCH_ASSOC);

            $payload = json_encode([
                'success' => true,
                'queue' => $queue ? [
                    'id' => $queue['id'],
                    'full_code' => $queue['full_code'],
                    'category_name' => $queue['category_name'],
                    'status' => $queue['status']
                ] : null
            ]);

            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $payload = json_encode(['success' => false, 'message' => 'Gagal memuat status antrian: ' . $e->getMessage()]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Endpoint: Complete (Selesai)
    $app->post('/api/queue/complete', function (Request $request, Response $response, array $args) use ($container, $writeEvent, $logQueueStatus) {
        $data = json_decode($request->getBody()->getContents(), true);
        $queueId = $data['queue_id'] ?? null;

        if (!$queueId) {
            $payload = json_encode(['success' => false, 'message' => 'Queue ID diperlukan']);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            $pdo = $container->get(PDO::class);
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT q.*, c.name as category_name, cnt.name as counter_name, cnt.user_id as counter_user_id
                FROM queues q
                JOIN categories c ON q.category_id = c.id
                LEFT JOIN counters cnt ON q.counter_id = cnt.id
                WHERE q.id = ?
                LIMIT 1
            ");
            $stmt->execute([$queueId]);
            $queue = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$queue) {
                $pdo->rollBack();
                $payload = json_encode(['success' => false, 'message' => 'Antrian tidak ditemukan.']);
                $response->getBody()->write($payload);
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $stmtUpdate = $pdo->prepare("UPDATE queues SET status = 'completed', completed_at = NOW() WHERE id = ?");
            $stmtUpdate->execute([$queueId]);

            // Tutup log sebelumnya dan simpan status akhir 'completed'
            $counterId = !empty($queue['counter_id']) ? (int)$queue['counter_id'] : null;
            $userId = !empty($queue['counter_user_id']) ? (int)$queue['counter_user_id'] : null;
            $logQueueStatus($pdo, (int)$queueId, $counterId, $userId, 'completed', 'Pelayanan selesai');

            $pdo->commit();

            // Tulis event COMPLETE dengan tipe terpisah agar Extended Display tidak membunyikan TTS
            $writeEvent([
                'type' => 'COMPLETE',
                'code' => $queue['full_code'],
                'counter_id' => (int)($queue['counter_id'] ?? 0),
                'counter_name' => $queue['counter_name'] ?? 'Loket'
            ]);

            $payload = json_encode([
                'success' => true,
                'message' => 'Antrian ' . $queue['full_code'] . ' telah diselesaikan.',
                'queue' => ['id' => $queue['id'], 'full_code' => $queue['full_code'], 'status' => 'completed']
            ]);

            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $payload = json_encode(['success' => false, 'message' => 'Gagal menyelesaikan antrian: ' . $e->getMessage()]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Endpoint: Skip (Lewati)
    $app->post('/api/queue/skip', function (Request $request, Response $response, array $args) use ($container, $writeEvent, $logQueueStatus) {
        $data = json_decode($request->getBody()->getContents(), true);
        $queueId = $data['queue_id'] ?? null;

        if (!$queueId) {
            $payload = json_encode(['success' => false, 'message' => 'Queue ID diperlukan']);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            $pdo = $container->get(PDO::class);
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT q.*, c.name as category_name, cnt.name as counter_name, cnt.user_id as counter_user_id
                FROM queues q
                JOIN categories c ON q.category_id = c.id
                LEFT JOIN counters cnt ON q.counter_id = cnt.id
                WHERE q.id = ?
                LIMIT 1
            ");
            $stmt->execute([$queueId]);
            $queue = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$queue) {
                $pdo->rollBack();
                $payload = json_encode(['success' => false, 'message' => 'Antrian tidak ditemukan.']);
                $response->getBody()->write($payload);
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $stmtUpdate = $pdo->prepare("UPDATE queues SET status = 'skipped', completed_at = NOW() WHERE id = ?");
            $stmtUpdate->execute([$queueId]);

            // Tutup log sebelumnya dan simpan status akhir 'skipped'
            $counterId = !empty($queue['counter_id']) ? (int)$queue['counter_id'] : null;
            $userId = !empty($queue['counter_user_id']) ? (int)$queue['counter_user_id'] : null;
            $logQueueStatus($pdo, (int)$queueId, $counterId, $userId, 'skipped', 'Antrian dilewati (tidak hadir)');

            $pdo->commit();

            // Tulis event SKIP dengan tipe terpisah agar Extended Display tidak membunyikan TTS
            $writeEvent([
                'type' => 'SKIP',
                'code' => $queue['full_code'],
                'counter_id' => (int)($queue['counter_id'] ?? 0),
                'counter_name' => $queue['counter_name'] ?? 'Loket'
            ]);

            $payload = json_encode([
                'success' => true,
                'message' => 'Antrian ' . $queue['full_code'] . ' telah dilewati.',
                'queue' => ['id' => $queue['id'], 'full_code' => $queue['full_code'], 'status' => 'skipped']
            ]);

            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $payload = json_encode(['success' => false, 'message' => 'Gagal melewati antrian: ' . $e->getMessage()]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    $app->get('/api/promo-videos', function (Request $request, Response $response, array $args) use ($container) {
        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->query("SELECT id, title, video_url FROM promo_videos WHERE is_active = 1 ORDER BY id ASC");
            $videos = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            if (empty($videos)) {
                $videos = [
                    ['id' => 1, 'title' => 'Default Promo', 'video_url' => '/assets/promo-video.mp4']
                ];
            }

            $payload = json_encode(['success' => true, 'data' => $videos]);
            $response->getBody()->write($payload);
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withStatus(200);

        } catch (\Exception $e) {
            $errorPayload = json_encode([
                'success' => false, 
                'message' => 'Gagal memuat video promo: ' . $e->getMessage(), 
                'data' => [
                    ['id' => 1, 'title' => 'Default Promo', 'video_url' => '/assets/promo-video.mp4']
                ]
            ]);
            $response->getBody()->write($errorPayload);
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withStatus(500);
        }
    });

    // Endpoint: Promotions (Informasi Promosi Aktif & Dalam Rentang Jadwal Tayang)
    $app->get('/api/promotions', function (Request $request, Response $response, array $args) use ($container) {
        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->query("
                SELECT id, title, subtitle, description, image_url, badge_text, display_order, start_date, end_date
                FROM promotions
                WHERE is_active = 1
                  AND (start_date IS NULL OR start_date <= NOW())
                  AND (end_date IS NULL OR end_date >= NOW())
                ORDER BY display_order ASC, id DESC
            ");
            $promotions = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $payload = json_encode(['success' => true, 'data' => $promotions]);
            $response->getBody()->write($payload);
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withStatus(200);
        } catch (\Exception $e) {
            $errorPayload = json_encode(['success' => false, 'message' => 'Gagal memuat informasi promosi: ' . $e->getMessage(), 'data' => []]);
            $response->getBody()->write($errorPayload);
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withStatus(500);
        }
    });

    $app->get('/api/running-text', function (Request $request, Response $response, array $args) use ($container) {
        try {
            /** @var PDO $pdo */
            $pdo = $container->get(PDO::class);

            $stmt = $pdo->prepare("SELECT text_content FROM running_texts WHERE is_active = 1 ORDER BY id DESC LIMIT 1");
            $stmt->execute();
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);

            $defaultText = 'Selamat Datang di Kantor Perwakilan JNE Ciliwung Surabaya — Jam Operasional: Senin - Sabtu (08:00 - 21:00 WIB)';
            $textContent = $result ? $result['text_content'] : $defaultText;

            $payload = json_encode([
                'success' => true,
                'text' => $textContent
            ]);

            $response->getBody()->write($payload);
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withStatus(200);

        } catch (\Exception $e) {
            $errorPayload = json_encode([
                'success' => false,
                'message' => 'Gagal memuat running text: ' . $e->getMessage(),
                'text' => 'Kantor Perwakilan JNE Ciliwung Surabaya'
            ]);

            $response->getBody()->write($errorPayload);
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withStatus(500);
        }
    });

    // 1. GET /api/counters (Kompatibel untuk Display & Panel Petugas)
    $app->get('/api/counters', function (Request $request, Response $response, array $args) use ($container) {
        try {
            /** @var PDO $pdo */
            $pdo = $container->get(PDO::class);
            $queryParams = $request->getQueryParams();
            $clientToken = trim((string)($queryParams['client_token'] ?? $request->getHeaderLine('X-Client-Token')));

            $stmt = $pdo->query("
                SELECT
                    c.id,
                    c.name,
                    c.category_id,
                    c.user_id,
                    c.locked_by_token,
                    TIMESTAMPDIFF(SECOND, COALESCE(c.last_heartbeat, c.locked_at), NOW()) AS idle_seconds,
                    u.nik AS user_nik,
                    u.name AS user_name,
                    u.username AS user_username
                FROM counters c
                LEFT JOIN users u ON c.user_id = u.id
                ORDER BY c.id ASC
            ");
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $counters = array_map(function (array $row) use ($clientToken) {
                $hasToken = !empty($row['locked_by_token']);
                $idleSec = $row['idle_seconds'] !== null ? (int)$row['idle_seconds'] : null;
                $isActiveLock = $hasToken && ($idleSec === null || $idleSec <= 60);

                $row['is_locked'] = $isActiveLock;
                $row['is_mine'] = $isActiveLock && $clientToken !== '' && hash_equals((string)$row['locked_by_token'], $clientToken);
                return $row;
            }, $rows);

            $payload = json_encode([
                'success' => true,
                'data' => $counters
            ]);

            $response->getBody()->write($payload);
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withStatus(200);

        } catch (\Exception $e) {
            $errorPayload = json_encode([
                'success' => false,
                'message' => 'Gagal memuat data loket: ' . $e->getMessage(),
                'data' => []
            ]);

            $response->getBody()->write($errorPayload);
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withStatus(500);
        }
    });

    // 2. POST /api/counters/claim (Kunci loket per client_token & opsional assign user_id)
    $app->post('/api/counters/claim', function (Request $request, Response $response, array $args) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true) ?? [];
        $counterId = (int)($data['counter_id'] ?? 0);
        $clientToken = trim((string)($data['client_token'] ?? ''));
        $userId = isset($data['user_id']) && $data['user_id'] !== '' ? (int)$data['user_id'] : null;

        if ($counterId <= 0 || $clientToken === '') {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Counter ID dan client_token wajib diisi'
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            /** @var PDO $pdo */
            $pdo = $container->get(PDO::class);
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    name,
                    locked_by_token,
                    TIMESTAMPDIFF(SECOND, COALESCE(last_heartbeat, locked_at), NOW()) AS idle_seconds
                FROM counters
                WHERE id = ?
                FOR UPDATE
            ");
            $stmt->execute([$counterId]);
            $counter = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$counter) {
                $pdo->rollBack();
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Loket tidak ditemukan'
                ]));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $hasOtherToken = !empty($counter['locked_by_token']) && !hash_equals((string)$counter['locked_by_token'], $clientToken);
            $idleSec = $counter['idle_seconds'] !== null ? (int)$counter['idle_seconds'] : null;
            $isLockedByOther = $hasOtherToken && ($idleSec === null || $idleSec <= 60);

            if ($isLockedByOther) {
                $pdo->rollBack();
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => "{$counter['name']} sedang digunakan oleh client lain"
                ]));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(409);
            }

            if ($userId !== null) {
                $stmtUser = $pdo->prepare("SELECT id FROM users WHERE id = ? AND is_active = 1");
                $stmtUser->execute([$userId]);
                if (!$stmtUser->fetch(\PDO::FETCH_ASSOC)) {
                    $pdo->rollBack();
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'User petugas tidak ditemukan atau nonaktif'
                    ]));
                    return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
                }

                // Lepaskan user yang sama dari loket lain
                $stmtClearUser = $pdo->prepare("UPDATE counters SET user_id = NULL WHERE user_id = ? AND id != ?");
                $stmtClearUser->execute([$userId, $counterId]);
            }

            // Lepaskan lock lama milik client_token ini pada loket lain
            $stmtReleaseOld = $pdo->prepare("
                UPDATE counters
                SET locked_by_token = NULL, locked_at = NULL, last_heartbeat = NULL
                WHERE locked_by_token = ? AND id != ?
            ");
            $stmtReleaseOld->execute([$clientToken, $counterId]);

            // Kunci loket tujuan untuk client_token ini
            $stmtClaim = $pdo->prepare("
                UPDATE counters
                SET user_id = COALESCE(?, user_id),
                    locked_by_token = ?,
                    locked_at = COALESCE(locked_at, NOW()),
                    last_heartbeat = NOW()
                WHERE id = ?
            ");
            $stmtClaim->execute([$userId, $clientToken, $counterId]);

            $pdo->commit();

            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => "Terpasang dan terkunci di {$counter['name']}",
                'counter_id' => $counterId
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Gagal mengunci loket: ' . $e->getMessage()
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // 3. POST /api/counters/heartbeat (Perbarui last_heartbeat agar lock tetap aktif)
    $app->post('/api/counters/heartbeat', function (Request $request, Response $response, array $args) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true) ?? [];
        $counterId = (int)($data['counter_id'] ?? 0);
        $clientToken = trim((string)($data['client_token'] ?? ''));

        if ($counterId <= 0 || $clientToken === '') {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Parameter tidak lengkap']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            /** @var PDO $pdo */
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->prepare("
                UPDATE counters
                SET last_heartbeat = NOW()
                WHERE id = ? AND locked_by_token = ?
            ");
            $stmt->execute([$counterId, $clientToken]);

            $response->getBody()->write(json_encode([
                'success' => true,
                'updated' => $stmt->rowCount() > 0
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Gagal memperbarui heartbeat: ' . $e->getMessage()
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // 4. POST /api/counters/release (Lepas lock & user jika token cocok)
    $app->post('/api/counters/release', function (Request $request, Response $response, array $args) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true) ?? [];
        $counterId = (int)($data['counter_id'] ?? 0);
        $clientToken = trim((string)($data['client_token'] ?? ''));

        if ($counterId <= 0 || $clientToken === '') {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Parameter tidak lengkap']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            /** @var PDO $pdo */
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->prepare("
                UPDATE counters
                SET user_id = NULL,
                    locked_by_token = NULL,
                    locked_at = NULL,
                    last_heartbeat = NULL
                WHERE id = ? AND locked_by_token = ?
            ");
            $stmt->execute([$counterId, $clientToken]);

            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Lock loket dilepas'
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Gagal melepas lock loket: ' . $e->getMessage()
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // =========================================================================
    // MANAJEMEN USERS (CASECOUNTER & ADMIN)
    // =========================================================================

    // Login Petugas / Admin
    $app->post('/api/auth/login', function (Request $request, Response $response, array $args) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true);
        $username = trim($data['username'] ?? '');
        $password = $data['password'] ?? '';

        if ($username === '' || $password === '') {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Username dan password wajib diisi']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->prepare("SELECT id, nik, name, username, password, role, is_active FROM users WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$user || !password_verify($password, $user['password'])) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'Username atau password salah']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
            }

            if ((int)$user['is_active'] !== 1) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'Akun pengguna tidak aktif']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
            }

            // Cek apakah user sedang terpasang di suatu loket
            $stmtCounter = $pdo->prepare("SELECT id, name FROM counters WHERE user_id = ? LIMIT 1");
            $stmtCounter->execute([$user['id']]);
            $assignedCounter = $stmtCounter->fetch(\PDO::FETCH_ASSOC);

            unset($user['password']);
            $user['assigned_counter'] = $assignedCounter ?: null;

            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Login berhasil',
                'user' => $user
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal login: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // List semua users (bisa filter ?role=casecounter&is_active=1)
    $app->get('/api/users', function (Request $request, Response $response, array $args) use ($container) {
        $params = $request->getQueryParams();
        $role = $params['role'] ?? null;
        $isActive = $params['is_active'] ?? null;

        try {
            $pdo = $container->get(PDO::class);
            $sql = "
                SELECT u.id, u.nik, u.name, u.username, u.role, u.is_active, u.created_at, u.updated_at,
                       c.id as counter_id, c.name as counter_name
                FROM users u
                LEFT JOIN counters c ON c.user_id = u.id
                WHERE 1=1
            ";
            $bindings = [];

            if ($role !== null && $role !== '') {
                $sql .= " AND u.role = ?";
                $bindings[] = $role;
            }
            if ($isActive !== null && $isActive !== '') {
                $sql .= " AND u.is_active = ?";
                $bindings[] = (int)$isActive;
            }

            $sql .= " ORDER BY u.name ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($bindings);
            $users = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $response->getBody()->write(json_encode(['success' => true, 'data' => $users]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal memuat data users: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Detail 1 user
    $app->get('/api/users/{id}', function (Request $request, Response $response, array $args) use ($container) {
        $id = (int)$args['id'];
        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->prepare("
                SELECT u.id, u.nik, u.name, u.username, u.role, u.is_active, u.created_at, u.updated_at,
                       c.id as counter_id, c.name as counter_name
                FROM users u
                LEFT JOIN counters c ON c.user_id = u.id
                WHERE u.id = ?
            ");
            $stmt->execute([$id]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$user) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'User tidak ditemukan']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $response->getBody()->write(json_encode(['success' => true, 'data' => $user]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal memuat detail user: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Tambah User baru
    $app->post('/api/users', function (Request $request, Response $response, array $args) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true);
        $nik = isset($data['nik']) && trim($data['nik']) !== '' ? trim($data['nik']) : null;
        $name = trim($data['name'] ?? '');
        $username = trim($data['username'] ?? '');
        $password = $data['password'] ?? '';
        $role = in_array($data['role'] ?? '', ['admin', 'casecounter'], true) ? $data['role'] : 'casecounter';
        $isActive = isset($data['is_active']) ? (int)$data['is_active'] : 1;

        if ($name === '' || $username === '' || $password === '') {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Nama, username, dan password wajib diisi']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            $pdo = $container->get(PDO::class);

            // Cek duplikat username / nik
            $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE username = ? OR (nik IS NOT NULL AND nik = ?)");
            $stmtCheck->execute([$username, $nik]);
            if ($stmtCheck->fetch()) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'Username atau NIK sudah terdaftar']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(409);
            }

            $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
            $stmtInsert = $pdo->prepare("
                INSERT INTO users (nik, name, username, password, role, is_active)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmtInsert->execute([$nik, $name, $username, $hashedPassword, $role, $isActive]);
            $newId = $pdo->lastInsertId();

            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'User berhasil ditambahkan',
                'data' => [
                    'id' => (int)$newId,
                    'nik' => $nik,
                    'name' => $name,
                    'username' => $username,
                    'role' => $role,
                    'is_active' => $isActive
                ]
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(201);

        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal menambah user: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Update User
    $app->put('/api/users/{id}', function (Request $request, Response $response, array $args) use ($container) {
        $id = (int)$args['id'];
        $data = json_decode($request->getBody()->getContents(), true);

        try {
            $pdo = $container->get(PDO::class);
            $stmtExist = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmtExist->execute([$id]);
            $existing = $stmtExist->fetch(\PDO::FETCH_ASSOC);

            if (!$existing) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'User tidak ditemukan']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $nik = array_key_exists('nik', $data) ? (trim((string)$data['nik']) !== '' ? trim((string)$data['nik']) : null) : $existing['nik'];
            $name = isset($data['name']) && trim($data['name']) !== '' ? trim($data['name']) : $existing['name'];
            $username = isset($data['username']) && trim($data['username']) !== '' ? trim($data['username']) : $existing['username'];
            $role = isset($data['role']) && in_array($data['role'], ['admin', 'casecounter'], true) ? $data['role'] : $existing['role'];
            $isActive = isset($data['is_active']) ? (int)$data['is_active'] : (int)$existing['is_active'];

            // Cek duplikat username / nik selain user ini
            $stmtDup = $pdo->prepare("SELECT id FROM users WHERE id != ? AND (username = ? OR (nik IS NOT NULL AND nik = ?))");
            $stmtDup->execute([$id, $username, $nik]);
            if ($stmtDup->fetch()) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'Username atau NIK sudah digunakan user lain']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(409);
            }

            if (!empty($data['password'])) {
                $hashedPassword = password_hash($data['password'], PASSWORD_BCRYPT);
                $stmtUpd = $pdo->prepare("
                    UPDATE users SET nik = ?, name = ?, username = ?, password = ?, role = ?, is_active = ? WHERE id = ?
                ");
                $stmtUpd->execute([$nik, $name, $username, $hashedPassword, $role, $isActive, $id]);
            } else {
                $stmtUpd = $pdo->prepare("
                    UPDATE users SET nik = ?, name = ?, username = ?, role = ?, is_active = ? WHERE id = ?
                ");
                $stmtUpd->execute([$nik, $name, $username, $role, $isActive, $id]);
            }

            // Jika user dinonaktifkan, otomatis lepaskan dari loket
            if ($isActive === 0) {
                $pdo->prepare("UPDATE counters SET user_id = NULL WHERE user_id = ?")->execute([$id]);
            }

            $response->getBody()->write(json_encode(['success' => true, 'message' => 'Data user berhasil diperbarui']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal memperbarui user: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Hapus User
    $app->delete('/api/users/{id}', function (Request $request, Response $response, array $args) use ($container) {
        $id = (int)$args['id'];
        try {
            $pdo = $container->get(PDO::class);
            $stmtDel = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmtDel->execute([$id]);

            if ($stmtDel->rowCount() === 0) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'User tidak ditemukan']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $response->getBody()->write(json_encode(['success' => true, 'message' => 'User berhasil dihapus']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal menghapus user: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // =========================================================================
    // LAPORAN ANTRIAN, LOGS & PERFORMA CASECOUNTER
    // =========================================================================

    // 1. Laporan Detail Antrian & Durasi Pelayanan (Start s/d End dari queue_logs)
    // Query params: start_date (YYYY-MM-DD), end_date (YYYY-MM-DD), counter_id, user_id, status
    $app->get('/api/reports/queues', function (Request $request, Response $response, array $args) use ($container) {
        $params = $request->getQueryParams();
        $startDate = $params['start_date'] ?? date('Y-m-d');
        $endDate   = $params['end_date'] ?? date('Y-m-d');
        $counterId = $params['counter_id'] ?? null;
        $userId    = $params['user_id'] ?? null;
        $status    = $params['status'] ?? null;

        try {
            $pdo = $container->get(PDO::class);

            $sql = "
                SELECT 
                    q.id as queue_id,
                    q.full_code,
                    cat.code as category_code,
                    cat.name as category_name,
                    q.status as final_status,
                    q.created_at as ticket_created_at,
                    q.called_at,
                    q.completed_at,
                    cnt.id as counter_id,
                    cnt.name as counter_name,
                    u.id as user_id,
                    u.nik as user_nik,
                    u.name as user_name,
                    MIN(ql.started_at) as first_call_at,
                    MAX(COALESCE(ql.ended_at, ql.started_at)) as last_status_at,
                    TIMESTAMPDIFF(SECOND, q.created_at, MIN(ql.started_at)) as wait_duration_sec,
                    TIMESTAMPDIFF(SECOND, MIN(ql.started_at), MAX(COALESCE(ql.ended_at, ql.started_at))) as service_duration_sec,
                    COUNT(ql.id) as total_log_steps
                FROM queues q
                JOIN categories cat ON q.category_id = cat.id
                LEFT JOIN queue_logs ql ON ql.queue_id = q.id
                LEFT JOIN counters cnt ON COALESCE(q.counter_id, ql.counter_id) = cnt.id
                LEFT JOIN users u ON ql.user_id = u.id
                WHERE DATE(q.created_at) BETWEEN ? AND ?
            ";
            $bindings = [$startDate, $endDate];

            if (!empty($counterId)) {
                $sql .= " AND q.counter_id = ?";
                $bindings[] = (int)$counterId;
            }
            if (!empty($userId)) {
                $sql .= " AND ql.user_id = ?";
                $bindings[] = (int)$userId;
            }
            if (!empty($status)) {
                $sql .= " AND q.status = ?";
                $bindings[] = $status;
            }

            $sql .= " GROUP BY q.id, q.full_code, cat.code, cat.name, q.status, q.created_at, q.called_at, q.completed_at, cnt.id, cnt.name, u.id, u.nik, u.name
                      ORDER BY q.created_at DESC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($bindings);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $response->getBody()->write(json_encode([
                'success' => true,
                'filters' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'counter_id' => $counterId,
                    'user_id' => $userId,
                    'status' => $status
                ],
                'total' => count($rows),
                'data' => $rows
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal memuat laporan antrian: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // 2. Detail Timeline Log per 1 Antrian (dari calling sampai status terakhir)
    $app->get('/api/reports/queues/{id}/logs', function (Request $request, Response $response, array $args) use ($container) {
        $queueId = (int)$args['id'];
        try {
            $pdo = $container->get(PDO::class);

            $stmtQueue = $pdo->prepare("
                SELECT q.*, cat.name as category_name
                FROM queues q
                JOIN categories cat ON q.category_id = cat.id
                WHERE q.id = ?
            ");
            $stmtQueue->execute([$queueId]);
            $queue = $stmtQueue->fetch(\PDO::FETCH_ASSOC);

            if (!$queue) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'Antrian tidak ditemukan']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $stmtLogs = $pdo->prepare("
                SELECT 
                    ql.id,
                    ql.status,
                    ql.started_at,
                    ql.ended_at,
                    TIMESTAMPDIFF(SECOND, ql.started_at, COALESCE(ql.ended_at, NOW())) as duration_sec,
                    ql.notes,
                    cnt.id as counter_id,
                    cnt.name as counter_name,
                    u.id as user_id,
                    u.nik as user_nik,
                    u.name as user_name
                FROM queue_logs ql
                LEFT JOIN counters cnt ON ql.counter_id = cnt.id
                LEFT JOIN users u ON ql.user_id = u.id
                WHERE ql.queue_id = ?
                ORDER BY ql.started_at ASC, ql.id ASC
            ");
            $stmtLogs->execute([$queueId]);
            $logs = $stmtLogs->fetchAll(\PDO::FETCH_ASSOC);

            $response->getBody()->write(json_encode([
                'success' => true,
                'queue' => $queue,
                'logs' => $logs
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal memuat log antrian: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // 3. Rekap Performa Petugas CaseCounter (Jumlah dilayani, dilewati, rata-rata durasi pelayanan)
    $app->get('/api/reports/summary-users', function (Request $request, Response $response, array $args) use ($container) {
        $params = $request->getQueryParams();
        $startDate = $params['start_date'] ?? date('Y-m-d');
        $endDate   = $params['end_date'] ?? date('Y-m-d');

        try {
            $pdo = $container->get(PDO::class);

            $stmt = $pdo->prepare("
                SELECT 
                    u.id as user_id,
                    u.nik,
                    u.name as user_name,
                    u.username,
                    COUNT(DISTINCT sub.queue_id) as total_handled,
                    SUM(CASE WHEN sub.final_status = 'completed' THEN 1 ELSE 0 END) as total_completed,
                    SUM(CASE WHEN sub.final_status = 'skipped' THEN 1 ELSE 0 END) as total_skipped,
                    ROUND(AVG(sub.service_duration_sec), 1) as avg_service_sec,
                    MIN(sub.service_duration_sec) as min_service_sec,
                    MAX(sub.service_duration_sec) as max_service_sec
                FROM users u
                LEFT JOIN (
                    SELECT 
                        ql.user_id,
                        ql.queue_id,
                        q.status as final_status,
                        TIMESTAMPDIFF(SECOND, MIN(ql.started_at), MAX(COALESCE(ql.ended_at, ql.started_at))) as service_duration_sec
                    FROM queue_logs ql
                    JOIN queues q ON q.id = ql.queue_id
                    WHERE ql.user_id IS NOT NULL
                      AND DATE(ql.started_at) BETWEEN ? AND ?
                    GROUP BY ql.user_id, ql.queue_id, q.status
                ) sub ON sub.user_id = u.id
                WHERE u.role = 'casecounter'
                GROUP BY u.id, u.nik, u.name, u.username
                ORDER BY total_completed DESC, u.name ASC
            ");
            $stmt->execute([$startDate, $endDate]);
            $summary = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $response->getBody()->write(json_encode([
                'success' => true,
                'filters' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate
                ],
                'data' => $summary
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal memuat rekap petugas: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });


    // Manajemen Promo Videos (Admin)
    $app->get('/api/promo-videos/all', function (Request $request, Response $response, array $args) use ($container) {
        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->query("SELECT id, title, video_url, is_active, created_at, updated_at FROM promo_videos ORDER BY id ASC");
            $videos = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $response->getBody()->write(json_encode(['success' => true, 'data' => $videos]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal memuat semua video promo: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    $app->post('/api/promo-videos', function (Request $request, Response $response, array $args) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true);
        $title = trim($data['title'] ?? '');
        $videoUrl = trim($data['video_url'] ?? '');
        $isActive = isset($data['is_active']) ? (int)$data['is_active'] : 1;

        if ($title === '' || $videoUrl === '') {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Judul dan URL/path video promo wajib diisi']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->prepare("INSERT INTO promo_videos (title, video_url, is_active) VALUES (?, ?, ?)");
            $stmt->execute([$title, $videoUrl, $isActive]);

            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Video promo berhasil ditambahkan',
                'id' => (int)$pdo->lastInsertId()
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(201);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal menambah video promo: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    $app->put('/api/promo-videos/{id}', function (Request $request, Response $response, array $args) use ($container) {
        $id = (int)$args['id'];
        $data = json_decode($request->getBody()->getContents(), true);

        try {
            $pdo = $container->get(PDO::class);
            $stmtExist = $pdo->prepare("SELECT * FROM promo_videos WHERE id = ?");
            $stmtExist->execute([$id]);
            $existing = $stmtExist->fetch(\PDO::FETCH_ASSOC);

            if (!$existing) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'Video promo tidak ditemukan']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $title = isset($data['title']) && trim($data['title']) !== '' ? trim($data['title']) : $existing['title'];
            $videoUrl = isset($data['video_url']) && trim($data['video_url']) !== '' ? trim($data['video_url']) : $existing['video_url'];
            $isActive = isset($data['is_active']) ? (int)$data['is_active'] : (int)$existing['is_active'];

            $stmt = $pdo->prepare("UPDATE promo_videos SET title = ?, video_url = ?, is_active = ? WHERE id = ?");
            $stmt->execute([$title, $videoUrl, $isActive, $id]);

            $response->getBody()->write(json_encode(['success' => true, 'message' => 'Video promo berhasil diperbarui']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal memperbarui video promo: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    $app->delete('/api/promo-videos/{id}', function (Request $request, Response $response, array $args) use ($container) {
        $id = (int)$args['id'];
        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->prepare("DELETE FROM promo_videos WHERE id = ?");
            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'Video promo tidak ditemukan']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $response->getBody()->write(json_encode(['success' => true, 'message' => 'Video promo berhasil dihapus']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal menghapus video promo: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });


    // Manajemen Informasi Promosi (Admin)
    $app->get('/api/promotions/all', function (Request $request, Response $response, array $args) use ($container) {
        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->query("SELECT * FROM promotions ORDER BY display_order ASC, id DESC");
            $data = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $response->getBody()->write(json_encode(['success' => true, 'data' => $data]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal memuat semua promosi: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    $app->post('/api/promotions', function (Request $request, Response $response, array $args) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true);
        $title = trim($data['title'] ?? '');
        if ($title === '') {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Judul promosi wajib diisi']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->prepare("
                INSERT INTO promotions (title, subtitle, description, image_url, badge_text, display_order, start_date, end_date, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $title,
                $data['subtitle'] ?? null,
                $data['description'] ?? null,
                $data['image_url'] ?? null,
                $data['badge_text'] ?? null,
                (int)($data['display_order'] ?? 0),
                !empty($data['start_date']) ? $data['start_date'] : null,
                !empty($data['end_date']) ? $data['end_date'] : null,
                isset($data['is_active']) ? (int)$data['is_active'] : 1
            ]);

            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Promosi berhasil ditambahkan',
                'id' => (int)$pdo->lastInsertId()
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(201);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal menambah promosi: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    $app->put('/api/promotions/{id}', function (Request $request, Response $response, array $args) use ($container) {
        $id = (int)$args['id'];
        $data = json_decode($request->getBody()->getContents(), true);

        try {
            $pdo = $container->get(PDO::class);
            $stmtExist = $pdo->prepare("SELECT * FROM promotions WHERE id = ?");
            $stmtExist->execute([$id]);
            $existing = $stmtExist->fetch(\PDO::FETCH_ASSOC);

            if (!$existing) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'Promosi tidak ditemukan']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $stmt = $pdo->prepare("
                UPDATE promotions
                SET title = ?, subtitle = ?, description = ?, image_url = ?, badge_text = ?,
                    display_order = ?, start_date = ?, end_date = ?, is_active = ?
                WHERE id = ?
            ");
            $stmt->execute([
                isset($data['title']) && trim($data['title']) !== '' ? trim($data['title']) : $existing['title'],
                array_key_exists('subtitle', $data) ? $data['subtitle'] : $existing['subtitle'],
                array_key_exists('description', $data) ? $data['description'] : $existing['description'],
                array_key_exists('image_url', $data) ? $data['image_url'] : $existing['image_url'],
                array_key_exists('badge_text', $data) ? $data['badge_text'] : $existing['badge_text'],
                isset($data['display_order']) ? (int)$data['display_order'] : (int)$existing['display_order'],
                array_key_exists('start_date', $data) ? (!empty($data['start_date']) ? $data['start_date'] : null) : $existing['start_date'],
                array_key_exists('end_date', $data) ? (!empty($data['end_date']) ? $data['end_date'] : null) : $existing['end_date'],
                isset($data['is_active']) ? (int)$data['is_active'] : (int)$existing['is_active'],
                $id
            ]);

            $response->getBody()->write(json_encode(['success' => true, 'message' => 'Promosi berhasil diperbarui']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal memperbarui promosi: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    $app->delete('/api/promotions/{id}', function (Request $request, Response $response, array $args) use ($container) {
        $id = (int)$args['id'];
        try {
            $pdo = $container->get(PDO::class);
            $stmt = $pdo->prepare("DELETE FROM promotions WHERE id = ?");
            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                $response->getBody()->write(json_encode(['success' => false, 'message' => 'Promosi tidak ditemukan']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $response->getBody()->write(json_encode(['success' => true, 'message' => 'Promosi berhasil dihapus']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['success' => false, 'message' => 'Gagal menghapus promosi: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Backend PHP Mencetak Langsung ke Printer Lokal Server (Direct ESC/POS) 
    $app->post('/api/queue/print-thermal', function (Request $request, Response $response) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true);

        $ticketId = $data['ticket_id'] ?? null;
        $fullCode = $data['full_code'] ?? 'A-001';
        $categoryName = $data['category_name'] ?? 'CASH COUNTER';
        $categoryId = $data['category_id'] ?? 1;

        $tanggalIndo = formatTanggalIndonesian('now');

        $time = date('H:i');
        $dateTime = "$tanggalIndo - $time";

        // --- HITUNG ULANG TAHUN JNE SECARA DINAMIS (Berdiri Tahun 1990, Bertambah Setiap November) ---
        $currentYear = (int)date('Y');
        $currentMonth = (int)date('n');
        $jneAge = $currentYear - 1990;
        if ($currentMonth < 11) {
            $jneAge -= 1;
        }

        // Ambil koneksi database PDO
        $db = $container->get(PDO::class);

        // Hitung jumlah antrian yang sedang menunggu
        $stmtWait = $db->prepare("
            SELECT COUNT(*) as waiting_count 
            FROM queues 
            WHERE category_id = :cat_id 
            AND status = 'waiting' 
            AND DATE(created_at) = CURDATE()
            AND id < :ticket_id
        ");
        $stmtWait->execute([
            'cat_id' => $categoryId,
            'ticket_id' => $ticketId ?? 0
        ]);
        $waitResult = $stmtWait->fetch(PDO::FETCH_ASSOC);
        $waitingPeople = $waitResult['waiting_count'] ?? 0;

        // Ambil SEMUA promosi aktif saat ini dari tabel promotions
        $stmtPromo = $db->prepare("
            SELECT id, title, subtitle, badge_text
            FROM promotions
            WHERE is_active = 1
            AND (start_date IS NULL OR start_date <= NOW())
            AND (end_date IS NULL OR end_date >= NOW())
            ORDER BY display_order ASC, id DESC
        ");
        $stmtPromo->execute();
        $promotions = $stmtPromo->fetchAll(PDO::FETCH_ASSOC);

        try {
            // --- 1. KONEKSI PRINTER ESC/POS ---
            $connectorType = getenv('PRINTER_CONNECTOR_TYPE') ?: 'windows';
            if ($connectorType === 'linux') {
                $connector = new FilePrintConnector(getenv('PRINTER_LINUX_PORT') ?: '/dev/usb/lp0');
            } else {
                $connector = new WindowsPrintConnector(getenv('PRINTER_WINDOWS_NAME') ?: 'EpsonT82');
            }

            $printer = new Printer($connector);
            $printer->initialize();

            // Seluruh struk diatur rata tengah (CENTER)
            $printer->setJustification(Printer::JUSTIFY_CENTER);

            // --- 2. HEADER: LOGO & NAMA KANTOR ---
            try {
                $logoPath = __DIR__ . '/../public/assets/JNE Logo - Black.png';
                if (file_exists($logoPath)) {
                    $logo = EscposImage::load($logoPath, false);
                    $printer->bitImage($logo);
                }
            } catch (\Exception $imgEx) {
                // Abaikan jika logo gagal dimuat
            }

            $printer->feed(1);
            $printer->setEmphasis(true);
            $printer->text("KANTOR PERWAKILAN JNE CILIWUNG\n"); //JNE CABANG UTAMA SURABAYA 
            $printer->setEmphasis(false);

            // Tanggal & Waktu (Ukuran kecil)
            $printer->text($dateTime . "\n");
            $printer->text("------------------------------------------------\n");

            // --- 3. NOMOR ANTRIAN BESAR ---
            $printer->setEmphasis(true);
            $printer->setTextSize(3, 3); // Ukuran besar
            $printer->text($fullCode . "\n");
            $printer->setTextSize(1, 1); // Kembalikan normal
            $printer->setEmphasis(false);

            // --- 4. TEKS BIASA (Ganti GD Library) ---
            $printer->setEmphasis(true);
            $printer->text(strtoupper($categoryName) . "\n");
            $printer->setEmphasis(false);

            $printer->text("Sisa antrian: " . $waitingPeople . " orang\n");

            // --- 5. FOOTER (Dengan Usia Dinamis) ---
            $printer->text("------------------------------------------------\n");
            $printer->text("Mohon tunggu panggilan - JNE " . $jneAge . "th\n");

            // --- 6. SEMUA PROMOTION TITLE DI PALING BAWAH STRUK ---
            if (!empty($promotions)) {
                $printer->feed(1);
                foreach ($promotions as $promo) {
                    $promoTitle = trim((string)($promo['title'] ?? ''));
                    if ($promoTitle !== '') {
                        $printer->setEmphasis(true);
                        $printer->text($promoTitle . "\n");
                        $printer->setEmphasis(false);
                    }
                }
            }

            $printer->feed(1);
            $printer->cut();
            $printer->close();

            $promoTitles = array_values(array_filter(array_map(
                fn($p) => trim((string)($p['title'] ?? '')),
                $promotions
            )));

            $payload = json_encode([
                'success' => true,
                'message' => 'Struk berhasil dicetak (rata tengah & usia JNE dinamis)',
                'waiting_people' => $waitingPeople,
                'promotion_titles' => $promoTitles
            ]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            if (isset($tempImagePath) && file_exists($tempImagePath)) {
                unlink($tempImagePath);
            }

            $payload = json_encode(['success' => false, 'message' => 'Gagal cetak: ' . $e->getMessage()]);
            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    $app->post('/api/system/restart-antrian', function (Request $request, Response $response, array $args) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true) ?? [];
        $taskName = trim((string)($data['task_name'] ?? 'AntrianRestartBrowser'));

        if (!preg_match('/^[a-zA-Z0-9 _-]+$/', $taskName)) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Nama task tidak valid'
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        // Gunakan Sysnative jika PHP berjalan sebagai proses 32-bit di Windows 64-bit
        $system32Schtasks = 'C:\\Windows\\System32\\schtasks.exe';
        $sysnativeSchtasks = 'C:\\Windows\\Sysnative\\schtasks.exe';

        $schtasksPath = is_file($system32Schtasks)
            ? $system32Schtasks
            : (is_file($sysnativeSchtasks) ? $sysnativeSchtasks : 'schtasks.exe');

        try {
            $cmd = sprintf('"%s" /Run /TN %s 2>&1', $schtasksPath, escapeshellarg($taskName));
            $output = [];
            $exitCode = 0;
            exec($cmd, $output, $exitCode);

            if ($exitCode !== 0) {
                throw new \RuntimeException(implode(' | ', $output) ?: "schtasks keluar dengan kode {$exitCode}");
            }

            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => "Task {$taskName} berhasil dipicu",
                'task_name' => $taskName,
                'output' => $output
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Throwable $e) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Gagal memicu task restart antrian: ' . $e->getMessage()
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    $app->post('/api/system/close-antrian', function (Request $request, Response $response, array $args) use ($container) {
        $data = json_decode($request->getBody()->getContents(), true) ?? [];
        $taskName = trim((string)($data['task_name'] ?? 'AntrianCloseBrowser'));

        if (!preg_match('/^[a-zA-Z0-9 _-]+$/', $taskName)) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Nama task tidak valid'
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        $system32Schtasks = 'C:\\Windows\\System32\\schtasks.exe';
        $sysnativeSchtasks = 'C:\\Windows\\Sysnative\\schtasks.exe';

        $schtasksPath = is_file($system32Schtasks)
            ? $system32Schtasks
            : (is_file($sysnativeSchtasks) ? $sysnativeSchtasks : 'schtasks.exe');

        try {
            $cmd = sprintf('"%s" /Run /TN %s 2>&1', $schtasksPath, escapeshellarg($taskName));
            $output = [];
            $exitCode = 0;
            exec($cmd, $output, $exitCode);

            if ($exitCode !== 0) {
                throw new \RuntimeException(implode(' | ', $output) ?: "schtasks keluar dengan kode {$exitCode}");
            }

            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => "Task {$taskName} berhasil dipicu untuk menutup aplikasi",
                'task_name' => $taskName,
                'output' => $output
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Throwable $e) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Gagal memicu task tutup antrian: ' . $e->getMessage()
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });

    // Catch-all route SPA Vue
    $app->get('/{route:.+}', function (Request $request, Response $response, array $args) {
        $indexPath = __DIR__ . '/../public/frontend/index.html';

        if (file_exists($indexPath)) {
            $html = file_get_contents($indexPath);
            $response->getBody()->write($html);
            return $response->withHeader('Content-Type', 'text/html')->withStatus(200);
        }

        $response->getBody()->write("Frontend build not found.");
        return $response->withStatus(404);
    });

};
