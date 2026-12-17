<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
function resposta(int $status, array $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') resposta(405,['ok'=>false,'erro'=>'Método não permitido.']);
$nome=trim((string)($_POST['nome']??'')); $email=trim((string)($_POST['email']??''));
$telefone=trim((string)($_POST['telefone']??''));
if (preg_match_all('/./us', $nome) < 3)
    resposta(422, ['ok' => false, 'erro' => 'Nome inválido (mínimo 3 caracteres).']);
$slug=trim((string)($_POST['quarto']??'')); $in=trim((string)($_POST['checkin']??'')); $out=trim((string)($_POST['checkout']??''));
$adultos=max(1,min(4,(int)($_POST['adultos']??2))); $criancas=max(0,min(4,(int)($_POST['criancas']??0)));
$obs=trim((string)($_POST['observacoes']??'')); $metodo=(string)($_POST['metodo_pagamento']??'');
if (!filter_var($email,FILTER_VALIDATE_EMAIL)) resposta(422,['ok'=>false,'erro'=>'Email inválido.']);
if (!preg_match('/^(9[1236][0-9]{7}|2[0-9]{8})$/',$telefone)) resposta(422,['ok'=>false,'erro'=>'Telefone inválido (9 dígitos).']);
if (!in_array($metodo,['codigo','presencial'],true)) resposta(422,['ok'=>false,'erro'=>'Escolha pagar por código ou presencialmente.']);
$di=DateTimeImmutable::createFromFormat('!Y-m-d',$in); $do=DateTimeImmutable::createFromFormat('!Y-m-d',$out);
if (!$di||!$do||$do<=$di||$di->format('Y-m-d')!==$in||$do->format('Y-m-d')!==$out) resposta(422,['ok'=>false,'erro'=>'As datas selecionadas não são válidas.']);
try {
 $pdo->beginTransaction();
 $q=$pdo->prepare('SELECT * FROM quartos WHERE slug=? AND ativo=1'); $q->execute([$slug]); $room=$q->fetch();
 if (!$room) { $pdo->rollBack(); resposta(422,['ok'=>false,'erro'=>'Alojamento selecionado inválido.']); }
 $conflict=$pdo->prepare("SELECT COUNT(*) FROM reservas WHERE quarto_slug=? AND estado_reserva <> 'cancelada' AND checkin < ? AND checkout > ?");
 $conflict->execute([$slug,$out,$in]);
 if ((int)$conflict->fetchColumn()>0) { $pdo->rollBack(); resposta(409,['ok'=>false,'erro'=>'Este quarto já não está disponível para as datas escolhidas.']); }
 $epoca=epocaAtiva($pdo); $preco=precoQuarto($room,$epoca); $noites=(int)$di->diff($do)->days; $total=round($noites*$preco,2);
 $codigo='NA-'.strtoupper(bin2hex(random_bytes(3)));
 // O código é um código de confirmação de pagamento simulado, distinto do código de reserva.
 $codigoPagamento=$metodo==='codigo' ? strtoupper(bin2hex(random_bytes(3))) : null;
 $estadoPagamento='pendente'; $estadoReserva='pendente';
 $ref=$metodo==='codigo'?'Código de pagamento gerado':'Pagamento presencial no alojamento';
 $ins=$pdo->prepare('INSERT INTO reservas (codigo_reserva,nome,email,telefone,quarto_slug,checkin,checkout,noites,adultos,criancas,observacoes,total_eur,metodo_pagamento,estado_pagamento,codigo_pagamento,referencia_pagamento,estado_reserva) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
 $ins->execute([$codigo,$nome,$email,$telefone,$slug,$in,$out,$noites,$adultos,$criancas,$obs?:null,$total,$metodo,$estadoPagamento,$codigoPagamento,$ref,$estadoReserva]);
 $pdo->commit();
 resposta(200,['ok'=>true,'reserva'=>['codigo'=>$codigo,'quarto'=>$room['nome'],'noites'=>$noites,'total'=>number_format($total,2,',',' ').' €','metodo'=>$metodo,'codigo_pagamento'=>$codigoPagamento,'estado_pagamento'=>$estadoPagamento,'estado_reserva'=>$estadoReserva,'epoca'=>$epoca]]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Erro ao criar reserva: ' . $e->getMessage());

    resposta(500, [
        'ok' => false,
        'erro' => 'Erro ao criar reserva: ' . $e->getMessage()
    ]);
}
