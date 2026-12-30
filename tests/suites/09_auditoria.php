<?php
/**
 * Suite 09 :: auditoria de boletos. Cada cliente e um caso; o titulo auditado vence no dia 15 de
 * dois meses atras ($V), pos-pago: o periodo cobrado e o mes anterior a $V.
 */
T::suite('Auditoria :: classificacao');

$hoje = Calendario::hoje();
$V = (new DateTimeImmutable(substr($hoje, 0, 7) . '-15'))->modify('-2 month');
$dt = fn(DateTimeImmutable $x, int $n = 0, string $h = '00:00:00') => $x->modify(($n >= 0 ? '+' : '') . "$n day")->format("Y-m-d $h");
Db::exec("REPLACE INTO sis_plano (nome, valor) VALUES ('aud100', '100.00'), ('aud60', '60.00')");

$cli = function (string $l, array $x = []) {
    $x += ['cli_ativado' => 's', 'data_desativacao' => null, 'isento' => 'nao', 'bloqueado' => 'nao', 'data_desbloq' => null, 'plano' => 'aud100'];
    Db::exec('INSERT INTO sis_cliente (login, nome, uuid_cliente, plano, cli_ativado, data_desativacao, isento, bloqueado, data_desbloq) VALUES (?,?,?,?,?,?,?,?,?)',
        [$l, 'Cliente ' . $l, "uuid-$l", $x['plano'], $x['cli_ativado'], $x['data_desativacao'], $x['isento'], $x['bloqueado'], $x['data_desbloq']]);
};
$tit = function (string $l, string $venc, string $valor = '100.00', string $status = 'pago', ?string $del = null, string $obs = '') {
    Db::exec("INSERT INTO sis_lanc (login, datavenc, datapag, status, tipo, valor, valorpag, usergerou, processamento, deltitulo, datadel, obs)
              VALUES (?,?,?,?, 'mensalidade', ?,?, 'mk-bot', ?, ?, ?, ?)",
        [$l, $venc, $status === 'pago' ? $venc : null, $status, $valor, $status === 'pago' ? $valor : null, $venc, $del ? 1 : 0, $del, $obs]);
    return Db::ultimoId();
};
$n = 0;
$log = function (string $tipo, string $login, string $txt, string $quando) use (&$n) {
    Db::exec("INSERT INTO sis_ativ (id, registro, data, login, ip, tipo) VALUES (?, ?, ?, ?, '10.0.0.9', ?)", ['aud-' . (++$n), $txt, $quando, $login, $tipo]);
};
$exclui = function (string $l, string $venc, string $quando, string $motivo = 'ana', string $valor = '100.00', string $status = 'vencido') use ($tit, $log) {
    $id = $tit($l, $venc, $valor, $status, $quando);
    $log('admin', 'ana', "deletou titulo $id pelo motivo: $motivo", $quando);
    $log('central', $l, "deletou titulo $id pelo motivo: $motivo", $quando);
    return $id;
};
// conexao continua do periodo cobrado (1 sessao por dia de 24 h, 1 GB)
$usa = function (string $l, DateTimeImmutable $v, int $dias = 60) use ($dt) {
    for ($i = -$dias; $i < 0; $i++) {
        Db::exec('INSERT INTO radacct (username, acctstarttime, acctsessiontime, acctoutputoctets) VALUES (?, ?, 86400, 1000000000)', [$l, $dt($v, $i)]);
    }
};
$bloqueia = function (string $l, string $de, ?string $ate, int $titulo = 0) use ($log) {
    $log('central', $l, "bloqueado por atraso no titulo $titulo vencido em 01/01/26", $de);
    if ($ate !== null) {
        $log('central', $l, 'ana desbloqueou o acesso manualmente', $ate);
    }
};
// o radacct cobre de 2 anos atras ate agora
Db::exec("INSERT INTO radacct (username, acctstarttime, acctsessiontime) VALUES ('fora', NOW() - INTERVAL 2 YEAR, 10), ('fora', NOW(), 10)");
$ant = $dt($V->modify('-1 month'));
$v = $dt($V);

// a01: usou, venceu, foi excluido sem motivo e nada cobre o mes
$cli('a01'); $tit('a01', $ant); $usa('a01', $V); $exclui('a01', $v, $dt($V, 3, '10:00:00'));
// a02: excluido e gerado de novo
$cli('a02'); $usa('a02', $V); $exclui('a02', $v, $dt($V, 3, '10:00:00')); $tit('a02', $v);
// a03: BLOQUEADO o periodo inteiro; o bloqueio por pool mantem a sessao no RADIUS
$cli('a03'); $tit('a03', $ant); $usa('a03', $V); $bloqueia('a03', $dt($V, -40, '08:00:00'), $dt($V, 5, '09:00:00')); $exclui('a03', $v, $dt($V, 5, '10:00:00'));
// a04: usou, nao pagou, ficou 24 dias cortado, voltou e a divida foi perdoada
$cli('a04'); $tit('a04', $ant); $usa('a04', $V); $bloqueia('a04', $dt($V, 16, '08:00:00'), $dt($V, 40, '09:00:00')); $exclui('a04', $v, $dt($V, 40, '09:30:00'));
// a05: bloqueado e liberado em 16 minutos (caso real): nao explica nada
$cli('a05'); $tit('a05', $ant); $usa('a05', $V); $bloqueia('a05', $dt($V, 17, '08:00:00'), $dt($V, 17, '08:16:00')); $exclui('a05', $v, $dt($V, 40, '10:00:00'));
// a06: sem conexao nenhuma
$cli('a06'); $tit('a06', $ant); $exclui('a06', $v, $dt($V, 3, '10:00:00'));
// a07: cancelou antes do vencimento; a08: cancelou logo depois, com divida; a09: cancelou 45 dias DEPOIS da exclusao
$cli('a07', ['cli_ativado' => 'n', 'data_desativacao' => $dt($V, -5)]); $usa('a07', $V); $exclui('a07', $v, $dt($V, -5, '10:00:00'));
$cli('a08', ['cli_ativado' => 'n', 'data_desativacao' => $dt($V, 10)]); $usa('a08', $V); $exclui('a08', $v, $dt($V, 11, '10:00:00'));
$cli('a09', ['cli_ativado' => 'n', 'data_desativacao' => $dt($V, 45)]); $tit('a09', $ant); $usa('a09', $V); $exclui('a09', $v, $dt($V, 0, '10:00:00'));
// a10: trocado por 60 sem mudar o plano (60 e o preco de outro plano); a11: idem, com troca de plano no log
$cli('a10'); $usa('a10', $V); $exclui('a10', $v, $dt($V, -9, '10:00:00')); $tit('a10', $v, '60.00');
$cli('a11'); $usa('a11', $V); $exclui('a11', $v, $dt($V, -9, '10:00:00')); $tit('a11', $v, '60.00');
$log('central', 'a11', 'ana alterou dados do cliente - alterados:  plano, ', $dt($V, -9, '09:50:00'));
// a12: baixa estornada na vespera; motivo escrito
$cli('a12'); $tit('a12', $ant); $usa('a12', $V); $id12 = $exclui('a12', $v, $dt($V, 3, '10:00:00'), 'erro no lancamento');
$log('admin', 'ana', 'estornou o titulo de numero ' . str_pad((string) $id12, 8, '0', STR_PAD_LEFT), $dt($V, 2, '10:00:00'));
// a13: ativo e usando, sem titulo NENHUM no mes; os vizinhos existem
$cli('a13'); $tit('a13', $dt($V->modify('-2 month'))); $tit('a13', $ant); $tit('a13', $dt($V->modify('+1 month'))); $usa('a13', $V);
// a14: bloqueio sem desbloqueio no log; o pagamento do titulo que o causou encerra o bloqueio
$cli('a14'); $id14 = $tit('a14', $ant); $usa('a14', $V); $bloqueia('a14', $dt($V, -45, '08:00:00'), null, $id14); $exclui('a14', $v, $dt($V, 3, '10:00:00'));
// a15: pago tudo junto na fatura seguinte
$cli('a15'); $usa('a15', $V); $exclui('a15', $v, $dt($V, 3, '10:00:00')); $tit('a15', $dt($V->modify('+1 month')), '200.00');

// a16: dias de uso (17) somados na fatura seguinte de quem paga 85, abaixo da tabela do plano
$cli('a16'); $usa('a16', $V); $exclui('a16', $v, $dt($V, -3, '10:00:00'), 'ana', '17.00', 'aberto');
$tit('a16', $dt($V->modify('+1 month')), '102.00'); $tit('a16', $dt($V->modify('+2 month')), '85.00', 'aberto');
// a17: mes de 3 anos atras, sem radacct, gerado pelo robo agora; a18: o mesmo, mas gerado na epoca
$V3 = $V->modify('-36 month');
foreach (['a17' => $dt($V), 'a18' => $dt($V3, -10)] as $l => $ger) {
    $cli($l); $id = $exclui($l, $dt($V3), $dt($V, 2, '10:00:00'));
    Db::exec('UPDATE sis_lanc SET processamento = ? WHERE id = ?', [$ger, $id]);
}

// a19: usou, saiu com divida, voltou 45 dias depois e a divida foi apagada na volta
$cli('a19'); $tit('a19', $ant); $usa('a19', $V); $exclui('a19', $v, $dt($V, 47, '10:00:00'));
$log('central', 'a19', 'ana desativou pelo motivo: <strong>ana</strong>', $dt($V, 2, '09:00:00'));
$log('central', 'a19', 'usuario ana ativou o cliente', $dt($V, 47, '09:50:00'));
// a20: desativado e reativado em 10 minutos nao explica nada
$cli('a20'); $tit('a20', $ant); $usa('a20', $V); $exclui('a20', $v, $dt($V, 4, '10:00:00'));
$log('central', 'a20', 'ana desativou a20 pelo motivo: <strong>ana</strong>', $dt($V, 4, '09:40:00'));
$log('central', 'a20', 'usuario ana ativou o cliente', $dt($V, 4, '09:50:00'));
// a21: divida antiga, desativado antes de o log comecar (so a reativacao foi registrada)
$cli('a21'); $V5 = $V->modify('-5 month'); $usa('a21', $V5); $exclui('a21', $dt($V5), $dt($V, 25, '10:00:00'));
$log('central', 'a21', 'usuario ana ativou o cliente', $dt($V, 25, '10:30:00'));
// a22: desativado o periodo cobrado inteiro, com um resto de conexao
$cli('a22'); $exclui('a22', $v, $dt($V, 3, '10:00:00'));
Db::exec("INSERT INTO radacct (username, acctstarttime, acctsessiontime, acctoutputoctets) VALUES ('a22', ?, 7200, 1000)", [$dt($V, -10)]);
$log('central', 'a22', 'mk-bot desativou o cliente', $dt($V, -50, '09:00:00'));
$log('central', 'a22', 'usuario ana ativou o cliente', $dt($V, 1, '09:50:00'));

$r = AudProcessa::executar(true);
T::certo('processou', $r['disponivel'] && $r['casos'] >= 14, json_encode($r));
$c = fn(string $l) => Db::um('SELECT * FROM tab_pfin_aud_caso WHERE login = ? ORDER BY mes DESC LIMIT 1', [$l]);
$tn = fn(string $l) => ($x = $c($l)) ? $x['nivel'] . ' ' . $x['tipo'] : null;

T::igual('sem cobranca, usou e foi excluido: suspeita', 'alta sem_cobranca', $tn('a01'));
T::igual('pontos 40+25+15+10+5', 95, (int) $c('a01')['pontos']);
T::igual('gerado de novo: justificado', 'ok substituido', $tn('a02'));
T::igual('bloqueado o periodo todo, mesmo com sessao no RADIUS: justificado', 'ok bloqueado', $tn('a03'));
T::igual('uso descontado do bloqueio', 0, (int) $c('a03')['horas']);
T::igual('cortado 24 dias e perdoado: a revisar, nao suspeita', 'rev perdao', $tn('a04'));
T::igual('dias bloqueado', 24, (int) $c('a04')['dias_bloq']);
T::igual('bloqueio de 16 minutos nao explica: suspeita', 'alta sem_cobranca', $tn('a05'));
T::igual('sem conexao: justificado', 'ok sem_uso', $tn('a06'));
T::igual('cancelado antes de vencer: justificado', 'ok cancelado', $tn('a07'));
T::igual('divida apagada no cancelamento: a revisar', 'rev cancel_div', $tn('a08'));
T::igual('cancelar meses depois nao apaga a suspeita', 'alta sem_cobranca', $tn('a09'));
T::igual('valor menor igual ao de outro plano, sem troca: a revisar', 'rev menor', $tn('a10'));
T::igual('risco e a diferenca', 40.0, (float) $c('a10')['risco']);
T::igual('valor menor com troca de plano no log: justificado', 'ok plano', $tn('a11'));
T::igual('estorno conta e motivo escrito nao pontua', [1, 0, 95], [(int) $c('a12')['estornado'], (int) $c('a12')['sem_motivo'], (int) $c('a12')['pontos']]);
T::igual('mes sem titulo nenhum', ['rev nao_gerado', $V->format('Y-m')], [$tn('a13'), $c('a13')['mes']]);
T::igual('bloqueio sem fim no log termina no pagamento', 'alta sem_cobranca', $tn('a14'));
T::igual('somado na fatura seguinte', 'ok somado', $tn('a15'));
T::igual('dias de uso somados, cliente com preco abaixo do plano', 'ok somado', $tn('a16'));
T::igual('mes antigo recriado pelo robo', 'ok retroativo', $tn('a17'));
T::igual('sem dado de conexao, nunca passa de "a revisar"', 'rev sem_cobranca', $tn('a18'));
T::igual('voltou depois de 45 dias desativado: a revisar', ['rev reativado', 45, true], [$tn('a19'), ($i = json_decode($c('a19')['detalhe'], true)['i'])['dias'], $i['sabido']]);
T::igual('desativado por 10 minutos nao explica: suspeita', 'alta sem_cobranca', $tn('a20'));
T::igual('desativacao anterior ao log', ['rev reativado', false], [$tn('a21'), json_decode($c('a21')['detalhe'], true)['i']['sabido']]);
T::igual('desativado no periodo cobrado: justificado', 'ok cancelado', $tn('a22'));

T::suite('Auditoria :: tela e parecer');

$F = AudBoleto::filtros(['usuario' => 'ana']);
$l = AudBoleto::lista($F, 'alta', 1);
$logins = array_column($l['linhas'], 'login');
sort($logins);
T::igual('lista de suspeitas', ['a01', 'a05', 'a09', 'a12', 'a14', 'a20'], $logins);
$res = AudBoleto::resumo($F);
T::igual('resumo bate com a lista', [6, $l['contagem']['rev']], [$res['total']['alta'], $res['total']['rev']]);
T::igual('nao gerado fica no bloco proprio', ['a13'], array_column($res['nao_gerados'], 'login'));
T::igual('busca pelo numero do titulo', ['a12'], array_column(AudBoleto::lista(AudBoleto::filtros(['busca' => (string) $id12]), 'todos', 1)['linhas'], 'login'));
T::igual('filtro por data fora do periodo', 0, AudBoleto::lista(AudBoleto::filtros(['ate' => '2001-01-01']), 'todos', 1)['total']);
T::recusa('data invalida', fn() => AudBoleto::filtros(['de' => '31/12/2026']), 'PF-VAL-002');

$d = AudBoleto::caso((int) $c('a04')['id']);
$foco = array_values(array_filter($d['faixa'], fn($x) => $x['foco']));
T::igual('faixa marca o mes do caso', [18, $V->format('Y-m'), 'excluido'], [count($d['faixa']), $foco[0]['mes'], $foco[0]['estado']]);
T::igual('historico traz o bloqueio', 1, count($d['detalhe']['b']));
$tit('a04', $dt($V->modify('-9 month')), '100.00', 'vencido', $dt($V->modify('-9 month'), 1));
$fx = array_column(AudBoleto::caso((int) $c('a04')['id'])['faixa'], 'estado', 'mes');
T::igual('excluido antes do log nao aparece como sem cobertura', 'semlog', $fx[$V->modify('-9 month')->format('Y-m')]);
T::certo('faixa mostra os dias bloqueado', array_sum(array_column($d['faixa'], 'bloq')) >= 23);

T::igual('alerta conta as suspeitas sem parecer', 6, AudBoleto::alerta()['qtd']);
AudBoleto::parecer((int) $c('a01')['id'], 'justificado', 'cortesia', false, 'teste');
T::igual('justificada sai das suspeitas e do alerta', [5, 5], [AudBoleto::lista($F, 'alta', 1)['total'], AudBoleto::alerta()['qtd']]);
AudBoleto::parecer((int) $c('a05')['id'], 'irregular', 'cliente pagou no balcao', false, 'teste');
T::igual('irregular segue na lista, mas nao no alerta', [5, 4], [AudBoleto::lista($F, 'alta', 1)['total'], AudBoleto::alerta()['qtd']]);
T::recusa('parecer sem texto', fn() => AjaxAud::parecer(['id' => $c('a09')['id'], 'status' => 'justificado', 'texto' => ' ']), 'PF-VAL-008');
T::recusa('justificado pela regra nao recebe parecer', fn() => AudBoleto::parecer((int) $c('a02')['id'], 'irregular', 'x', false, 'teste'), 'PF-AUD-002');
T::certo('parecer fica na auditoria do addon', (int) Db::valor("SELECT COUNT(*) FROM tab_pfin_auditoria WHERE acao = 'aud_parecer'") === 2);

// desconto recorrente: vale para o mes seguinte pelo mesmo valor; se baixar mais, volta a pedir parecer
AudBoleto::parecer((int) $c('a10')['id'], 'justificado', 'desconto de funcionario', true, 'teste');
$v1 = $V->modify('+1 month');
$exclui('a10', $dt($v1), $dt($v1, -5, '10:00:00')); $tit('a10', $dt($v1), '60.00');
AudProcessa::executar(false);
T::igual('mes seguinte ja nasce justificado', ['menor', 'justificado', $v1->format('Y-m')], [$c('a10')['tipo'], $c('a10')['parecer'], $c('a10')['mes']]);
Db::exec("UPDATE sis_lanc SET valor = '30.00' WHERE login = 'a10' AND deltitulo = 0 AND datavenc = ?", [$dt($v1)]);
AudProcessa::executar(false);
T::igual('valor abaixo do combinado volta a pendente', null, $c('a10')['parecer']);

// exclusao nova no mesmo mes, depois do parecer, reabre o caso — lida pelo incremental
Db::exec("UPDATE tab_pfin_aud_parecer SET criado_em = NOW() - INTERVAL 1 HOUR WHERE login = 'a01'");
$exclui('a01', $v, (string) Db::valor('SELECT NOW()'));
T::igual('incremental respeita o intervalo de 1 hora', 0, AudProcessa::incremental()['eventos']);
Config::set('aud_lido_em', (string) Db::valor('SELECT NOW() - INTERVAL 2 HOUR'), 'teste', true);
T::igual('incremental le so o que e novo', ['eventos' => 1, 'casos' => 1], AudProcessa::incremental());
T::igual('exclusao nova reabre o caso', [null, 2], [$c('a01')['parecer'], (int) $c('a01')['titulos']]);

// titulo restaurado e log do MK-AUTH apagado
Db::exec("UPDATE sis_lanc SET deltitulo = 0, datadel = NULL, status = 'pago' WHERE login = 'a14' AND deltitulo = 1");
Db::exec('DELETE FROM sis_ativ');
Db::exec("DELETE FROM radacct WHERE username <> 'fora' OR acctstarttime < NOW() - INTERVAL 1 YEAR");
AudProcessa::executar(true);
T::igual('titulo restaurado sai da auditoria', null, $c('a14'));
T::igual('limpar o log e o radacct nao inocenta', ['alta sem_cobranca', 'ana'], [$tn('a09'), $c('a09')['usuario']]);
