<?php
/**
 * Suite 10 :: acerto de bloqueio. Datas fixas: hoje = 30/12/2026. Os dois primeiros clientes sao os
 * exemplos do mockup aprovado, com os mesmos valores.
 */
T::suite('Acerto :: a conta');

Calendario::fixarHoje('2026-12-30');
Db::exec("REPLACE INTO sis_plano (nome, valor) VALUES ('ace89', '89.90'), ('ace99', '99.90')");
$cli = function (string $l, string $plano, string $dia, ?string $bloq = null, array $x = []) {
    $x += ['ativo' => 's', 'desat' => null, 'cpf' => null];
    Db::exec('INSERT INTO sis_cliente (login, nome, uuid_cliente, plano, venc, cli_ativado, data_desativacao, bloqueado, data_bloq, cpf_cnpj) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$l, 'Acerto ' . $l, "uuid-$l", $plano, $dia, $x['ativo'], $x['desat'], $bloq ? 'sim' : 'nao', $bloq, $x['cpf']]);
};
$tit = function (string $l, string $venc, string $valor, string $obs = '', string $tipo = 'mensalidade', ?string $pago = null) {
    Db::exec("INSERT INTO sis_lanc (login, datavenc, datapag, status, tipo, valor, valorpag, obs, percmulta, percmora) VALUES (?,?,?,?,?,?,?,?,1,0.5)",
        [$l, $venc, $pago ? $venc : null, $pago ? 'pago' : 'aberto', $tipo, $valor, $pago, $obs]);
    return (int) Db::ultimoId();
};
$n = 0;
$ev = function (string $l, string $acao, string $quando) use (&$n) {
    Db::exec("INSERT INTO tab_pfin_aud_evento (ativ_id, data, acao, cliente, usuario) VALUES (?,?,?,?, 'mk-bot')", ['ace-' . (++$n), $quando, $acao, $l]);
};
$certos = fn(array $c) => array_column($c['linhas'], 'certo');

// b01: 85 dias bloqueado, vencimentos empurrados pelo fim de semana
$cli('b01', 'ace89', '20', '2026-10-06 08:00:00', ['cpf' => '000.111.222-33']); $ev('b01', 'bloqueio', '2026-10-06 08:00:00');
$t1 = array_map(fn($v) => $tit('b01', $v, '89.90'), ['2026-09-21', '2026-10-20', '2026-11-20', '2026-12-21', '2027-01-20', '2027-02-22']);
$a = Acerto::calcular('b01', null, false);
T::igual('valor de cada titulo', [89.90, 47.95, 0.0, 0.0, 62.93], $certos($a));
T::igual('dias de uso', [31, 16, 0, 0, 21], array_column($a['linhas'], 'uso'));
T::igual('cobrar agora, proxima e desconto', [137.85, 62.93, 248.72], [$a['agora'], $a['proxima']['certo'], $a['desconto']]);
T::igual('o que fazer', ['receber', 'mudar', 'excluir', 'excluir', 'mudar'], array_column($a['linhas'], 'acao'));
T::igual('situacao', ['bloqueado', '2026-10-06', 85], array_values($a['situacao']));

// b02: dois bloqueios no meio, com multa e juros
$cli('b02', 'ace99', '10', '2026-12-07 08:00:00');
$ev('b02', 'bloqueio', '2026-10-27 08:00:00'); $ev('b02', 'desbloq', '2026-11-20 15:00:00'); $ev('b02', 'bloqueio', '2026-12-07 08:00:00');
foreach (['2026-10-12', '2026-11-10', '2026-12-10', '2027-01-11'] as $v) { $tit('b02', $v, '99.90'); }
$a = Acerto::calcular('b02', null, false);
T::igual('dois bloqueios', [[99.90, 56.61, 56.61, 36.63], 213.12], [$certos($a), $a['agora']]);
$a = Acerto::calcular('b02', null, true);
T::igual('multa e juros a parte', [61.41, 274.53], [$a['multa'], $a['agora']]);

// b03: 4 dias nao descontam
$cli('b03', 'ace89', '10', '2026-12-26 08:00:00'); $tit('b03', '2026-12-10', '89.90'); $tit('b03', '2027-01-11', '89.90');
$a = Acerto::calcular('b03', null, false);
T::igual('bloqueio curto: sem desconto', [89.90, 0.0], [$a['agora'], $a['desconto']]);
T::recusa('nada a registrar', fn() => Acerto::registrar('b03', null, false, [], 'ana'), 'PF-ACE-002');

// b04: liberado as 8:42 e bloqueado de novo as 9:00 do mesmo dia
$cli('b04', 'ace89', '20', '2026-12-23 09:00:00');
$ev('b04', 'bloqueio', '2026-11-20 08:00:00'); $ev('b04', 'desbloq', '2026-12-23 08:42:00'); $ev('b04', 'bloqueio', '2026-12-23 09:00:00');
$tit('b04', '2026-12-21', '89.90');
$a = Acerto::calcular('b04', null, false);
T::igual('bloqueios emendados sao um so', [1, '2026-11-20', 0.0], [count($a['blocos']), $a['situacao']['desde'], $a['agora']]);

// b05: titulo que ja nasceu com "15 dias de uso": nunca cobra mais que o titulo
$cli('b05', 'ace99', '10', '2026-12-08 08:00:00'); $tit('b05', '2026-12-10', '49.95', '15 dias de uso'); $tit('b05', '2027-01-11', '49.95', '15 dias de uso');
$a = Acerto::calcular('b05', null, false);
T::igual('proporcional nao aumenta nem desconta duas vezes', [49.95, 36.63], $certos($a));

// b06: dia 31, vencimento empurrado para o outro mes; b07: vencimento remarcado a mao
$cli('b06', 'ace89', '31', '2026-03-10 08:00:00'); $tit('b06', '2026-03-02', '89.90');
$l = Acerto::calcular('b06', null, false)['linhas'][0];
T::igual('dia 31 em fevereiro', ['2026-01-31', '2026-02-28', 28, false], [$l['ini'], $l['fim'], $l['tot'], $l['remarcado']]);
$cli('b07', 'ace89', '10'); $tit('b07', '2026-12-22', '89.90');
$l = Acerto::calcular('b07', null, false)['linhas'][0];
T::igual('remarcado: periodo pelo proprio vencimento, com aviso', ['2026-11-22', '2026-12-22', true], [$l['ini'], $l['fim'], $l['remarcado']]);

// b08: desativado e reativado
$cli('b08', 'ace89', '20'); $tit('b08', '2026-12-21', '89.90'); $tit('b08', '2026-12-01', '50.00', '', 'servicos');
$ev('b08', 'desativou', '2026-11-20 09:00:00'); $ev('b08', 'ativou', '2026-12-10 09:00:00');
$a = Acerto::calcular('b08', null, false);
T::igual('desativado tambem nao paga', [29.97, 'liberado', 50.0], [$a['agora'], $a['situacao']['tipo'], $a['outros']]);

T::recusa('volta longe demais', fn() => Acerto::calcular('b01', '2027-01-20', false), 'PF-ACE-003');
T::recusa('volta antes do bloqueio', fn() => Acerto::calcular('b01', '2026-10-01', false), 'PF-ACE-004');
T::recusa('cliente que nao existe', fn() => Acerto::calcular('nao_existe', null, false), 'PF-ACE-001');
T::igual('busca por CPF sem pontuacao', ['b01'], array_column(Acerto::buscar('00011122'), 'login'));
T::igual('busca por nome', ['b02'], array_column(Acerto::buscar('acerto b02'), 'login'));
$fila = array_values(array_filter(Acerto::fila(), fn($x) => in_array($x['login'], ['b01', 'b02', 'b03'], true)));
T::igual('fila: so quem passou do minimo', [['b01', 137.85], ['b02', 213.12]], array_map(fn($x) => [$x['login'], $x['agora']], $fila));

T::suite('Acerto :: registro e auditoria');

$r = Acerto::registrar('b01', null, false, [], 'ana');
T::igual('nasce pendente', ['ana', 'pendente', 137.85], [$r['registro']['usuario'], $r['registro']['status'], $r['agora']]);
$sit = fn(int $id) => Acerto::ver($id)['registro'];
$pagar = fn(int $id, string $v, string $valor) => Db::exec("UPDATE sis_lanc SET status = 'pago', datapag = '2026-12-30', valor = ?, valorpag = ? WHERE id = ?", [$v, $valor, $id]);
$apagar = fn(int $id) => Db::exec("UPDATE sis_lanc SET deltitulo = 1, datadel = NOW() WHERE id = ?", [$id]);
$pagar($t1[0], '89.90', '89.90'); $pagar($t1[1], '47.95', '48.00'); $apagar($t1[2]); $apagar($t1[3]);
T::igual('falta a proxima fatura', 'pendente', $sit($r['registro']['id'])['status']);
$pagar($t1[4], '62.93', '62.93');
T::igual('tudo como combinado', 'ok', $sit($r['registro']['id'])['status']);
$pagar($t1[1], '47.95', '20.00');
$x = $sit($r['registro']['id']);
T::igual('pagou menos', ['diferente', 1], [$x['status'], count($x['motivos'])]);
T::igual('alerta para quem audita', 1, Acerto::alerta()['qtd']);
$apagar($t1[1]);
T::igual('titulo a cobrar foi excluido', 'diferente', $sit($r['registro']['id'])['status']);
$tit('b01', '2026-10-21', '47.95', '', 'mensalidade', '47.95');
T::igual('excluido e gerado de novo com o valor certo', 'ok', $sit($r['registro']['id'])['status']);

$t = (int) Db::valor("SELECT MIN(id) FROM sis_lanc WHERE login = 'b02'");
$r1 = Acerto::registrar('b02', null, false, [], 'ana');
$r2 = Acerto::registrar('b02', null, false, [$t], 'bia');
T::igual('refazer substitui o anterior', [true, false], [$sit($r1['registro']['id'])['substituido'], $sit($r2['registro']['id'])['substituido']]);
T::igual('titulo fora da conta', 113.22, $r2['agora']);

// a auditoria aceita a exclusao que o acerto manda fazer, e so ela
Calendario::fixarHoje(null);
$cl = new ReflectionMethod('AudProcessa', 'processar');
$cl->setAccessible(true);
foreach ([$t1[2], $t1[3]] as $id) {
    Db::exec("INSERT INTO tab_pfin_aud_evento (ativ_id, data, acao, titulo, usuario, motivo) VALUES (?, NOW(), 'exclusao', ?, 'ana', 'acerto')", ["ace-x$id", $id]);
}
$tb = (int) Db::valor("SELECT id FROM sis_lanc WHERE login = 'b02' AND datavenc LIKE '2026-11-10%'");
$apagar($tb);
$cl->invoke(null, ['b01' => ['2026-11' => true, '2026-12' => true], 'b02' => ['2026-11' => true]], '2020-01-01');
$tipo = fn(string $l, string $m) => Db::valor('SELECT tipo FROM tab_pfin_aud_caso WHERE login = ? AND mes = ?', [$l, $m]);
T::igual('exclusao prevista no acerto: justificada', ['acerto', 'acerto'], [$tipo('b01', '2026-11'), $tipo('b01', '2026-12')]);
T::certo('excluir titulo que era para cobrar nao passa como acerto', !in_array($tipo('b02', '2026-11'), ['acerto', null], true), (string) $tipo('b02', '2026-11'));
