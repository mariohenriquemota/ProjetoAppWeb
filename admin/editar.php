<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
exigirAdmin();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM reservas WHERE id = ?');
$stmt->execute([$id]);
$reserva = $stmt->fetch();

if (!$reserva) {
    http_response_code(404);
    exit('Reserva não encontrada.');
}

$quartos = $pdo->query('SELECT slug, nome, preco_noite FROM quartos ORDER BY preco_noite')->fetchAll();
$mapaQuartos = [];
foreach ($quartos as $q) {
    $mapaQuartos[$q['slug']] = $q;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf((string)($_POST['csrf_token'] ?? ''));

    $slug = (string)($_POST['quarto_slug'] ?? $reserva['quarto_slug']);
    $in   = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($_POST['checkin'] ?? $reserva['checkin']));
    $out  = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($_POST['checkout'] ?? $reserva['checkout']));

    $erro='';
    if (isset($mapaQuartos[$slug]) && $in && $out && $out > $in) {
        $noites = (int)$in->diff($out)->days;
        $epoca=epocaAtiva($pdo);
        $conflito=$pdo->prepare("SELECT COUNT(*) FROM reservas WHERE quarto_slug=? AND id<>? AND estado_reserva <> 'cancelada' AND checkin < ? AND checkout > ?");
        $conflito->execute([$slug,$id,$out->format('Y-m-d'),$in->format('Y-m-d')]);
        if ((int)$conflito->fetchColumn()>0) { $erro='O quarto não está disponível para essas datas.'; }
        $total  = round($noites * precoQuarto($mapaQuartos[$slug], $epoca), 2);

        $upd = $pdo->prepare(
            'UPDATE reservas
             SET nome = ?, email = ?, telefone = ?, quarto_slug = ?,
                 checkin = ?, checkout = ?, noites = ?, total_eur = ?,
                 estado_pagamento = ?, estado_reserva = ?, observacoes = ?
             WHERE id = ?'
        );
        if ($erro === '') {
        $upd->execute([
            trim((string)$_POST['nome']),
            trim((string)$_POST['email']),
            trim((string)$_POST['telefone']),
            $slug,
            $in->format('Y-m-d'),
            $out->format('Y-m-d'),
            $noites,
            $total,
            in_array((string)$_POST['estado_pagamento'], ['pago','pendente'], true) ? (string)$_POST['estado_pagamento'] : 'pendente',
            ((string)$_POST['estado_pagamento'] === 'pago' && (string)$_POST['estado_reserva'] !== 'cancelada') ? 'confirmada' : (string)$_POST['estado_reserva'],
            trim((string)($_POST['observacoes'] ?? '')) ?: null,
            $id,
        ]);
        header('Location: index.php');
        exit;
        }
    } else { $erro = 'Verifique o quarto e as datas selecionadas.'; }
}
$csrf = csrfToken();
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Editar Reserva <?= e($reserva['codigo_reserva']) ?></title>
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <link rel="stylesheet" href="../css/estilos.css">
</head>
<body class="min-h-screen p-6 flex justify-center">
  <form method="post" class="form-reserva w-full max-w-xl flex flex-col gap-3">
    <?php if (!empty($erro)): ?><p class="text-sm text-red-600"><?= e($erro) ?></p><?php endif; ?>
    <h1 class="text-xl font-bold text-[#204928]">Editar Reserva <?= e($reserva['codigo_reserva']) ?></h1>
    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
    <input type="hidden" name="id" value="<?= (int)$reserva['id'] ?>">

    <input type="text" name="nome" value="<?= e($reserva['nome']) ?>" class="campo-input" required>
    <input type="email" name="email" value="<?= e($reserva['email']) ?>" class="campo-input" required>
    <input type="tel" name="telefone" value="<?= e($reserva['telefone']) ?>" class="campo-input" required>

    <select name="quarto_slug" class="campo-input">
      <?php foreach ($quartos as $q): ?>
        <option value="<?= e($q['slug']) ?>" <?= $reserva['quarto_slug'] === $q['slug'] ? 'selected' : '' ?>>
          <?= e($q['nome']) ?> (<?= number_format(precoQuarto($q, epocaAtiva($pdo)), 2, ',', ' ') ?>€)
        </option>
      <?php endforeach; ?>
    </select>

    <div class="grid grid-cols-2 gap-3">
      <input type="date" name="checkin" value="<?= e($reserva['checkin']) ?>" class="campo-input" required>
      <input type="date" name="checkout" value="<?= e($reserva['checkout']) ?>" class="campo-input" required>
    </div>

    <div class="grid grid-cols-2 gap-3">
      <select name="estado_pagamento" class="campo-input">
        <?php foreach (['pendente', 'pago'] as $ep): ?>
          <option value="<?= $ep ?>" <?= $reserva['estado_pagamento'] === $ep ? 'selected' : '' ?>><?= $ep ?></option>
        <?php endforeach; ?>
      </select>
      <select name="estado_reserva" class="campo-input">
        <?php foreach (['pendente', 'confirmada', 'cancelada'] as $er): ?>
          <option value="<?= $er ?>" <?= $reserva['estado_reserva'] === $er ? 'selected' : '' ?>><?= $er ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <textarea name="observacoes" rows="3" class="campo-input"><?= e((string)($reserva['observacoes'] ?? '')) ?></textarea>

    <div class="flex gap-3 pt-2">
      <button type="submit" class="btn-vermelho flex-1">Guardar Alterações</button>
      <a href="index.php" class="px-4 py-3 rounded-xl border border-slate-300 text-sm font-semibold">Cancelar</a>
    </div>
  </form>
</body>
</html>
