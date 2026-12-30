<?php
/**
 * painel_financeiro :: demonstrativo do acerto de bloqueio, para o cliente.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/Ajax/AjaxAcerto.php';

require_once __DIR__ . '/nav/documento.php';

$d = pf_doc_dados($pf_schema_ok && Acerto::disponivel() && Permissao::tem('acerto'), function () {
    if (isset($_GET['id'])) {
        return Acerto::ver(Validar::inteiro($_GET['id'], 1, 4294967295));
    }
    [$l, $v, $j, $f] = AjaxAcerto::entrada($_GET);
    return Acerto::calcular($l, $v, $j, $f);
});

$c = $d['cliente'];
$brl = 'pf_doc_brl';
$dt = 'pf_doc_data';
$dias = 'pf_doc_dias';
$linhas = array_values(array_filter($d['linhas'], fn($l) => $l['incl']));
$agora = array_filter($linhas, fn($l) => !$l['fut']);
$depois = array_filter($linhas, fn($l) => $l['fut']);
$emitido = $d['registro'] ? substr((string) $d['registro']['criado_em'], 0, 10) : $d['hoje'];

// linha do tempo: as ultimas 8 faturas
$fx = array_slice($linhas, -8);
$a = $fx ? strtotime($fx[0]['ini']) : 0;
$z = $fx ? max(array_map(fn($l) => strtotime($l['fim']), $fx)) : 0;
$p = fn(string $s) => $z > $a ? round((min(max(strtotime($s), $a), $z) - $a) / ($z - $a) * 100, 2) : 0;
$blocos = array_values(array_filter($d['blocos'], fn($b) => $b['vale'] && $fx && $b['ate'] > $fx[0]['ini']));
$desat = (bool) array_filter($blocos, fn($b) => $b['tipo'] === 'desativado');
$quando = implode(' e ', array_map(fn($b) => $dt($b['de']) . ' a ' . $dt($b['ate']) . ' (' . $dias($b['dias']) . ')', $blocos));

function pf_linhas(array $ls, callable $dt, callable $brl, callable $dias): void
{
    foreach ($ls as $l) {
        echo '<tr><td>', $dt($l['venc']), '</td><td>', $dt($l['ini']), ' a ', $dt($l['fim']), '</td><td class="n">', $dias($l['uso']), '</td><td class="n">',
            $l['blo'] ? $dias($l['blo']) : '—', '</td><td class="n">', $brl($l['valor']), '</td><td class="n"><b>', $brl($l['certo']), '</b></td></tr>';
    }
}
$cab = '<thead><tr><th>Vencimento</th><th>Período cobrado</th><th class="n">Com acesso</th><th class="n">Sem acesso</th><th class="n">Valor normal</th><th class="n">Valor cobrado</th></tr></thead>';
pf_doc_inicio($c, $emitido);
?>
    <p class="cli"><?= pf_h($c['nome']) ?> · login <?= pf_h($c['login']) ?> · plano <?= pf_h($c['plano']) ?><?= $c['mensal'] ? ', ' . $brl($c['mensal']) . ' por mês' : '' ?></p>
    <p class="exp"><?php if ($blocos): ?>Seu acesso ficou <?= $desat ? 'desativado ou bloqueado' : 'bloqueado' ?> de <b><?= $quando ?></b>. <?= $d['desconto'] > 0 ? 'Você paga só pelos dias em que teve acesso.' : '' ?><?php else: ?>As faturas abaixo são cobradas pelo valor normal.<?php endif; ?></p>
    <div class="tot"><div class="p"><span>Valor a pagar agora</span><b><?= $brl($d['agora']) ?></b><?php if ($d['multa'] > 0): ?><small>inclui <?= $brl($d['multa']) ?> de multa e juros</small><?php endif; ?></div>
        <?php if ($d['proxima']): ?><div><span>Próxima fatura</span><b><?= $brl($d['proxima']['certo']) ?></b><small>vence em <?= $dt($d['proxima']['venc']) ?></small></div><?php endif; ?>
        <?php if ($d['desconto'] > 0): ?><div><span>Desconto dos dias sem acesso</span><b><?= $brl($d['desconto']) ?></b></div><?php endif; ?></div>
<?php if ($blocos): ?>
    <div class="reg"><?php foreach ($fx as $l): ?><i class="u" style="left:<?= $p($l['ini']) ?>%;width:<?= $p($l['fim']) - $p($l['ini']) ?>%"></i><?php endforeach; ?><?php foreach ($blocos as $b): ?><i style="left:<?= $p($b['de']) ?>%;width:<?= $p($b['ate']) - $p($b['de']) ?>%"></i><?php endforeach; ?><?php foreach (array_slice($fx, 1) as $l): ?><s style="left:<?= $p($l['ini']) ?>%"></s><?php endforeach; ?></div>
    <div class="leg"><span><i style="background:#1d9e75"></i>Com acesso</span><span><i style="background:#c0392b"></i>Sem acesso</span>de <?= date('d/m/Y', $a) ?> a <?= date('d/m/Y', $z) ?>; cada divisão é uma fatura</div>
<?php endif; ?>
<?php if ($agora): ?>
    <h2>Como chegamos ao valor</h2>
    <div class="sc"><table><?= $cab ?><tbody><?php pf_linhas($agora, $dt, $brl, $dias); ?><?php if ($d['multa'] > 0): ?><tr><td colspan="5">Multa e juros por atraso</td><td class="n"><b><?= $brl($d['multa']) ?></b></td></tr><?php endif; ?></tbody>
        <tfoot><tr><td colspan="5">Total a pagar agora</td><td class="n"><?= $brl($d['agora']) ?></td></tr></tfoot></table></div>
<?php endif; ?>
<?php if ($depois): ?>
    <h2><?= count($depois) > 1 ? 'Próximas faturas' : 'Próxima fatura' ?></h2>
    <div class="sc"><table><?= $cab ?><tbody><?php pf_linhas($depois, $dt, $brl, $dias); ?></tbody></table></div>
<?php endif; ?>
<?php if ($d['desconto'] > 0): ?>
    <p class="obs">Valor por dia: mensalidade ÷ <?= (int) $d['divisor'] ?><?= $c['mensal'] ? ' = R$ ' . number_format($c['mensal'] / $d['divisor'], 3, ',', '.') : '' ?>. A fatura com <?= (int) $d['divisor'] ?> dias de acesso ou mais é cobrada inteira.</p>
<?php endif; ?>
    <p class="obs"><?= $d['situacao']['tipo'] !== 'liberado' ? 'Cálculo considera a volta do acesso em ' . $dt($d['volta']) . '. ' : '' ?>Se o pagamento for em outra data, os valores podem mudar.</p>
<?php pf_doc_fim();
