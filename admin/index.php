<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
exigirAdmin();

$quartos = $pdo->query('SELECT slug, nome, preco_noite, preco_alta, preco_baixa, capacidade, ativo FROM quartos ORDER BY preco_noite')->fetchAll();
$epocaAtual = epocaAtiva($pdo);
$epocaAtualizada = in_array($_GET['epoca_atualizada'] ?? '', ['alta', 'baixa'], true) ? (string)$_GET['epoca_atualizada'] : '';
$mapaQuartos = [];
foreach ($quartos as $q) {
    $mapaQuartos[$q['slug']] = $q;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['acao'] ?? ''), ['precos','epoca'], true)) {
    validarCsrf((string)($_POST['csrf_token'] ?? ''));
    if ($_POST['acao'] === 'epoca' && in_array($_POST['epoca_ativa'] ?? '', ['alta','baixa'], true)) {
        $novaEpoca = (string)$_POST['epoca_ativa'];
        $st=$pdo->prepare('UPDATE quartos SET epoca_ativa=?');
        $st->execute([$novaEpoca]);
        $precosStmt = $pdo->prepare("UPDATE quartos SET preco_noite = CASE WHEN ? = 'alta' THEN preco_alta ELSE preco_baixa END");
        $precosStmt->execute([$novaEpoca]);
        header('Location: index.php?epoca_atualizada=' . rawurlencode($novaEpoca));
        exit;
    }
    if ($_POST['acao'] === 'precos') {
        $slug=(string)($_POST['quarto_slug']??''); $alta=(float)($_POST['preco_alta']??0); $baixa=(float)($_POST['preco_baixa']??0);
        if ($alta>0 && $baixa>0) { $st=$pdo->prepare('UPDATE quartos SET preco_alta=?,preco_baixa=?,preco_noite=? WHERE slug=?'); $st->execute([$alta,$baixa,$epocaAtual==='alta'?$alta:$baixa,$slug]); }
    }
    header('Location: index.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'criar') {
    validarCsrf((string)($_POST['csrf_token'] ?? ''));

    $slug = (string)($_POST['quarto_slug'] ?? '');
    $in   = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($_POST['checkin'] ?? ''));
    $out  = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($_POST['checkout'] ?? ''));

    if (isset($mapaQuartos[$slug]) && $in && $out && $out > $in) {
        $noites = (int)$in->diff($out)->days;
        $epoca=epocaAtiva($pdo);
        $total  = round($noites * precoQuarto($mapaQuartos[$slug], $epoca), 2);
        $conf=$pdo->prepare("SELECT COUNT(*) FROM reservas WHERE quarto_slug=? AND estado_reserva <> 'cancelada' AND checkin < ? AND checkout > ?");
        $conf->execute([$slug,$out->format('Y-m-d'),$in->format('Y-m-d')]);
        if ((int)$conf->fetchColumn()>0) { header('Location: index.php?erro=indisponivel'); exit; }
        $codigo = 'NA-' . strtoupper(bin2hex(random_bytes(3)));

        $ins = $pdo->prepare(
            'INSERT INTO reservas (
                codigo_reserva, nome, email, telefone, quarto_slug,
                checkin, checkout, noites, adultos, criancas,
                total_eur, metodo_pagamento, estado_pagamento, codigo_pagamento, referencia_pagamento, estado_reserva
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $codigo,
            trim((string)$_POST['nome']),
            trim((string)$_POST['email']),
            trim((string)$_POST['telefone']),
            $slug,
            $in->format('Y-m-d'),
            $out->format('Y-m-d'),
            $noites,
            max(1, (int)($_POST['adultos'] ?? 2)),
            max(0, (int)($_POST['criancas'] ?? 0)),
            $total,
            (string)($_POST['metodo_pagamento'] ?? 'presencial'),
            'pendente',
            null,
            'Registo criado pelo administrador',
            'pendente',
        ]);
    }
    header('Location: index.php');
    exit;
}

$estadoFiltro = trim((string)($_GET['estado'] ?? ''));
$sql = 'SELECT r.*, q.nome AS quarto_nome
        FROM reservas r
        JOIN quartos q ON q.slug = r.quarto_slug';
$params = [];
if (in_array($estadoFiltro, ['pendente', 'confirmada', 'cancelada'], true)) {
    $sql .= ' WHERE r.estado_reserva = ?';
    $params[] = $estadoFiltro;
}
$sql .= ' ORDER BY r.criada_em DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reservas = $stmt->fetchAll();
$csrf = csrfToken();
$dispCheckin = trim((string)($_GET['disp_checkin'] ?? date('Y-m-d')));
$dispCheckout = trim((string)($_GET['disp_checkout'] ?? (new DateTimeImmutable('tomorrow'))->format('Y-m-d')));
$dispInicio = DateTimeImmutable::createFromFormat('!Y-m-d', $dispCheckin);
$dispFim = DateTimeImmutable::createFromFormat('!Y-m-d', $dispCheckout);
$dispDatasValidas = $dispInicio && $dispFim && $dispFim > $dispInicio
    && $dispInicio->format('Y-m-d') === $dispCheckin
    && $dispFim->format('Y-m-d') === $dispCheckout;
$disponibilidadePorQuarto = [];
if ($dispDatasValidas) {
    $dispStmt = $pdo->prepare("SELECT codigo_reserva, checkin, checkout, estado_reserva FROM reservas WHERE quarto_slug=? AND estado_reserva <> 'cancelada' AND checkin < ? AND checkout > ? ORDER BY checkin");
    foreach ($quartos as $quarto) {
        $dispStmt->execute([$quarto['slug'], $dispCheckout, $dispCheckin]);
        $disponibilidadePorQuarto[$quarto['slug']] = $dispStmt->fetchAll();
    }
}
?>
<!DOCTYPE html>
<html lang="pt-PT">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Gestão de Reservas · Ninho D'Arara</title>
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <link rel="stylesheet" href="../css/estilos.css">
</head>
<body class="min-h-screen flex flex-col">
  <header class="cabecalho-ninho text-white px-4 py-3">
    <div class="mx-auto max-w-6xl flex flex-wrap items-center justify-between gap-2">
      <span class="font-extrabold tracking-wide">NINHO D'ARARA · Painel Admin</span>
      <div class="flex items-center gap-4 text-xs">
        <span>Olá, <?= e((string)$_SESSION['admin_user']) ?></span>
        <a href="../index.html" class="underline">Ver site</a>
        <a href="logout.php" class="bg-white/15 px-3 py-1 rounded">Sair</a>
      </div>
    </div>
  </header>

  <main class="mx-auto max-w-6xl w-full px-4 py-8 flex flex-col gap-8">
    <section class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <h2 class="text-lg font-bold text-[#204928] mb-3">Preços e Épocas</h2>
      <?php if (($_GET['erro'] ?? '') === 'indisponivel'): ?><p class="text-sm text-red-600 mb-3">O quarto já está reservado para essas datas.</p><?php endif; ?>
      <form method="post" class="flex flex-wrap items-end gap-3 mb-5">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="acao" value="epoca">
        <div class="campo-grupo !mb-0"><label class="campo-label" for="epoca-ativa">Época apresentada aos clientes</label>
          <select id="epoca-ativa" name="epoca_ativa" class="campo-input"><option value="baixa" <?= $epocaAtual==='baixa'?'selected':'' ?>>Época baixa</option><option value="alta" <?= $epocaAtual==='alta'?'selected':'' ?>>Época alta</option></select></div>
        <button class="btn-vermelho px-4 py-2" type="submit">Ativar época</button>
      </form>
      <?php if ($epocaAtualizada !== ''): ?>
        <script>alert(<?= json_encode('Época ' . $epocaAtualizada . ' ativada com sucesso. Os preços apresentados aos clientes foram atualizados.', JSON_UNESCAPED_UNICODE) ?>);</script>
      <?php endif; ?>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
      <?php foreach ($quartos as $q): ?><form method="post" class="rounded-xl border border-slate-200 p-3 grid grid-cols-2 gap-2 text-sm">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="acao" value="precos"><input type="hidden" name="quarto_slug" value="<?= e($q['slug']) ?>">
        <strong class="col-span-2 text-[#204928]"><?= e($q['nome']) ?></strong>
        <label>Época alta (€)<input type="number" min="0.01" step="0.01" name="preco_alta" value="<?= e((string)$q['preco_alta']) ?>" class="campo-input" required></label>
        <label>Época baixa (€)<input type="number" min="0.01" step="0.01" name="preco_baixa" value="<?= e((string)$q['preco_baixa']) ?>" class="campo-input" required></label>
        <button class="btn-amarelo col-span-2 py-2" type="submit">Guardar preços</button>
      </form><?php endforeach; ?>
      </div>
    </section>

    <section class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <h2 class="text-lg font-bold text-[#204928] mb-3">Disponibilidade dos quartos</h2>
      <form method="get" class="flex flex-wrap items-end gap-3 mb-5">
        <div class="campo-grupo !mb-0"><label class="campo-label" for="disp-checkin">Check-in</label><input id="disp-checkin" type="date" name="disp_checkin" value="<?= e($dispCheckin) ?>" class="campo-input" required></div>
        <div class="campo-grupo !mb-0"><label class="campo-label" for="disp-checkout">Check-out</label><input id="disp-checkout" type="date" name="disp_checkout" value="<?= e($dispCheckout) ?>" class="campo-input" required></div>
        <button type="submit" class="btn-amarelo px-4 py-2">Ver disponibilidade</button>
      </form>
      <?php if (!$dispDatasValidas): ?>
        <p class="text-sm text-red-600">Escolha datas válidas; o check-out tem de ser posterior ao check-in.</p>
      <?php else: ?>
        <p class="text-xs text-slate-600 mb-3">Período: <?= e($dispCheckin) ?> a <?= e($dispCheckout) ?>. Reservas pendentes também bloqueiam a disponibilidade.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <?php foreach ($quartos as $quarto): $conflitos = $disponibilidadePorQuarto[$quarto['slug']] ?? []; ?>
            <article class="rounded-xl border <?= $conflitos ? 'border-red-200 bg-red-50' : 'border-emerald-200 bg-emerald-50' ?> p-4">
              <div class="flex items-center justify-between gap-3">
                <h3 class="font-bold text-[#204928]"><?= e($quarto['nome']) ?></h3>
                <span class="text-sm font-bold <?= $conflitos ? 'text-red-700' : 'text-emerald-700' ?>"><?= $conflitos ? 'Ocupado' : 'Disponível' ?></span>
              </div>
              <?php foreach ($conflitos as $conflito): ?>
                <p class="mt-2 text-xs text-slate-700"><?= e($conflito['codigo_reserva']) ?> · <?= e($conflito['checkin']) ?> a <?= e($conflito['checkout']) ?> · <?= e($conflito['estado_reserva']) ?></p>
              <?php endforeach; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
    <section class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <h2 class="text-lg font-bold text-[#204928] mb-3">Nova Reserva (Admin)</h2>
      <form method="post" class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-sm">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="acao" value="criar">
        <input type="text" name="nome" placeholder="Nome completo" class="campo-input" required>
        <input type="email" name="email" placeholder="Email" class="campo-input" required>
        <input type="tel" name="telefone" placeholder="Telefone (9 dígitos)" class="campo-input" required>
        <select name="quarto_slug" class="campo-input" required>
          <?php foreach ($quartos as $q): ?>
            <option value="<?= e($q['slug']) ?>"><?= e($q['nome']) ?> (<?= number_format(precoQuarto($q, $epocaAtual), 2, ',', ' ') ?>€)</option>
          <?php endforeach; ?>
        </select>
        <input type="date" name="checkin" class="campo-input" required>
        <input type="date" name="checkout" class="campo-input" required>
        <select name="metodo_pagamento" class="campo-input">
          <option value="codigo">Código de pagamento</option>
          <option value="presencial">Pagamento presencial</option>
        </select>
        <button type="submit" class="btn-vermelho py-2 px-4 text-sm">Adicionar Reserva</button>
      </form>
    </section>

    <section class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm overflow-x-auto">
      <div class="flex flex-wrap justify-between items-center gap-3 mb-4">
        <h1 class="text-xl font-bold text-[#204928]">Reservas (<?= count($reservas) ?>)</h1>
        <form method="get" class="flex items-center gap-2 text-xs">
          <select name="estado" class="campo-input !py-1.5">
            <option value="">Todos os estados</option>
            <option value="pendente" <?= $estadoFiltro === 'pendente' ? 'selected' : '' ?>>Pendente</option>
            <option value="confirmada" <?= $estadoFiltro === 'confirmada' ? 'selected' : '' ?>>Confirmada</option>
            <option value="cancelada" <?= $estadoFiltro === 'cancelada' ? 'selected' : '' ?>>Cancelada</option>
          </select>
          <button type="submit" class="btn-amarelo !py-1.5 !px-3 text-xs">Filtrar</button>
        </form>
      </div>

      <table class="w-full text-left border-collapse text-xs">
        <thead>
          <tr class="border-b border-slate-200 text-slate-600 uppercase">
            <th class="py-2 pr-3">Código</th>
            <th class="py-2 pr-3">Cliente</th>
            <th class="py-2 pr-3">Quarto</th>
            <th class="py-2 pr-3">Datas</th>
            <th class="py-2 pr-3">Total / Pagamento</th>
            <th class="py-2 pr-3">Estado</th>
            <th class="py-2">Ações</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($reservas as $r): ?>
            <tr class="border-b border-slate-100">
              <td class="py-2.5 pr-3 font-mono font-semibold"><?= e($r['codigo_reserva']) ?></td>
              <td class="py-2.5 pr-3">
                <div class="font-semibold"><?= e($r['nome']) ?></div>
                <div class="text-slate-500"><?= e($r['email']) ?> · <?= e($r['telefone']) ?></div>
              </td>
              <td class="py-2.5 pr-3"><?= e($r['quarto_nome']) ?></td>
              <td class="py-2.5 pr-3"><?= e($r['checkin']) ?> → <?= e($r['checkout']) ?> (<?= (int)$r['noites'] ?>n)</td>
              <td class="py-2.5 pr-3">
                <div class="font-bold"><?= number_format((float)$r['total_eur'], 2, ',', ' ') ?> €</div>
                <div class="text-slate-500"><?= e(strtoupper($r['metodo_pagamento'])) ?> · <?= e($r['estado_pagamento']) ?></div>
              </td>
              <td class="py-2.5 pr-3 font-semibold"><?= e($r['estado_reserva']) ?></td>
              <td class="py-2.5 flex items-center gap-2">
                <a href="editar.php?id=<?= (int)$r['id'] ?>" class="text-emerald-700 font-semibold hover:underline">Editar</a>
                <form method="post" action="eliminar.php" onsubmit="return confirm('Eliminar esta reserva?');">
                  <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button type="submit" class="text-red-600 font-semibold hover:underline">Eliminar</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </main>
</body>
</html>
