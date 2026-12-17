<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
$slug=trim((string)($_GET['quarto']??'')); $in=trim((string)($_GET['checkin']??'')); $out=trim((string)($_GET['checkout']??''));
$di=DateTimeImmutable::createFromFormat('!Y-m-d',$in); $do=DateTimeImmutable::createFromFormat('!Y-m-d',$out);
if (!$slug || !$di || !$do || $do <= $di) { http_response_code(422); echo json_encode(['ok'=>false,'erro'=>'Selecione um quarto e datas válidas.']); exit; }
$q=$pdo->prepare('SELECT slug FROM quartos WHERE slug=? AND ativo=1'); $q->execute([$slug]);
if (!$q->fetch()) { http_response_code(404); echo json_encode(['ok'=>false,'erro'=>'Quarto não encontrado.']); exit; }
$s=$pdo->prepare("SELECT COUNT(*) FROM reservas WHERE quarto_slug=? AND estado_reserva <> 'cancelada' AND checkin < ? AND checkout > ?");
$s->execute([$slug,$do->format('Y-m-d'),$di->format('Y-m-d')]);
$available=(int)$s->fetchColumn()===0;
echo json_encode(['ok'=>true,'disponivel'=>$available,'mensagem'=>$available?'Quarto disponível para estas datas.':'Este quarto já está reservado para parte ou todo esse período.']);
