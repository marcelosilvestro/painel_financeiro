<?php
/**
 * painel_financeiro :: demonstrativo da troca de vencimento, para o cliente.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/Ajax/AjaxTroca.php';
require_once __DIR__ . '/nav/documento.php';

$d = pf_doc_dados($pf_schema_ok && Troca::disponivel() && Permissao::tem('acerto'), function () {
    if (isset($_GET['id'])) {
        return Troca::ver(Validar::inteiro($_GET['id'], 1, 4294967295));
    }
    $d = Troca::calcular(...AjaxTroca::entrada($_GET));
    if (!isset($_GET['feita'])) {
        if ($d['impedido'] !== null) {
            throw new PfErro('PF-TRO-002', [], null, 409);
        }
        $d['feita'] = null;
    } elseif ($d['feita'] === null) {
        throw new PfErro('PF-TRO-003', [], null, 409);
    }
    return $d;
});

$c = $d['cliente'];
$f = isset($d['novo']) && $d['registro'] !== null ? null : ($d['feita'] ?? null);
$emitido = $d['registro'] ? substr((string) $d['registro']['criado_em'], 0, 10) : $d['hoje'];
$mensal = $f['mensal'] ?? $d['mensal'];
$porDia = number_format($mensal / $d['divisor'], 3, ',', '.');
$tempo = function (array $x): string {
    $m = $x['meses'] ? $x['meses'] . ($x['meses'] === 1 ? ' mês' : ' meses') : '';
    return $m . ($m && $x['dias'] ? ' + ' : '') . ($x['dias'] ? pf_doc_dias($x['dias']) : '');
};
pf_doc_inicio($c, $emitido);
?>
    <p class="cli"><?= pf_h($c['nome']) ?> · login <?= pf_h($c['login']) ?> · plano <?= pf_h($c['plano']) ?>, <?= pf_doc_brl($mensal) ?> por mês</p>
<?php if ($f): $alvo = $f['alvo']; ?>
    <p class="exp">Seu vencimento mudou do <b>dia <?= $f['de'] ?></b> para o <b>dia <?= $f['para'] ?></b>. <?= $f['dif'] > 0 ? 'Parte do período entre as duas faturas ficou sem cobrança.' : 'A primeira fatura no dia novo cobrou mais do que o período.' ?></p>
    <div class="tot"><div class="p"><span><?= $f['dif'] > 0 ? 'Diferença a pagar' : 'Desconto a receber' ?></span><b><?= pf_doc_brl(abs($f['dif'])) ?></b></div>
        <?php if ($alvo): ?><div><span>Fatura de <?= pf_doc_data($alvo['venc']) ?></span><b><?= pf_doc_brl($alvo['certo']) ?></b><small>já com o ajuste</small></div><?php endif; ?></div>
    <h2>Como chegamos ao valor</h2>
    <div class="sc"><table><tbody>
        <tr><td>Período entre os vencimentos</td><td class="n"><?= pf_doc_data($f['a']) ?> a <?= pf_doc_data($f['b']) ?></td></tr>
        <tr><td>Tempo de uso</td><td class="n"><?= $tempo($f) ?></td></tr>
        <tr><td>Valor do período</td><td class="n"><?= pf_doc_brl($f['certo']) ?></td></tr>
        <tr><td>Valor cobrado</td><td class="n"><?= pf_doc_brl($f['cobrado']) ?></td></tr></tbody>
        <tfoot><tr><td><?= $f['dif'] > 0 ? 'Diferença a pagar' : 'Desconto a receber' ?></td><td class="n"><?= pf_doc_brl(abs($f['dif'])) ?></td></tr></tfoot></table></div>
<?php else: $ls = array_slice($d['linhas'], 0, count($d['opcoes'][$d['opcao']]) + 1); ?>
    <p class="exp">Seu vencimento muda do <b>dia <?= (int) $c['dia'] ?></b> para o <b>dia <?= (int) $d['novo'] ?></b>. A mudança ajusta <?= count($d['opcoes'][$d['opcao']]) > 1 ? 'uma das próximas faturas' : 'só a próxima fatura' ?>; depois, o valor volta ao normal.</p>
    <div class="tot"><?php foreach ($d['opcoes'][$d['opcao']] as $i => $x): ?><div<?= $i === 0 ? ' class="p"' : '' ?>><span><?= $i === 0 ? 'Próxima fatura' : 'Fatura seguinte' ?></span><b><?= pf_doc_brl($d['linhas'][$i]['certo']) ?></b><small>vence em <?= pf_doc_data($d['linhas'][$i]['vai']) ?></small></div><?php endforeach; ?>
        <div><span>Depois disso</span><b><?= pf_doc_brl($d['seguinte']['valor']) ?></b><small>todo dia <?= (int) $d['novo'] ?></small></div></div>
    <h2>Como chegamos ao valor</h2>
    <div class="sc"><table><thead><tr><th>Vencimento</th><th>Período cobrado</th><th class="n">Tempo de uso</th><th class="n">Valor</th></tr></thead><tbody>
<?php foreach ($ls as $l): ?>
        <tr><td><?= pf_doc_data($l['vai']) ?></td><td><?= pf_doc_data($l['ini']) ?> a <?= pf_doc_data($l['fim']) ?></td><td class="n"><?= $tempo($l) ?></td><td class="n"><b><?= pf_doc_brl($l['certo']) ?></b></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php endif; ?>
    <p class="obs">Valor por dia: mensalidade ÷ <?= (int) $d['divisor'] ?> = R$ <?= $porDia ?>.</p>
    <p class="obs">Vencimento em fim de semana ou feriado passa para o próximo dia útil, sem mudar o período cobrado.</p>
<?php pf_doc_fim();
