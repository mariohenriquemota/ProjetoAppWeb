<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
exigirAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf((string)($_POST['csrf_token'] ?? ''));
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $del = $pdo->prepare('DELETE FROM reservas WHERE id = ?');
        $del->execute([$id]);
    }
}

header('Location: index.php');
exit;
