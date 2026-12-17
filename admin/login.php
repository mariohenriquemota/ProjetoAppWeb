<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $utilizador = trim((string)($_POST['utilizador'] ?? ''));
    $password   = (string)($_POST['password'] ?? '');

    $stmt = $pdo->prepare('SELECT id, utilizador, password_hash FROM admins WHERE utilizador = ?');
    $stmt->execute([$utilizador]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$admin['id'];
        $_SESSION['admin_user'] = $admin['utilizador'];
        header('Location: index.php');
        exit;
    }
    $erro = 'Credenciais inválidas.';
}
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Login · Ninho D'Arara</title>
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <link rel="stylesheet" href="../css/estilos.css">
</head>
<body class="min-h-screen flex items-center justify-center p-4">
  <form method="post" class="form-reserva w-full max-w-sm flex flex-col gap-4">
    <h1 class="text-xl font-extrabold text-[#204928]">Área Reservada · Admin</h1>
    <?php if ($erro !== ''): ?>
      <p class="text-xs font-semibold text-red-600 bg-red-50 border border-red-200 rounded-lg p-2.5"><?= e($erro) ?></p>
    <?php endif; ?>
    <div class="campo-grupo !mb-0">
      <label for="utilizador" class="campo-label">Utilizador</label>
      <input type="text" id="utilizador" name="utilizador" class="campo-input" required>
    </div>
    <div class="campo-grupo !mb-0">
      <label for="password" class="campo-label">Palavra-passe</label>
      <input type="password" id="password" name="password" class="campo-input" required>
    </div>
    <button type="submit" class="btn-vermelho w-full">Entrar</button>
    <a href="../index.html" class="text-center text-xs text-slate-500 hover:underline">Voltar ao site</a>
  </form>
</body>
</html>
