<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'erro'=>'Método não permitido.']);exit;}
$codigoReserva=trim((string)($_POST['codigo_reserva']??'')); $codigoPagamento=strtoupper(trim((string)($_POST['codigo_pagamento']??'')));
if(!$codigoReserva||!preg_match('/^[A-F0-9]{6}$/',$codigoPagamento)){http_response_code(422);echo json_encode(['ok'=>false,'erro'=>'Introduza o código de pagamento recebido.']);exit;}
$s=$pdo->prepare("SELECT id,estado_pagamento,estado_reserva FROM reservas WHERE codigo_reserva=? AND metodo_pagamento='codigo' AND codigo_pagamento=?");
$s->execute([$codigoReserva,$codigoPagamento]);$r=$s->fetch();
if(!$r){http_response_code(422);echo json_encode(['ok'=>false,'erro'=>'Código de pagamento incorreto.']);exit;}
if($r['estado_pagamento']==='pago'){echo json_encode(['ok'=>true,'mensagem'=>'Este pagamento já se encontra confirmado.']);exit;}
$u=$pdo->prepare("UPDATE reservas SET estado_pagamento='pago',estado_reserva='confirmada',referencia_pagamento='Código validado' WHERE id=?");$u->execute([$r['id']]);
echo json_encode(['ok'=>true,'mensagem'=>'Pagamento validado. A sua reserva está confirmada.']);
