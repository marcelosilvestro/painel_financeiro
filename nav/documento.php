<?php
/**
 * painel_financeiro :: folha dos demonstrativos para o cliente (Acerto e Troca). Abre em nova aba e
 * chama a impressao (Salvar como PDF). Sem termos internos.
 */
function pf_doc_brl($x): string { return 'R$ ' . number_format((float) $x, 2, ',', '.'); }
function pf_doc_data($x): string { return date('d/m/Y', strtotime((string) $x)); }
function pf_doc_dias(int $n): string { return $n . ($n === 1 ? ' dia' : ' dias'); }

/** Confere acesso e executa a conta; qualquer erro vira texto simples. */
function pf_doc_dados(bool $ok, callable $conta): array
{
    if (!$ok) {
        http_response_code(403);
        exit('Você não tem acesso a este demonstrativo.');
    }
    try {
        return $conta();
    } catch (PfErro $e) {
        http_response_code($e->http());
        exit(pf_h($e->getMessage()));
    } catch (Throwable $e) {
        Log::excecao('documento', $e);
        http_response_code(500);
        exit('Não foi possível gerar o demonstrativo. Veja o log do addon.');
    }
}

function pf_doc_inicio(array $c, string $emitido): void
{
    $emp = Acerto::provedor(); ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Demonstrativo de cobrança - <?= pf_h($c['nome']) ?> - <?= str_replace('/', '-', pf_doc_data($emitido)) ?></title>
<style>
@page{size:A4;margin:0} /* sem margem na folha, o navegador nao imprime o endereco do servidor */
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
@media print{body{background:#fff;padding:0}.f{box-shadow:none;padding:14mm;max-width:none;-webkit-box-decoration-break:clone;box-decoration-break:clone}.np{display:none}}
</style>
</head>
<body onload="window.print()">
<div class="f">
    <div class="cab"><div><b><?= pf_h($emp['nome']) ?></b><?php if ($emp['cnpj'] !== ''): ?><span>CNPJ <?= pf_h($emp['cnpj']) ?></span><?php endif; ?><?php if ($emp['fone'] !== ''): ?><span><?= pf_h($emp['fone']) ?></span><?php endif; ?></div>
        <div><span>Emitido em</span><b><?= pf_doc_data($emitido) ?></b></div></div>
    <h1>Demonstrativo de cobrança</h1>
<?php }

function pf_doc_fim(): void
{ ?>
    <p class="rod">Este demonstrativo não é recibo de pagamento nem boleto.</p>
    <div class="np"><button type="button" onclick="window.print()">Imprimir / Salvar PDF</button></div>
</div>
</body>
</html>
<?php }
