<?php
/**
 * painel_financeiro :: demonstrativo do acerto, para o cliente. Abre em nova aba e chama a
 * impressao (Salvar como PDF), como o relatorio do Livro Caixa. Sem termos internos.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/Ajax/AjaxAcerto.php';

if (!$pf_schema_ok || !Acerto::disponivel() || !Permissao::tem('acerto')) {
    http_response_code(403);
    exit('Você não tem acesso ao Acerto de bloqueio.');
}
try {
    if (isset($_GET['id'])) {
        $d = Acerto::ver(Validar::inteiro($_GET['id'], 1, 4294967295));
    } else {
        [$l, $v, $j, $f] = AjaxAcerto::entrada($_GET);
        $d = Acerto::calcular($l, $v, $j, $f);
    }
} catch (PfErro $e) {
    http_response_code($e->http());
    exit(pf_h($e->getMessage()));
} catch (Throwable $e) {
    Log::excecao('acerto_pdf', $e);
    http_response_code(500);
    exit('Não foi possível gerar o demonstrativo. Veja o log do addon.');
}

$emp = Acerto::provedor();
$c = $d['cliente'];
$brl = fn($x) => 'R$ ' . number_format((float) $x, 2, ',', '.');
$dt = fn($x) => date('d/m/Y', strtotime((string) $x));
$dias = fn(int $n) => $n . ($n === 1 ? ' dia' : ' dias');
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
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Demonstrativo de cobrança - <?= pf_h($c['nome']) ?> - <?= str_replace('/', '-', $dt($emitido)) ?></title>
<style>
@page{size:A4;margin:14mm}
*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{margin:0;background:#f4f5f7;color:#1a1a1a;font:13px/1.5 "Segoe UI",Roboto,Arial,sans-serif;padding:20px}
.f{max-width:800px;margin:0 auto;background:#fff;padding:32px;box-shadow:0 0 10px rgba(0,0,0,.1)}
.cab{display:flex;justify-content:space-between;gap:20px;border-bottom:2px solid #111827;padding-bottom:12px}.cab b{font-size:16px;display:block}.cab span{color:#555;font-size:12px;display:block}.cab div:last-child{text-align:right}
h1{font-size:20px;margin:20px 0 2px}.cli{color:#555;margin:0 0 16px}.exp{margin:0 0 16px}
.tot{display:flex;gap:10px;margin-bottom:18px}.tot div{flex:1;border:1px solid #d1d5db;border-radius:8px;padding:10px 14px}.tot span,.tot small{display:block;color:#555;font-size:12px}.tot b{font-size:19px;white-space:nowrap}
.tot .p{background:#eaf7f0;border-color:#1d9e75}.tot .p b{font-size:24px;color:#0f7a50;line-height:1.25}
.reg{height:22px;border-radius:5px;overflow:hidden;position:relative;background:#e5e7eb}.reg i{position:absolute;top:0;bottom:0;background:#c0392b}.reg i.u{background:#1d9e75}.reg s{position:absolute;top:0;bottom:0;width:2px;background:#fff}
.leg{font-size:11px;color:#555;margin:5px 0 18px}.leg i{display:inline-block;width:9px;height:9px;border-radius:2px;margin-right:5px}.leg span{margin-right:14px}
h2{font-size:14px;margin:0 0 6px}table{width:100%;border-collapse:collapse;font-size:12px;margin-bottom:16px}th{text-align:left;background:#f4f5f7;color:#374151}th,td{border:1px solid #d9dce2;padding:6px 8px}tr{break-inside:avoid}.n{text-align:right;white-space:nowrap}tfoot td{font-weight:700;background:#f7f8fa}
.obs{font-size:12px;color:#444;margin:0 0 6px}.rod{border-top:1px solid #d9dce2;margin-top:22px;padding-top:8px;font-size:11px;color:#666}
.np{text-align:center;margin-top:24px}.np button{background:#3266ad;color:#fff;border:0;padding:10px 22px;font-size:14px;font-weight:700;font-family:inherit;border-radius:8px;cursor:pointer}
@media(max-width:600px){body{padding:0}.f{padding:18px}.tot,.cab{flex-direction:column}.cab div:last-child{text-align:left}.sc{overflow-x:auto}}
@media print{body{background:#fff;padding:0}.f{box-shadow:none;padding:0;max-width:none}.np{display:none}}
</style>
</head>
<body onload="window.print()">
<div class="f">
    <div class="cab"><div><b><?= pf_h($emp['nome']) ?></b><?php if ($emp['cnpj'] !== ''): ?><span>CNPJ <?= pf_h($emp['cnpj']) ?></span><?php endif; ?><?php if ($emp['fone'] !== ''): ?><span><?= pf_h($emp['fone']) ?></span><?php endif; ?></div>
        <div><span>Emitido em</span><b><?= $dt($emitido) ?></b></div></div>
    <h1>Demonstrativo de cobrança</h1>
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
    <p class="rod">Este demonstrativo não é recibo de pagamento nem boleto.</p>
    <div class="np"><button type="button" onclick="window.print()">Imprimir / Salvar PDF</button></div>
</div>
</body>
</html>
