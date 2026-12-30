<?php
/**
 * Suite 11 :: troca do dia de vencimento. Hoje = 30/12/2026; provedor com dias 10 e 20.
 */
T::suite('Troca de vencimento :: a conta');

Calendario::fixarHoje('2026-12-30');
$f = fn(array $x) => [$x['meses'], $x['dias'], $x['valor']];
T::igual('caso real: 20/10 a 10/12 = 1 mes + 20 dias', [1, 20, 166.50], $f(Troca::conta('2026-10-20', '2026-12-10', 20, 99.90)));
T::igual('caso real: 10/03 a 20/04 = 133,20', [1, 10, 133.20], $f(Troca::conta('2026-03-10', '2026-04-20', 10, 99.90)));
T::igual('antecipar: so os dias', [0, 21, 69.93], $f(Troca::conta('2026-12-20', '2027-01-10', 20, 99.90)));
T::igual('dia 31 em fevereiro nao pula mes', [1, 10, 133.20], $f(Troca::conta('2027-01-31', '2027-03-10', 31, 99.90)));
T::igual('30 dias soltos nunca passam da mensalidade', [0, 30, 99.90], $f(Troca::conta('2026-12-01', '2026-12-31', 1, 99.90)));
$ops = Troca::opcoes('2026-12-20', '2026-12-30', 20, 10, 99.90, false);
T::igual('20 -> 10: tres opcoes, mesmo total por dia', [[69.93], [169.83], [99.90, 69.93]], [array_column($ops['ja'], 'valor'), array_column($ops['pular'], 'valor'), array_column($ops['depois'], 'valor')]);
$ops = Troca::opcoes('2026-12-10', '2026-12-30', 10, 20, 89.90, false);
T::igual('10 -> 20: a mais, ou em duas faturas', [['ja', 'depois'], [119.87], [89.90, 29.97]], [array_keys($ops), array_column($ops['ja'], 'valor'), array_column($ops['depois'], 'valor')]);

$cli2 = function (string $l, string $dia, array $x = []) use ($cli) { $cli($l, 'ace99', $dia, $x['bloq'] ?? null, $x); };
$serie = function (string $l, array $vs, string $valor = '99.90', bool $pago = false) use ($tit) {
    return array_map(fn($v) => $tit($l, $v, $valor, '', 'mensalidade', $pago ? $valor : null), $vs);
};

$cli2('t01', '20');
$serie('t01', ['2026-11-20', '2026-12-21'], '99.90', true);
$t = $serie('t01', ['2027-01-20', '2027-02-22', '2027-03-22']);
$c = Troca::calcular('t01', null, null);
T::igual('dias vem do MK-AUTH; o outro dia ja vem escolhido', [[10, 20], 10, 'ja', '2026-12-20'], [$c['dias'], $c['novo'], $c['opcao'], $c['ate']]);
T::igual('datas novas pulam o fim de semana', ['2027-01-11', '2027-02-10', '2027-03-10'], array_column($c['linhas'], 'vai'));
T::igual('valores: ajuste e o resto normal', [69.93, 99.90, 99.90], array_column($c['linhas'], 'certo'));
T::igual('o que muda', [[true, true], [true, false], [true, false]], array_map(fn($l) => [$l['muda_data'], $l['muda_valor']], $c['linhas']));
$c = Troca::calcular('t01', 10, 'depois');
T::igual('manter a proxima: a primeira nao muda', [[false, false], [true, true], [true, false]], array_map(fn($l) => [$l['muda_data'], $l['muda_valor']], $c['linhas']));
T::recusa('dia que o provedor nao tem', fn() => Troca::calcular('t01', 15, null), 'PF-TRO-001');
T::recusa('o mesmo dia', fn() => Troca::calcular('t01', 20, null), 'PF-TRO-001');

$cli2('t02', '20'); $serie('t02', ['2026-11-20'], '99.90', true); $serie('t02', ['2026-12-21', '2027-01-20']);
$c = Troca::calcular('t02', 10, null);
T::igual('vencida em aberto: avisa e fica fora da conta', [1, false, 69.93], [count($c['vencidas']), $c['pago'], $c['linhas'][0]['certo']]);
$cli2('t03', '20', ['bloq' => '2026-12-07 08:00:00']); $serie('t03', ['2026-12-21']);
T::igual('bloqueado vai antes para o acerto', 'bloqueado', Troca::calcular('t03', 10, null)['impedido']);
$cli2('t04', '20'); $serie('t04', ['2026-12-21'], '99.90', true); $tit('t04', '2027-01-20', '49.95', '15 dias de uso'); $serie('t04', ['2027-02-22', '2027-03-22']);
$c = Troca::calcular('t04', 10, 'ja');
T::igual('proxima ja proporcional: so depois dela', ['depois', [49.95, 69.93, 99.90]], [$c['opcao'], array_column($c['linhas'], 'certo')]);
$cli2('t07', '20'); $serie('t07', ['2026-12-21'], '85.00', true); $serie('t07', ['2027-01-20', '2027-02-22'], '85.00'); $serie('t07', ['2027-03-22', '2027-04-20'], '89.90');
$c = Troca::calcular('t07', 10, null);
T::igual('reajuste no meio: cada fatura no seu preco', [['ja', 'pular', 'depois'], [59.50, 85.0, 89.90, 89.90], false], [array_keys($c['opcoes']), array_column($c['linhas'], 'certo'), $c['primeiro_diferente']]);
$cli2('t08', '20'); $serie('t08', ['2026-12-21'], '85.00', true); $serie('t08', ['2027-01-20'], '85.00'); $serie('t08', ['2027-02-22', '2027-03-22'], '89.90');
$c = Troca::calcular('t08', 10, 'depois');
T::igual('reajuste na seguinte: os dias saem no preco novo', [85.0, 62.93, 89.90], array_column($c['linhas'], 'certo'));
$cli2('t05', '20'); $serie('t05', ['2026-12-21'], '99.90', true);
$c = Troca::calcular('t05', 10, 'ja');
T::igual('sem titulo gerado: diz o que gerar', [null, '2027-01-11', 69.93], [$c['linhas'][0]['id'], $c['linhas'][0]['vai'], $c['linhas'][0]['certo']]);
$cli2('t06', '20');
T::igual('cliente sem fatura nenhuma', 'sem_fatura', Troca::calcular('t06', 10, null)['impedido']);

T::suite('Troca de vencimento :: registro');
$r = Troca::registrar('t01', 10, 'ja', 'ana');
$st = fn(array $x) => Troca::ver($x['registro']['id'])['registro'];
T::igual('nasce pendente, com o que falta', ['pendente', 2], [$r['registro']['status'], count($r['registro']['motivos'])]);
$muda = fn(int $id, string $v, string $valor) => Db::exec('UPDATE sis_lanc SET datavenc = ?, valor = ? WHERE id = ?', [$v, $valor, $id]);
$muda($t[0], '2027-01-11', '99.90'); $muda($t[1], '2027-02-10', '99.90'); $muda($t[2], '2027-03-10', '99.90');
T::certo('mudou a data e esqueceu o valor: ainda pendente', $st($r)['status'] === 'pendente' && str_contains($st($r)['motivos'][0], '69,93'), json_encode($st($r)));
$muda($t[0], '2027-01-11', '69.93');
T::igual('tudo mudado: aguarda pagamento', 'aguardando', $st($r)['status']);
Db::exec("UPDATE sis_lanc SET status = 'pago', datapag = '2027-01-11', valorpag = '69.93' WHERE id = ?", [$t[0]]);
T::igual('pagou o certo', 'ok', $st($r)['status']);
Db::exec("UPDATE sis_lanc SET valorpag = '30.00' WHERE id = ?", [$t[0]]);
T::igual('pagou outro valor: alerta', ['diferente', 1], [$st($r)['status'], Troca::alerta()['qtd']]);

$r1 = Troca::registrar('t02', 10, 'ja', 'ana');
$r2 = Troca::registrar('t02', 10, 'pular', 'bia');
T::igual('refazer antes de terminar substitui', [true, false], [$st($r1)['substituido'], $st($r2)['substituido']]);
Db::exec("UPDATE sis_lanc SET deltitulo = 1, datadel = NOW() WHERE login = 't02' AND datavenc > '2026-12-30'");
T::igual('excluiu e nao gerou: falta o titulo', 'pendente', $st($r2)['status']);
$serie('t02', ['2027-02-10'], '169.83');
T::igual('gerado de novo com o valor certo vale', 'aguardando', $st($r2)['status']);

T::suite('Troca de vencimento :: ja feitas com valor errado');
$cli2('v01', '10'); // o caso que originou a tela: 20/11 excluido, 10/12 com o mes cheio
$serie('v01', ['2026-09-21', '2026-10-20', '2026-12-10'], '99.90', true);
$prox = $serie('v01', ['2027-01-11', '2027-02-10']);
$x = $tit('v01', '2026-11-20', '99.90'); Db::exec("UPDATE sis_lanc SET deltitulo = 1, datadel = '2026-11-04 08:41:00' WHERE id = ?", [$x]);
$cli2('v02', '10'); $serie('v02', ['2026-09-21', '2026-10-20', '2026-11-10'], '99.90', true); $serie('v02', ['2027-01-11']);
$cli2('v03', '10'); $serie('v03', ['2026-08-10', '2026-09-10', '2026-10-20', '2026-11-10', '2026-12-10'], '99.90', true);
$cli2('v04', '20'); $serie('v04', ['2026-09-10', '2026-10-12'], '99.90', true); $serie('v04', ['2026-11-20'], '133.20', true); $serie('v04', ['2026-12-21'], '99.90', true);
$cli2('v05', '20'); $serie('v05', ['2026-11-10', '2026-12-10'], '99.90', true); $v5 = $serie('v05', ['2027-01-20', '2027-02-22']);
$cli2('v06', '20'); $serie('v06', ['2026-09-10', '2026-10-12'], '149.90', true); $serie('v06', ['2026-11-20'], '199.87', true); $serie('v06', ['2026-12-21'], '169.90', true);
$e = array_column(Troca::erradas(), null, 'login');
T::certo('troca certa no preco antigo, com reajuste depois, nao aparece', !isset($e['v06']), json_encode($e['v06'] ?? null));
T::igual('faltou cobrar 20 dias', [20, 10, 1, 20, 66.60, 166.50], [$e['v01']['de'], $e['v01']['para'], $e['v01']['meses'], $e['v01']['dias'], $e['v01']['dif'], $e['v01']['alvo']['certo']]);
T::igual('mes inteiro por 21 dias: cobrou a mais', [-29.97, 69.93], [$e['v02']['dif'], $e['v02']['alvo']['certo']]);
T::igual('um titulo remarcado nao e troca; troca com valor certo nao aparece', [false, false], [isset($e['v03']), isset($e['v04'])]);
T::igual('fatura da troca ainda em aberto: corrige nela', [33.30, $v5[0], 133.20], [$e['v05']['dif'], $e['v05']['alvo']['id'], $e['v05']['alvo']['certo']]);

T::recusa('dispensa sem motivo', fn() => Troca::resolver('v02', true, '', 'ana'), 'PF-TRO-004');
$dv = Troca::resolver('v02', true, 'cliente antigo, cortesia', 'chefe');
$rv = Troca::resolver('v01', false, '', 'ana');
T::igual('correcao pendente e dispensa pronta', ['pendente', 'ok'], [$rv['registro']['status'], $dv['registro']['status']]);
T::igual('resolvidas saem da lista', [false, false], array_map(fn($l) => isset(array_column(Troca::erradas(), null, 'login')[$l]), ['v01', 'v02']));

$audita = function (string $l, string $m) use ($cl) {
    Calendario::fixarHoje(null);
    $cl->invoke(null, [$l => [$m => true]], '2020-01-01');
    Calendario::fixarHoje('2026-12-30');
    return Db::valor('SELECT tipo FROM tab_pfin_aud_caso WHERE login = ? AND mes = ?', [$l, $m]);
};
T::certo('registrar sem corrigir o titulo nao engana a auditoria', !in_array($audita('v01', '2026-11'), ['troca', null], true));
$muda($prox[0], '2027-01-11', '166.50');
T::igual('titulo corrigido: exclusao justificada', 'troca', $audita('v01', '2026-11'));
T::igual('e a correcao aguarda o pagamento', 'aguardando', $st($rv)['status']);
$_SESSION = [];
Permissao::definir('atende', ['acerto'], 'teste'); Permissao::configurar('atende');
T::recusa('so quem audita dispensa', fn() => AjaxTroca::resolver(['login' => 'v05', 'dispensar' => 1, 'motivo' => 'teste de dispensa']), 'PF-TRO-006');
Permissao::configurar('teste'); Permissao::definir('atende', [], 'teste');
Calendario::fixarHoje(null);
