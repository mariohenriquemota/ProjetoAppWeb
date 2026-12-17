<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
$epoca = epocaAtiva($pdo);
$rows = $pdo->query('SELECT slug,nome,descricao,imagem,capacidade,preco_alta,preco_baixa FROM quartos WHERE ativo=1 ORDER BY ordem,nome')->fetchAll();
$imagensStmt = $pdo->prepare('SELECT caminho FROM quarto_imagens WHERE quarto_slug=? ORDER BY ordem,id');
foreach ($rows as &$q) {
    $q['preco'] = precoQuarto($q, $epoca);
    $imagensStmt->execute([$q['slug']]);
    $q['imagens'] = array_column($imagensStmt->fetchAll(), 'caminho');
    if (!$q['imagens'] && $q['imagem'] !== '') $q['imagens'] = [$q['imagem']];
}
unset($q);
echo json_encode(['ok'=>true,'epoca'=>$epoca,'quartos'=>$rows], JSON_UNESCAPED_UNICODE);
